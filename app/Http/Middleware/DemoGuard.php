<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode demo publik (DEMO_MODE=true): akun demo diketahui semua orang, jadi aksi yang
 * dapat merusak demo, membuka data sistem, atau membebani hosting gratis diblokir.
 * Operasional (kasir, stok, pembelian, laporan) tetap dapat dicoba.
 */
class DemoGuard
{
    public const MESSAGE = 'Fitur ini dinonaktifkan pada mode demo.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('smartmart.demo.enabled') || ! $this->blocked($request)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return redirect()->back(fallback: route('dashboard'))->with('error', self::MESSAGE);
    }

    protected function blocked(Request $request): bool
    {
        $name = (string) $request->route()?->getName();
        $path = $request->path();
        $write = ! $request->isMethodSafe();

        // Login & logout selalu boleh.
        if (in_array($name, ['login.attempt', 'logout'], true)) {
            return false;
        }
        // Menu Sistem (pengaturan, pengguna, hak akses, lokasi, hari libur, backup): hanya lihat.
        if ($write && str_starts_with($path, 'system/')) {
            return true;
        }
        // Unduhan backup berisi seluruh database dan berat bagi CPU hosting.
        if (in_array($name, ['backups.download', 'backups.download-now'], true)) {
            return true;
        }
        // Kata sandi & PIN akun demo bersama tidak boleh diganti pengunjung.
        if ($name === 'profile.update') {
            return true;
        }
        // Tidak ada penghapusan, kecuali membuang transaksi tertahan milik kasir.
        if ($request->isMethod('DELETE') && $name !== 'pos.held.destroy') {
            return true;
        }
        // Tidak ada unggahan berkas (foto produk, import Excel, logo).
        if ($write && count($request->allFiles()) > 0) {
            return true;
        }

        return false;
    }
}
