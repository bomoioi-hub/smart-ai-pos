<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mengekspor hasil AI (model terpilih, metrik, prediksi, rekomendasi) ke berkas SQL
 * agar dapat diimpor ke server hosting yang tidak bisa menjalankan layanan AI Python
 * (mis. InfinityFree). Jalankan di komputer lokal setelah Train/Generate Prediction.
 *
 * Syarat: ID produk di hosting sama dengan di lokal (database hosting berasal dari
 * database lokal yang sama). Berkas hanya mengganti isi tabel ai_*; data lain tidak disentuh.
 */
class AiExportHosting extends Command
{
    protected $signature = 'ai:export-hosting {--output= : Lokasi berkas SQL (bawaan storage/app/ai-hasil-hosting.sql)}';

    protected $description = 'Ekspor hasil AI ke berkas SQL untuk diimpor ke database hosting';

    /** Urutan aman untuk foreign key. */
    protected array $tables = ['ai_jobs', 'ai_model_runs', 'ai_forecasts', 'ai_recommendations'];

    public function handle(): int
    {
        $path = $this->option('output') ?: storage_path('app/ai-hasil-hosting.sql');
        $pdo = DB::connection()->getPdo();
        $fh = fopen($path, 'wb');
        fwrite($fh, '-- SMARTMART AI POS: hasil AI untuk hosting, dibuat '.now()->toDateTimeString()."\n"
            ."-- Impor lewat phpMyAdmin ke database hosting. Hanya tabel ai_* yang diganti.\n"
            ."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
        foreach (array_reverse($this->tables) as $t) {
            fwrite($fh, "DELETE FROM `{$t}`;\n");
        }
        $total = 0;
        foreach ($this->tables as $t) {
            $n = 0;
            DB::table($t)->orderBy('id')->chunk(500, function ($rows) use ($fh, $t, $pdo, &$n) {
                $rows = $rows->map(fn ($r) => (array) $r)->all();
                $cols = '`'.implode('`,`', array_keys($rows[0])).'`';
                $values = array_map(fn ($row) => '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')', $rows);
                fwrite($fh, "INSERT INTO `{$t}` ({$cols}) VALUES ".implode(",\n", $values).";\n");
                $n += count($rows);
            });
            $this->line(sprintf('  %-20s %6d baris', $t, $n));
            $total += $n;
        }
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);

        $size = filesize($path);
        $this->info("Selesai: {$total} baris → {$path} (".number_format($size / 1048576, 2).' MB)');
        if ($size > 10 * 1048576) {
            $this->warn('Berkas lebih dari 10 MB; InfinityFree menolak berkas sebesar ini. Kompres menjadi .zip/.gz sebelum diunggah ke phpMyAdmin.');
        }

        return self::SUCCESS;
    }
}
