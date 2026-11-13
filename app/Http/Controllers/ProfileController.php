<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'logs' => ActivityLog::where('user_id', $request->user()->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $before = $user->only(['name', 'email']);
        $user->update($data);
        if ($changes = ActivityLogger::diff($before, $user->only(['name', 'email']))) {
            ActivityLogger::log('profile.update', 'Memperbarui data profil.', $user, $changes);
        }

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);

        $request->user()->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();
        ActivityLogger::log('profile.password', 'Mengganti kata sandi.', $request->user());

        return back()->with('success', 'Kata sandi berhasil diganti.');
    }
}
