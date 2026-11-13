<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setelah kata sandi direset oleh Admin, pengguna hanya boleh membuka
 * halaman Profil (untuk mengganti kata sandi) dan Keluar.
 */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs('profile.*', 'logout')) {
            return redirect()->route('profile.edit')
                ->with('error', 'Kata sandi Anda baru saja direset oleh Admin/Supervisor. Ganti kata sandi terlebih dahulu sebelum memakai sistem.');
        }

        return $next($request);
    }
}
