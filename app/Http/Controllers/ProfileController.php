<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:150', 'unique:users,email,'.$user->id],
            'phone' => ['nullable', 'string', 'max:30'],
            'current_password' => ['required_with:password,pin', 'nullable', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)->letters()->numbers()],
            'pin' => ['nullable', 'digits_between:4,8'],
        ], [], ['current_password' => 'kata sandi saat ini', 'password' => 'kata sandi baru', 'pin' => 'PIN']);

        $user->fill(['name' => $data['name'], 'email' => $data['email'] ?? null, 'phone' => $data['phone'] ?? null]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            AuditLogger::log('password_change', 'auth', "{$user->name} mengganti kata sandi", $user);
        }
        if (! empty($data['pin'])) {
            $user->pin = Hash::make($data['pin']);
            AuditLogger::log('pin_change', 'auth', "{$user->name} mengganti PIN otorisasi", $user);
        }
        $user->save();

        return back()->with('success', 'Profil berhasil diperbarui.');
    }
}
