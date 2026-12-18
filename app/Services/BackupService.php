<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Backup & restore database MySQL/MariaDB ke file .sql.gz.
 *
 * - Memakai mysqldump/mysql bawaan XAMPP bila ditemukan (cepat).
 * - Bila tidak ditemukan, memakai pembuat dump berbasis PHP (tanpa dependensi).
 * - Lokasi folder backup dapat diarahkan ke hard disk eksternal lewat BACKUP_PATH.
 */
class BackupService
{
    public function directory(): string
    {
        $dir = config('smartmart.backup.path') ?: storage_path('app/backups');
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }
        if (! is_writable($dir)) {
            throw new BusinessException("Folder backup tidak dapat ditulisi: {$dir}");
        }

        return rtrim($dir, '/\\');
    }

    public function create(string $type = 'manual', ?int $userId = null): Backup
    {
        @set_time_limit(0);
        $name = 'smartmart-'.now()->format('Ymd-His').'-'.$type.'.sql.gz';
        $path = $this->directory().DIRECTORY_SEPARATOR.$name;
        try {
            $binary = $this->binary('mysqldump');
            $binary ? $this->dumpWithBinary($binary, $path) : $this->dumpWithPhp($path);
            $max = config('smartmart.backup.max_file_mb');
            clearstatcache(true, $path);
            if ($max && filesize($path) > $max * 1048576) {
                $mb = number_format(filesize($path) / 1048576, 2, ',', '.');
                throw new \RuntimeException("ukuran backup {$mb} MB melebihi batas berkas di server ({$max} MB). Gunakan tombol \"Unduh Backup Langsung\" agar backup tersimpan di komputer Anda.");
            }
            $backup = Backup::create(['filename' => $name, 'path' => $path, 'size' => filesize($path), 'type' => $type, 'status' => 'success',
                'message' => $binary ? 'mysqldump' : 'php-dumper', 'user_id' => $userId]);
            AuditLogger::log('backup', 'system', "Backup database {$name} (".number_format(filesize($path) / 1048576, 2).' MB)', $backup, null, null, $userId);
            $this->prune();

            return $backup;
        } catch (\Throwable $e) {
            @unlink($path);
            Backup::create(['filename' => $name, 'path' => $path, 'type' => $type, 'status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000), 'user_id' => $userId]);
            throw new BusinessException('Backup gagal: '.$e->getMessage());
        }
    }

    public function restore(string $file, ?int $userId = null): void
    {
        @set_time_limit(0);
        if (! is_file($file)) {
            throw new BusinessException('File backup tidak ditemukan.');
        }
        try {
            $this->create('pre-restore', $userId); // jaring pengaman
        } catch (BusinessException $e) {
            throw new BusinessException('Restore dibatalkan karena backup pengaman tidak dapat dibuat ('.$e->getMessage().'). Data tidak diubah. Unduh backup langsung terlebih dahulu, lalu lakukan restore lewat phpMyAdmin.');
        }
        $binary = $this->binary('mysql');
        $binary ? $this->restoreWithBinary($binary, $file) : $this->restoreWithPhp($file);
        app(SettingService::class)->flush();
        AuditLogger::log('restore', 'system', 'Restore database dari '.basename($file), null, null, null, $userId);
    }

    /** Hapus backup terjadwal lama di luar jumlah yang disimpan. */
    public function prune(): void
    {
        $keep = max(1, (int) setting('backup_keep', 14));
        Backup::where('type', 'scheduled')->where('status', 'success')->orderByDesc('id')->skip($keep)->take(1000)->get()
            ->each(function (Backup $b) {
                @unlink($b->path);
                $b->delete();
            });
    }

    protected function binary(string $name): ?string
    {
        // Shared hosting (mis. InfinityFree): proc_open dimatikan dan open_basedir
        // membuat is_file() di luar folder akun memicu warning. Pakai dumper PHP.
        if (config('smartmart.backup.method') === 'php' || ! function_exists('proc_open')) {
            return null;
        }
        $env = config('smartmart.backup.'.($name === 'mysqldump' ? 'mysqldump' : 'mysql'));
        $candidates = array_filter([$env, PHP_OS_FAMILY === 'Windows' ? "C:\\xampp\\mysql\\bin\\{$name}.exe" : null, "/opt/lampp/bin/{$name}", "/usr/bin/{$name}", "/usr/local/bin/{$name}"]);
        foreach ($candidates as $c) {
            if (@is_file($c) && @is_executable($c)) {
                return $c;
            }
        }

        return null;
    }

    protected function cfg(): array
    {
        $c = config('database.connections.'.config('database.default'));

        return [$c['host'], (string) $c['port'], $c['username'], (string) $c['password'], $c['database']];
    }

    protected function dumpWithBinary(string $bin, string $path): void
    {
        [$host, $port, $user, $pass, $db] = $this->cfg();
        $process = new Process([$bin, '--host='.$host, '--port='.$port, '--user='.$user, '--single-transaction', '--routines', '--default-character-set=utf8mb4', '--add-drop-table', $db],
            null, ['MYSQL_PWD' => $pass]);
        $process->setTimeout(3600);
        $gz = gzopen($path, 'wb6');
        $process->run(function ($type, $buffer) use ($gz) {
            if ($type === Process::OUT) {
                gzwrite($gz, $buffer);
            }
        });
        gzclose($gz);
        if (! $process->isSuccessful()) {
            throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'mysqldump gagal');
        }
    }

    protected function restoreWithBinary(string $bin, string $file): void
    {
        [$host, $port, $user, $pass, $db] = $this->cfg();
        $process = new Process([$bin, '--host='.$host, '--port='.$port, '--user='.$user, '--default-character-set=utf8mb4', $db], null, ['MYSQL_PWD' => $pass]);
        $process->setTimeout(3600);
        $gz = gzopen($file, 'rb');
        $sql = '';
        while (! gzeof($gz)) {
            $sql .= gzread($gz, 1 << 20);
        }
        gzclose($gz);
        $process->setInput($sql);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new BusinessException('Restore gagal: '.trim($process->getErrorOutput()));
        }
    }

    /** Dump berbasis PHP: satu pernyataan SQL per baris agar mudah di-restore. */
    protected function dumpWithPhp(string $path): void
    {
        $gz = gzopen($path, 'wb6');
        $this->writePhpDump(fn (string $chunk) => gzwrite($gz, $chunk));
        gzclose($gz);
    }

    /**
     * Mengalirkan backup (.sql.gz) langsung ke browser tanpa menyimpan berkas di server.
     * Cocok untuk shared hosting yang membatasi ukuran berkas (InfinityFree: 10 MB).
     */
    public function stream(): void
    {
        @set_time_limit(0);
        $ctx = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $this->writePhpDump(function (string $chunk) use ($ctx) {
            echo deflate_add($ctx, $chunk, ZLIB_NO_FLUSH);
            if (ob_get_level() > 0) {
                @ob_flush();
            }
            flush();
        });
        echo deflate_add($ctx, '', ZLIB_FINISH);
        flush();
    }

    /** Dumper SQL murni PHP; setiap potongan teks diteruskan ke $write. */
    protected function writePhpDump(callable $write): void
    {
        $pdo = DB::connection()->getPdo();
        $write("-- SMARTMART AI POS backup ".now()->toDateTimeString()."\nSET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n");
        $tables = array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'));
        foreach ($tables as $table) {
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `{$table}`"))[1];
            $write("DROP TABLE IF EXISTS `{$table}`;\n".str_replace("\n", ' ', $create).";\n");
            $offset = 0;
            do {
                $rows = DB::table($table)->offset($offset)->limit(1000)->get()->map(fn ($r) => (array) $r)->all();
                if ($rows) {
                    $cols = '`'.implode('`,`', array_keys($rows[0])).'`';
                    $values = array_map(fn ($row) => '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')', $rows);
                    $write("INSERT INTO `{$table}` ({$cols}) VALUES ".implode(',', $values).";\n"); // PDO::quote meng-escape baris baru → satu baris
                }
                $offset += 1000;
            } while (count($rows) === 1000);
        }
        $write("SET FOREIGN_KEY_CHECKS=1;\n");
    }

    protected function restoreWithPhp(string $file): void
    {
        $gz = gzopen($file, 'rb');
        $pdo = DB::connection()->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $buffer = '';
        try {
            while (($line = gzgets($gz)) !== false) {
                $trim = trim($line);
                if ($buffer === '' && ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '/*!'))) {
                    if (str_starts_with($trim, '/*!') && str_ends_with($trim, ';')) {
                        $pdo->exec($trim);
                    }
                    continue;
                }
                $buffer .= $line;
                if (str_ends_with($trim, ';')) {
                    $pdo->exec($buffer);
                    $buffer = '';
                }
            }
        } finally {
            gzclose($gz);
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        }
    }
}
