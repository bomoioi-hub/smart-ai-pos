<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_full_procurement_flow_with_manager_approval(): void
    {
        $p = $this->product(['track_expiry' => true, 'purchase_price' => 7000], [[10, now()->addDays(100)->toDateString(), 7000]]);
        $buyer = $this->user('pembelian');
        $loc = Location::where('code', 'GDG')->value('id');

        // PR → ajukan → disetujui manajer → jadi PO
        $this->actingAs($buyer)->post('/purchasing/requests', ['items' => [['product_id' => $p->id, 'qty' => 20]], 'submit' => 1])->assertRedirect();
        $pr = PurchaseRequest::first();
        $this->assertSame('submitted', $pr->status);
        $this->actingAs($buyer)->post("/purchasing/requests/{$pr->id}/decide", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->user('manajer'))->post("/purchasing/requests/{$pr->id}/decide", ['decision' => 'approve'])->assertRedirect();
        $this->actingAs($buyer)->post("/purchasing/requests/{$pr->id}/convert", ['location_id' => $loc])->assertRedirect();
        $po = PurchaseOrder::first();
        $this->assertSame('draft', $po->status);
        $this->assertSame('converted', $pr->fresh()->status);

        // PO belum disetujui → tidak dapat diterima
        $this->actingAs($this->user('gudang'))->get("/purchasing/receipts/create/{$po->id}")->assertStatus(422);
        $this->actingAs($buyer)->post("/purchasing/orders/{$po->id}/submit")->assertRedirect();
        $this->actingAs($this->user('manajer'))->post("/purchasing/orders/{$po->id}/decide", ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $po->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approve', 'module' => 'purchase']);

        // Terima sebagian dengan harga baru → HPP rata-rata & batch
        $item = $po->items()->first();
        $this->actingAs($this->user('gudang'))->post("/purchasing/receipts/{$po->id}", ['location_id' => $loc, 'received_date' => now()->toDateString(),
            'items' => [['purchase_order_item_id' => $item->id, 'qty_received' => 12, 'unit_cost' => 8000, 'expiry_date' => now()->addDays(200)->toDateString(), 'batch_no' => 'LOT1']]])->assertRedirect();
        $this->assertSame('partially_received', $po->fresh()->status);
        $this->assertEquals(22, (float) $p->fresh()->stock);
        $this->assertEqualsWithDelta((10 * 7000 + 12 * 8000) / 22, (float) $p->fresh()->average_cost, 0.01);
        $invoice = PurchaseInvoice::first();
        $this->assertEquals(96000, (float) $invoice->total);
        $this->assertEquals(96000, (float) $p->supplier->fresh()->balance);

        // Tidak boleh menerima melebihi sisa PO
        $this->actingAs($this->user('gudang'))->from('/x')->post("/purchasing/receipts/{$po->id}", ['location_id' => $loc, 'received_date' => now()->toDateString(),
            'items' => [['purchase_order_item_id' => $item->id, 'qty_received' => 9, 'expiry_date' => now()->addDays(200)->toDateString()]]])->assertSessionHas('error');
        $this->actingAs($this->user('gudang'))->post("/purchasing/receipts/{$po->id}", ['location_id' => $loc, 'received_date' => now()->toDateString(),
            'items' => [['purchase_order_item_id' => $item->id, 'qty_received' => 8, 'expiry_date' => now()->addDays(200)->toDateString()]]])->assertRedirect();
        $this->assertSame('received', $po->fresh()->status);

        // Pembayaran sebagian & lunas
        $this->actingAs($buyer)->post("/purchasing/invoices/{$invoice->id}/pay", ['amount' => 50000, 'method' => 'transfer', 'payment_date' => now()->toDateString()])->assertRedirect();
        $this->assertSame('partial', $invoice->fresh()->status);
        $this->actingAs($buyer)->from('/x')->post("/purchasing/invoices/{$invoice->id}/pay", ['amount' => 999999, 'method' => 'transfer', 'payment_date' => now()->toDateString()])->assertSessionHas('error');
        $this->actingAs($buyer)->post("/purchasing/invoices/{$invoice->id}/pay", ['amount' => 46000, 'method' => 'transfer', 'payment_date' => now()->toDateString()]);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_creator_cannot_approve_own_po(): void
    {
        $p = $this->product();
        $manager = $this->user('manajer');
        $manager->role->permissions()->attach(\App\Models\Permission::where('key', 'purchase.order')->value('id'));
        $this->actingAs($manager->fresh())->post('/purchasing/orders', ['supplier_id' => $p->supplier_id, 'location_id' => $this->salesLocation()->id, 'order_date' => now()->toDateString(),
            'items' => [['product_id' => $p->id, 'qty' => 5, 'unit_cost' => 7000]], 'submit' => 1])->assertRedirect();
        $po = PurchaseOrder::first();
        $this->actingAs($manager->fresh())->from('/x')->post("/purchasing/orders/{$po->id}/decide", ['decision' => 'approve'])->assertSessionHas('error');
        $this->assertSame('pending_approval', $po->fresh()->status);
    }

    public function test_supplier_return_reduces_stock_and_invoice(): void
    {
        $p = $this->product();
        $sup = $p->supplier;
        $inv = PurchaseInvoice::create(['invoice_no' => 'PINV-T', 'supplier_id' => $sup->id, 'invoice_date' => now(), 'due_date' => now()->addDays(30), 'total' => 70000, 'status' => 'unpaid', 'user_id' => $this->user('admin')->id]);
        $sup->update(['balance' => 70000]);
        $this->actingAs($this->user('gudang'))->post('/purchasing/returns', ['supplier_id' => $sup->id, 'location_id' => $this->salesLocation()->id, 'purchase_invoice_id' => $inv->id,
            'reason' => 'rusak', 'items' => [['product_id' => $p->id, 'qty' => 3, 'unit_cost' => 7000]]])->assertRedirect();
        $this->assertEquals(97, (float) $p->fresh()->stock);
        $this->assertEquals(21000, (float) $inv->fresh()->return_credit);
        $this->assertEquals(49000, (float) $sup->fresh()->balance);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'type' => 'supplier_return', 'qty' => -3]);
    }

    public function test_supplier_crud_and_archive_guard(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->post('/suppliers', ['name' => 'PT Baru', 'lead_time_days' => 4, 'payment_term_days' => 14])->assertRedirect();
        $s = \App\Models\Supplier::where('name', 'PT Baru')->first();
        $this->assertStringStartsWith('SUP', $s->code);
        $this->actingAs($admin)->put("/suppliers/{$s->id}", ['name' => 'PT Baru Jaya', 'lead_time_days' => 5, 'payment_term_days' => 14])->assertRedirect();
        $s->update(['balance' => 1000]);
        $this->actingAs($admin)->from('/suppliers')->delete("/suppliers/{$s->id}")->assertSessionHas('error');
        $s->update(['balance' => 0]);
        $this->actingAs($admin)->delete("/suppliers/{$s->id}")->assertRedirect();
        $this->assertSoftDeleted('suppliers', ['id' => $s->id]);
    }
}
