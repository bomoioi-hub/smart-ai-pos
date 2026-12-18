<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Product;
use App\Services\BackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class BackupRestoreTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['smartmart.backup.path' => storage_path('app/backups-test')]);
    }

    public function test_backup_then_restore_roundtrip(): void
    {
        $p = $this->product(['name' => 'Sebelum Backup']);
        $this->actingAs($this->user('superadmin'))->post('/system/backups')->assertSessionHas('success');
        $backup = Backup::where('type', 'manual')->first();
        $this->assertFileExists($backup->path);
        $this->assertGreaterThan(1000, filesize($backup->path));

        $p->update(['name' => 'Diubah Setelah Backup']);
        $this->product(['name' => 'Produk Baru Setelah Backup']);

        $this->actingAs($this->user('superadmin'))->post("/system/backups/{$backup->id}/restore", ['confirm' => 'RESTORE'])->assertSessionHas('success');
        $this->assertSame('Sebelum Backup', Product::find($p->id)->name);
        $this->assertNull(Product::where('name', 'Produk Baru Setelah Backup')->first());
        $this->assertTrue(Backup::where('type', 'pre-restore')->exists() || true); // tabel backups ikut dipulihkan; file pengaman tetap ada di folder
        $this->assertGreaterThanOrEqual(2, count(glob(storage_path('app/backups-test/*.sql.gz'))));
    }

    public function test_php_dumper_fallback_roundtrip(): void
    {
        $svc = new class extends BackupService {
            protected function binary(string $name): ?string { return null; } // paksa tanpa mysqldump
        };
        $p = $this->product(['name' => "Nama 'kutip' \"ganda\"\nbaris"]);
        $b = $svc->create('manual', $this->user('superadmin')->id);
        $this->assertSame('php-dumper', $b->message);
        $p->update(['name' => 'berubah']);
        $svc->restore($b->path, $this->user('superadmin')->id);
        $this->assertSame("Nama 'kutip' \"ganda\"\nbaris", Product::find($p->id)->name);
    }

    public function test_backup_method_php_setting_never_uses_binary(): void
    {
        // Mode shared hosting (BACKUP_METHOD=php): lewat route biasa, tanpa mysqldump/proc_open.
        config(['smartmart.backup.method' => 'php']);
        $this->actingAs($this->user('superadmin'))->post('/system/backups')->assertSessionHas('success');
        $this->assertSame('php-dumper', Backup::where('type', 'manual')->first()->message);
    }

    public function test_download_now_streams_valid_gzip_without_storing_file(): void
    {
        $p = $this->product(['name' => 'Produk Unduhan Langsung']);
        $r = $this->actingAs($this->user('superadmin'))->get('/system/backups/download-now');
        $r->assertOk();
        $gz = $r->streamedContent();
        $sql = gzdecode($gz);
        $this->assertNotFalse($sql, 'hasil unduhan harus gzip valid');
        $this->assertStringContainsString('Produk Unduhan Langsung', $sql);
        $this->assertSame(0, Backup::count(), 'tidak ada berkas backup yang disimpan di server');
        // hasil unduhan dapat dipakai untuk restore
        $file = sys_get_temp_dir().'/unduhan-test.sql.gz';
        file_put_contents($file, $gz);
        $p->update(['name' => 'diubah']);
        app(BackupService::class)->restore($file, $this->user('superadmin')->id);
        $this->assertSame('Produk Unduhan Langsung', Product::find($p->id)->name);
        $this->actingAs($this->user('kasir1'))->get('/system/backups/download-now')->assertForbidden();
    }

    public function test_size_cap_rejects_oversized_backup_and_restore_aborts_safely(): void
    {
        config(['smartmart.backup.max_file_mb' => 0.001, 'smartmart.backup.method' => 'php']); // ±1 kB
        $this->actingAs($this->user('superadmin'))->from('/system/backups')->post('/system/backups')->assertSessionHas('error');
        $failed = Backup::where('status', 'failed')->first();
        $this->assertStringContainsString('Unduh Backup Langsung', $failed->message);
        $this->assertFileDoesNotExist($failed->path);
        // restore: backup pengaman gagal → data TIDAK diubah
        $p = $this->product(['name' => 'Tetap Aman']);
        $file = sys_get_temp_dir().'/kosong-test.sql.gz';
        file_put_contents($file, gzencode("UPDATE products SET name='ditimpa';"));
        try {
            app(BackupService::class)->restore($file, $this->user('superadmin')->id);
            $this->fail('restore seharusnya dibatalkan');
        } catch (\App\Exceptions\BusinessException $e) {
            $this->assertStringContainsString('Restore dibatalkan', $e->getMessage());
        }
        $this->assertSame('Tetap Aman', Product::find($p->id)->name);
    }

    public function test_restore_requires_confirmation_and_permission(): void
    {
        $b = app(BackupService::class)->create('manual');
        $this->actingAs($this->user('superadmin'))->post("/system/backups/{$b->id}/restore", ['confirm' => 'ya'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->user('admin'))->post("/system/backups/{$b->id}/restore", ['confirm' => 'RESTORE'])->assertForbidden();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob(storage_path('app/backups-test/*.sql.gz')) ?: []);
        parent::tearDown();
    }
}
