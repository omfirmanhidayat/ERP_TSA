<?php

namespace App\Http\Controllers;

use App\Services\EmployeeAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountPasswordController extends Controller
{
    public function edit(): View
    {
        return view('account.password');
    }

    /**
     * Ganti password akun sendiri. Sesi aplikasi Android di perangkat lain ikut keluar.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', Password::min(EmployeeAccounts::MIN_PASSWORD)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.different' => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        DB::table('employee_api_tokens')->where('user_id', $user->id)->delete();
        $request->session()->regenerate();

        return redirect()->route('account.password')->with('status', 'Password diganti. Masuk ulang di aplikasi Android dengan password baru.');
    }
}
