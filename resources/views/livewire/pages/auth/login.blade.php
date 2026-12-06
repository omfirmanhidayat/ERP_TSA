<?php

use App\Livewire\Forms\LoginForm;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    /** The superuser account listed on the sign-in page of a developer's machine. Only its username is filled in: the password is typed. */
    public const SUPERUSER = 'admin';

    public LoginForm $form;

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

<div>
    <h2 class="text-[28px] font-extrabold tracking-tight">Selamat datang 👋</h2>
    <p class="mt-1.5 text-[15px] text-muted">Masuk dengan akun yang diberikan HR.</p>
    <x-auth-session-status class="mt-5" :status="session('status')" />

    <form wire:submit="login" class="mt-8 grid gap-5">
        <div>
            <label class="label" for="username">Username</label>
            <div class="relative">
                <x-icon name="user" class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted" />
                <input wire:model="form.username" id="username" name="username" type="text" placeholder="Nama pengguna" class="input input-lg pl-12" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" @error('form.username') aria-invalid="true" @enderror>
            </div>
            @error('form.username')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="label" for="password">Password</label>
            <div class="relative" data-reveal>
                <x-icon name="lock" class="pointer-events-none absolute top-1/2 left-4 size-5 -translate-y-1/2 text-muted" />
                <input wire:model="form.password" id="password" name="password" type="password" placeholder="Password" class="input input-lg pr-12 pl-12" required autocomplete="current-password">
                <button type="button" class="absolute top-1/2 right-2 flex size-9 -translate-y-1/2 items-center justify-center rounded-lg text-muted hover:bg-mist hover:text-ink" aria-label="Tampilkan password" aria-pressed="false">
                    <x-icon name="eye" class="size-5" data-shown="false" /><x-icon name="eye-off" class="hidden size-5" data-shown="true" />
                </button>
            </div>
            @error('form.password')<p class="error" role="alert">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2.5 text-[13px]"><input wire:model="form.remember" type="checkbox" class="check" name="remember"> Tetap masuk di perangkat ini</label>
        <button type="submit" class="btn btn-primary h-13 rounded-xl text-base" wire:loading.attr="disabled" wire:target="login"><span wire:loading.remove wire:target="login">Masuk</span><span wire:loading wire:target="login">Memeriksa…</span></button>
    </form>

    @php($demoAccounts = $this->demoAccounts())
    @if ($demoAccounts->isNotEmpty())
        <section class="mt-8 border-t border-line-2 pt-5">
            <h3 class="text-[13px] font-semibold">Akun demo <span class="font-normal text-muted">(hanya di komputer lokal)</span></h3>
            <ul class="mt-2 divide-y divide-line-2">
                @foreach ($demoAccounts as $account)
                    <li><button type="button" wire:click="useDemo('{{ $account->username }}')" class="flex w-full items-center justify-between py-2 text-left text-[13px] hover:text-fiber"><span class="font-medium">{{ $account->primaryRoleName() }}</span><span class="text-right text-muted">{{ $account->username }}</span></button></li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
