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
            'username' => ['required', 'string', 'alpha_dash', 'min:3', 'max:50', 'unique:users,username'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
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
