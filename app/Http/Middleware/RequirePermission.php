<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * perm:key1,key2 → lolos bila pengguna memiliki SALAH SATU permission.
 * Permission dikelola dinamis dari menu Hak Akses.
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $user = $request->user();
        if (! $user || ! $user->hasPermission(...$permissions)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Anda tidak memiliki hak akses untuk tindakan ini.'], 403);
            }
            abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        return $next($request);
    }
}
