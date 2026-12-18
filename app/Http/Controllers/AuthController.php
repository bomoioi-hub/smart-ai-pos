<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        $demoUsers = config('smartmart.demo.enabled')
            ? \App\Models\User::with('role')->where('is_active', true)->orderBy('id')->get(['id', 'username', 'name', 'role_id', 'pin'])
            : collect();

        return view('auth.login', compact('demoUsers'));
    }

    /** Login dengan pembatasan percobaan (per username + IP). */
    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:100'],
        ], [], ['username' => 'username', 'password' => 'kata sandi']);

        $key = 'login:'.Str::lower($data['username']).'|'.$request->ip();
        $max = max(3, (int) setting('max_login_attempts', 5));
        if (RateLimiter::tooManyAttempts($key, $max)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages(['username' => "Terlalu banyak percobaan login. Coba lagi dalam ".ceil($seconds / 60).' menit.']);
        }

        $user = User::where('username', $data['username'])->first();
        if (! $user || ! $user->is_active || ! Auth::attempt(['username' => $data['username'], 'password' => $data['password']], $request->boolean('remember'))) {
            RateLimiter::hit($key, 15 * 60);
            AuditLogger::log('login_failed', 'auth', "Login gagal untuk username '{$data['username']}'", $user, null, null, $user?->id);
            $msg = $user && ! $user->is_active ? 'Akun tidak aktif. Hubungi administrator.' : 'Username atau kata sandi salah.';
            throw ValidationException::withMessages(['username' => $msg]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => config('smartmart.demo.enabled') ? null : $request->ip()])->save();
        AuditLogger::log('login', 'auth', "{$user->name} login", $user);

        $home = $user->hasPermission('dashboard.view') ? route('dashboard') : ($user->hasPermission('pos.access') ? route('pos.index') : route('profile.edit'));

        return redirect()->intended($home);
    }

    public function logout(Request $request)
    {
        if ($user = $request->user()) {
            AuditLogger::log('logout', 'auth', "{$user->name} logout", $user);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah keluar.');
    }
}
