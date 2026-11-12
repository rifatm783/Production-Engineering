<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, tanda hubung, dan garis bawah (tanpa spasi).',
        ]);

        // Role & status ditetapkan server, tidak dapat diisi dari form.
        $user = User::create([
            ...$data,
            'role' => User::ROLE_OPERATOR,
            'status' => User::STATUS_PENDING,
        ]);

        ActivityLogger::log('account.register', "Pendaftaran Operator baru: {$user->name} ({$user->username}).", $user, [], $user->id);

        return redirect()->route('login')->with('status', 'Pendaftaran berhasil. Akun Anda dapat digunakan setelah disetujui Admin/Supervisor.');
    }
}
