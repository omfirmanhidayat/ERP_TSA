<?php

use App\Livewire\Forms\LoginForm;
use App\Models\User;
use App\Services\EmployeeAccounts;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    /** The superuser account listed on the sign-in page of a developer's machine. Only its username is filled in: the password is typed. */
    public const SUPERUSER = 'admin';

    public LoginForm $form;

    /** True on the change-password tab (?tab=password). */
    public bool $changing = false;

    public string $account = '';

    public string $oldPassword = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public function mount(): void
    {
        $this->changing = request('tab') === 'password';
    }

    /**
     * Change a password without signing in: the username and current password prove who it is. Sessions of the
     * Android app on other devices are signed out, like changing it from the account page.
     */
    public function changePassword(): void
    {
        $this->validate([
            'account' => ['required', 'string'],
            'oldPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'confirmed', 'different:oldPassword', Password::min(EmployeeAccounts::MIN_PASSWORD)->letters()->numbers()],
        ], ['newPassword.different' => 'Password baru harus berbeda dari password saat ini.'], ['account' => 'username', 'oldPassword' => 'password saat ini', 'newPassword' => 'password baru']);

        $key = 'password-change|'.Str::transliterate(Str::lower($this->account)).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['account' => trans('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        $user = User::where('username', Str::lower(trim($this->account)))->first();
        if (! $user || ! Hash::check($this->oldPassword, $user->password)) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['oldPassword' => 'Username atau password saat ini salah.']);
        }
        if ($user->isDeactivated()) {
            throw ValidationException::withMessages(['account' => 'Akun ini sudah dinonaktifkan. Hubungi HR.']);
        }
        RateLimiter::clear($key);

        $user->forceFill(['password' => $this->newPassword])->save();
        DB::table('employee_api_tokens')->where('user_id', $user->id)->delete();
        Session::flash('status', 'Password diganti. Silakan masuk dengan password baru.');
        $this->redirectRoute('login');
    }

    public function login(): void
    {
        $this->validate();
        $this->form->authenticate();
        Session::regenerate();
        $this->redirectIntended(default: route('hris.index', absolute: false));
    }

    /** Fill in a demo account. Only works on a developer's machine. */
    public function useDemo(string $username): void
    {
        abort_unless($this->demoAccounts()->contains('username', $username), 404);

        $this->form->username = $username;
        if ($username === self::SUPERUSER) {
            $this->form->password = '';
            $this->resetErrorBag();
            $this->js("document.getElementById('password')?.focus()");

            return;
        }
        $this->form->password = DemoSeeder::PASSWORD;
        $this->resetErrorBag();
    }

    /** @return Collection<int, User> */
    public function demoAccounts(): Collection
    {
        return app()->environment('local')
            ? User::with('roles')->where('username', self::SUPERUSER)
                ->get()->concat(User::with('roles')->where('email', 'like', '%'.DemoSeeder::DOMAIN)->where('username', 'like', '%.demo')->where('username', '!=', 'admin.demo')->orderBy('id')->get())
            : collect();
    }
}; ?>

