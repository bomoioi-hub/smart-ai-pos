<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Uji konkurensi NYATA: beberapa proses PHP terpisah melakukan checkout bersamaan
 * (seperti beberapa komputer kasir di jaringan LAN). Data harus di-commit, sehingga
 * kelas ini memakai DatabaseMigrations (bukan transaksi pembungkus).
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    /** @return array<int, array> */
    protected function runParallel(array $jobs): array
    {
        $procs = [];
        foreach ($jobs as $j) {
            $p = new Process(array_merge([PHP_BINARY, base_path('tests/Concurrency/checkout_worker.php')], array_map('strval', $j)), base_path(),
                ['DB_DATABASE' => 'smartmart_test', 'APP_ENV' => 'testing']);
            $p->setTimeout(60);
            $p->start();
            $procs[] = $p;
        }
        return array_map(function (Process $p) {
            $p->wait();
            return json_decode(trim($p->getOutput()), true) ?? ['ok' => false, 'error' => $p->getErrorOutput()];
        }, $procs);
    }

    public function test_parallel_cashiers_never_oversell_or_double_deduct(): void
    {
        $product = $this->product([], [[5, null, 7000]]);
        $cashiers = collect(range(1, 8))->map(function ($i) {
            $u = $this->makeUser('cashier', ['username' => "ksr{$i}"]);
            $this->openShift($u);
            return $u;
        });
        $results = $this->runParallel($cashiers->map(fn ($u) => [$u->id, $product->id, 1, (string) Str::uuid()])->all());

        $ok = collect($results)->where('ok', true);
        $this->assertCount(5, $ok, 'Tepat 5 checkout berhasil: '.json_encode($results));
        $this->assertTrue(collect($results)->where('ok', false)->every(fn ($r) => str_contains($r['error'], 'tidak mencukupi')), json_encode($results));
        $this->assertEquals(0, (float) $product->fresh()->stock);
        $this->assertSame(5, Sale::count());
        $this->assertSame(5, StockMovement::where('type', 'sale')->count());
        $this->assertSame(5, $ok->pluck('invoice')->unique()->count(), 'Nomor invoice tidak boleh ganda');
        $this->assertEquals(0, (float) $product->batches()->sum('qty_remaining'));
    }

    public function test_parallel_retries_with_same_uuid_create_exactly_one_sale(): void
    {
        $product = $this->product([], [[50, null, 7000]]);
        $cashier = $this->user('kasir1');
        $this->openShift($cashier);
        $uuid = (string) Str::uuid();
        $results = $this->runParallel(array_fill(0, 4, [$cashier->id, $product->id, 2, $uuid]));

        $this->assertTrue(collect($results)->every(fn ($r) => $r['ok']), json_encode($results));
        $this->assertSame(1, collect($results)->pluck('sale')->unique()->count());
        $this->assertSame(1, Sale::count());
        $this->assertEquals(48, (float) $product->fresh()->stock);
    }
}
