<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    protected function assertLedgerConsistent($product): void
    {
        $p = $product->fresh();
        $this->assertEqualsWithDelta((float) $p->stock, (float) StockMovement::where('product_id', $p->id)->sum('qty'), 0.001, 'Stok ≠ kartu stok');
        $this->assertEqualsWithDelta((float) $p->stock, (float) $p->stocks()->sum('qty'), 0.001, 'Stok ≠ stok per lokasi');
        $this->assertEqualsWithDelta(max(0, (float) $p->stock), (float) $p->batches()->sum('qty_remaining'), 0.001, 'Stok ≠ sisa batch');
    }

    public function test_receive_updates_weighted_average_cost(): void
    {
        $p = $this->product(['purchase_price' => 1000, 'average_cost' => 1000], [[10, null, 1000]]);
        app(InventoryService::class)->receive($p->id, $this->salesLocation()->id, 10, 'purchase_receipt', ['unit_cost' => 2000, 'update_cost' => true]);
        $this->assertEquals(1500, (float) $p->fresh()->average_cost);
        $this->assertEquals(2000, (float) $p->fresh()->purchase_price);
        $this->assertLedgerConsistent($p);
    }

    public function test_stock_in_out_damaged_and_expired_adjustments(): void
    {
        $p = $this->product(['track_expiry' => true], [[20, now()->addDays(5)->toDateString(), 7000]]);
        $loc = $this->salesLocation()->id;
        $g = $this->user('gudang');
        $this->actingAs($g)->post('/inventory/adjustments', ['type' => 'stock_in', 'location_id' => $loc, 'reason' => 'bonus supplier',
            'items' => [['product_id' => $p->id, 'qty' => 5]]])->assertSessionHas('error'); // expiry wajib
        $this->actingAs($g)->post('/inventory/adjustments', ['type' => 'stock_in', 'location_id' => $loc, 'reason' => 'bonus supplier',
            'items' => [['product_id' => $p->id, 'qty' => 5, 'expiry_date' => now()->addDays(90)->toDateString(), 'batch_no' => 'BNS']]])->assertRedirect();
        $this->actingAs($g)->post('/inventory/adjustments', ['type' => 'damaged', 'location_id' => $loc, 'reason' => 'kemasan sobek',
            'items' => [['product_id' => $p->id, 'qty' => 2]]])->assertRedirect();
        $expBatch = $p->batches()->whereDate('expiry_date', now()->addDays(5)->toDateString())->first();
        $this->actingAs($g)->post('/inventory/adjustments', ['type' => 'expired', 'location_id' => $loc, 'reason' => 'kedaluwarsa',
            'items' => [['product_id' => $p->id, 'qty' => 3, 'batch_id' => $expBatch->id]]])->assertRedirect();
        $this->assertEquals(20, (float) $p->fresh()->stock); // 20 + 5 − 2 − 3
        $this->assertEquals(15, (float) $expBatch->fresh()->qty_remaining);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'type' => 'expired', 'stock_batch_id' => $expBatch->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock_damaged']);
        $this->assertLedgerConsistent($p);
    }

    public function test_cannot_issue_more_than_available(): void
    {
        $p = $this->product([], [[2, null, 7000]]);
        $this->actingAs($this->user('gudang'))->from('/inventory/adjustments/create')->post('/inventory/adjustments', ['type' => 'stock_out', 'location_id' => $this->salesLocation()->id,
            'reason' => 'x', 'items' => [['product_id' => $p->id, 'qty' => 5]]])->assertSessionHas('error');
        $this->assertEquals(2, (float) $p->fresh()->stock);
    }

    public function test_transfer_preserves_batch_and_expiry(): void
    {
        $gudang = Location::where('code', 'GDG')->first();
        $p = $this->product(['track_expiry' => true], []);
        app(InventoryService::class)->receive($p->id, $gudang->id, 10, 'purchase_receipt', ['unit_cost' => 5000, 'batch_no' => 'B-01', 'expiry_date' => now()->addDays(40)->toDateString()]);
        $this->actingAs($this->user('gudang'))->post('/inventory/transfers', ['from_location_id' => $gudang->id, 'to_location_id' => $this->salesLocation()->id,
            'items' => [['product_id' => $p->id, 'qty' => 4]]])->assertRedirect();
        $this->assertEquals(6, app(InventoryService::class)->stockAt($p->id, $gudang->id));
        $this->assertEquals(4, app(InventoryService::class)->stockAt($p->id, $this->salesLocation()->id));
        $moved = $p->batches()->where('location_id', $this->salesLocation()->id)->first();
        $this->assertSame('B-01', $moved->batch_no);
        $this->assertSame(now()->addDays(40)->toDateString(), $moved->expiry_date->toDateString());
        $this->assertEquals(10, (float) $p->fresh()->stock); // total tidak berubah
        $this->assertLedgerConsistent($p);
    }

    public function test_stock_opname_adjusts_differences_including_sales_during_count(): void
    {
        $a = $this->product([], [[50, null, 7000]]);
        $b = $this->product([], [[30, null, 7000]]);
        $g = $this->user('gudang');
        $this->actingAs($g)->post('/inventory/opnames', ['location_id' => $this->salesLocation()->id])->assertRedirect();
        $op = StockOpname::first();
        $items = $op->items()->get()->keyBy('product_id');
        // penjualan 2 unit A setelah lembar dibuat, sebelum hitung
        app(InventoryService::class)->issue($a->id, $this->salesLocation()->id, 2, 'sale', ['reference_type' => 'sale', 'reference_id' => 999]);
        $this->actingAs($g)->put("/inventory/opnames/{$op->id}", ['counts' => [
            $items[$a->id]->id => ['physical_qty' => 45], // fisik dihitung segera saat lembar dibuat: 45 (hilang 5)
            $items[$b->id]->id => ['physical_qty' => 31],
        ]])->assertRedirect();
        $this->actingAs($g)->post("/inventory/opnames/{$op->id}/complete")->assertRedirect();
        $this->assertEquals(43, (float) $a->fresh()->stock); // 45 − 2 terjual setelahnya
        $this->assertEquals(31, (float) $b->fresh()->stock);
        $this->assertSame('completed', $op->fresh()->status);
        $this->assertLedgerConsistent($a);
        $this->assertLedgerConsistent($b);
    }

    public function test_stock_card_page_and_export(): void
    {
        $p = $this->product();
        $this->actingAs($this->user('gudang'))->get("/inventory/card/{$p->id}")->assertOk()->assertSee('Stok Awal');
        $this->actingAs($this->user('gudang'))->get("/inventory/card/{$p->id}?export=xlsx")->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