{{-- Kedua formulir ditumpuk di sel yang sama: tinggi kartu tetap, dan pindah tab cukup bergeser tanpa memuat ulang. --}}
<div class="login-panes" data-login-panes>
    <div wire:ignore.self @class(['login-pane', 'is-active' => ! $changing]) data-login-pane="login" @if ($changing) inert @endif>
            <h2 class="text-2xl font-extrabold tracking-tight">Masuk</h2>
            <p class="mt-1 text-[14px] text-muted">Pakai akun yang diberikan HR.</p>
            <x-auth-session-status class="mt-5" :status="session('status')" />

            <form wire:submit="login" class="mt-7 grid gap-4">
                <div>
                    <label class="label" for="username">Username</label>
                    <input wire:model="form.username" id="username" name="username" type="text" placeholder="Nama pengguna" class="input input-lg" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" @error('form.username') aria-invalid="true" @enderror>
                    @error('form.username')<p class="error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">Password</label>
                    <div class="relative" data-reveal>
                        <input wire:model="form.password" id="password" name="password" type="password" placeholder="Password" class="input input-lg pr-12" required autocomplete="current-password">
                        <button type="button" class="absolute top-1/2 right-2 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-muted hover:bg-mist hover:text-ink" aria-label="Tampilkan password" aria-pressed="false">
                            <x-icon name="eye" class="size-5" data-shown="false" /><x-icon name="eye-off" class="hidden size-5" data-shown="true" />
                        </button>
                    </div>
                    @error('form.password')<p class="error" role="alert">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-center gap-2.5 text-[13px]"><input wire:model="form.remember" type="checkbox" class="check" name="remember"> Tetap masuk di perangkat ini</label>
                <button type="submit" class="btn login-submit h-12 rounded-xl text-base" wire:loading.attr="disabled" wire:target="login"><span wire:loading.remove wire:target="login">Masuk</span><span wire:loading wire:target="login">Memeriksa…</span></button>
                <a href="{{ route('login', ['tab' => 'password']) }}" class="btn h-12 rounded-xl text-base" data-login-tab="password">Ganti password</a>
            </form>
        @php($demoAccounts = $this->demoAccounts())
        @if ($demoAccounts->isNotEmpty())
            <details class="mt-6 border-t border-line-2 pt-4">
                <summary class="cursor-pointer text-[13px] font-semibold">Akun demo <span class="font-normal text-muted">(hanya di komputer lokal)</span></summary>
                <ul class="mt-2 divide-y divide-line-2">
                    @foreach ($demoAccounts as $account)
                        <li><button type="button" wire:click="useDemo('{{ $account->username }}')" class="flex w-full items-center justify-between py-2 text-left text-[13px] hover:text-fiber"><span class="font-medium">{{ $account->primaryRoleName() }}</span><span class="text-right text-muted">{{ $account->username }}</span></button></li>
                    @endforeach
                </ul>
            </details>
        @endif
    </div>
    <div wire:ignore.self @class(['login-pane', 'is-active' => $changing]) data-login-pane="password" @unless ($changing) inert @endunless>
            <h2 class="text-2xl font-extrabold tracking-tight">Ganti password</h2>
            <p class="mt-1 text-[14px] text-muted">Pakai username dan password Anda saat ini.</p>
            <form wire:submit="changePassword" class="mt-7 grid gap-4">
                <div>
                    <label class="label" for="account">Username</label>
                    <input wire:model="account" id="account" type="text" placeholder="Nama pengguna" class="input input-lg" required autocomplete="username" autocapitalize="none" spellcheck="false" @error('account') aria-invalid="true" @enderror>
                    @error('account')<p class="error" role="alert">{{ $message }}</p>@enderror
                </div>
                @foreach (['oldPassword' => ['Password saat ini', 'current-password'], 'newPassword' => ['Password baru', 'new-password'], 'newPassword_confirmation' => ['Ulangi password baru', 'new-password']] as $field => [$label, $complete])
                    <div>
                        <label class="label" for="{{ $field }}">{{ $label }}</label>
                        <div class="relative" data-reveal>
                            <input wire:model="{{ $field }}" id="{{ $field }}" type="password" class="input input-lg pr-12" required autocomplete="{{ $complete }}" @error($field) aria-invalid="true" @enderror>
                            <button type="button" class="absolute top-1/2 right-2 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-muted hover:bg-mist hover:text-ink" aria-label="Tampilkan password" aria-pressed="false">
                                <x-icon name="eye" class="size-5" data-shown="false" /><x-icon name="eye-off" class="hidden size-5" data-shown="true" />
                            </button>
                        </div>
                        @error($field)<p class="error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <p class="text-xs text-muted">Minimal {{ EmployeeAccounts::MIN_PASSWORD }} karakter, berisi huruf dan angka. Aplikasi Android di perangkat lain ikut keluar.</p>
                <button type="submit" class="btn login-submit h-12 rounded-xl text-base" wire:loading.attr="disabled" wire:target="changePassword"><span wire:loading.remove wire:target="changePassword">Ganti password</span><span wire:loading wire:target="changePassword">Menyimpan…</span></button>
                <a href="{{ route('login') }}" class="btn h-12 rounded-xl text-base" data-login-tab="login">Kembali ke halaman masuk</a>
            </form>
    </div>
</div>
