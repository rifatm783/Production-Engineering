<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        // Batas percobaan GAGAL per username + alamat IP (5 kali per menit).
        // Login yang berhasil tidak dihitung, sehingga banyak karyawan yang
        // berbagi satu jaringan kantor tetap bisa masuk bersamaan.
        $key = Str::lower($credentials['username']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'username' => "Terlalu banyak percobaan login gagal. Coba lagi dalam {$seconds} detik.",
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            ActivityLogger::log('auth.failed', "Percobaan login gagal untuk username \"{$credentials['username']}\".");

            throw ValidationException::withMessages([
                'username' => 'Username atau kata sandi salah.',
            ]);
        }

        RateLimiter::clear($key);

        /** @var User $user */
        $user = Auth::user();

        // Akun Operator yang belum disetujui (atau ditolak/nonaktif) tidak boleh masuk.
        if (! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = match ($user->status) {
                User::STATUS_PENDING => 'Akun Anda masih menunggu persetujuan Admin/Supervisor.',
                User::STATUS_REJECTED => 'Pendaftaran akun Anda ditolak. Hubungi Admin/Supervisor.',
                default => 'Akun Anda dinonaktifkan. Hubungi Admin/Supervisor.',
            };

            ActivityLogger::log('auth.blocked', "Login ditolak untuk {$user->username} (status: {$user->status}).", $user, [], $user->id);

            throw ValidationException::withMessages(['username' => $message]);
        }

        $request->session()->regenerate();
        ActivityLogger::log('auth.login', "{$user->name} masuk ke sistem.", $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        ActivityLogger::log('auth.logout', "{$user->name} keluar dari sistem.", $user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar.');
    }
}
