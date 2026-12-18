<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Pembuat nomor dokumen berurutan: PREFIX-YYYYMMDD-0001.
 * Dipanggil di dalam DB::transaction agar kunci baris bertahan sampai commit.
 */
class DocumentNumber
{
    public static function next(string $prefix, ?\DateTimeInterface $date = null): string
    {
        $period = ($date ? \Illuminate\Support\Carbon::instance($date) : now())->format('Ymd');
        // Atomik & bebas deadlock: baris dikunci tulis sekali, nilai dibaca lewat LAST_INSERT_ID() milik koneksi ini.
        DB::statement('INSERT INTO document_sequences (prefix, period, last_number) VALUES (?, ?, LAST_INSERT_ID(1))
            ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)', [$prefix, $period]);
        $number = (int) DB::selectOne('SELECT LAST_INSERT_ID() AS n')->n;

        return sprintf('%s-%s-%04d', $prefix, $period, $number);
    }

    /** Kode master sederhana (PRD000001) berdasarkan id terakhir + 1, dengan lock. */
    public static function masterCode(string $table, string $prefix, int $pad = 6): string
    {
        $next = (int) DB::table($table)->lockForUpdate()->max('id') + 1;
        do {
            $code = $prefix.str_pad((string) $next, $pad, '0', STR_PAD_LEFT);
            $exists = DB::table($table)->where('code', $code)->exists();
            $next++;
        } while ($exists);

        return $code;
    }
}
