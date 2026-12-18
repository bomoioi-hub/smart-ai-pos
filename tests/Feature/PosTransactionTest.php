<?php

namespace Tests\Feature;

use App\Models\Promotion;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosTransactionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->setting(['tax_enabled' => '1', 'tax_rate' => '11', 'tax_inclusive' => '1']);
    }

    protected function checkout(array $payload, string $user = 'kasir1')
    {
        return $this->actingAs($this->user($user))->postJson('/pos/checkout', $payload);
    }

    public function test_checkout_requires_open_shift(): void
    {
        $p = $this->product();
        $this->checkout($this->cart([[$p, 1]], [['cash', 10000]]))->assertStatus(422)->assertJsonFragment(['message' => 'Kas belum dibuka. Lakukan pembukaan kasir terlebih dahulu.']);
    }

    public function test_cash_checkout_calculates_totals_change_tax_and_deducts_stock_once(): void
    {
        $p = $this->product(['selling_price' => 10000]);
        $this->openShift($this->user());
        $res = $this->checkout($this->cart([[$p, 3]], [['cash', 50000]]))->assertOk();
        $this->assertEquals(30000, $res->json('sale.total'));
        $this->assertEquals(20000, $res->json('sale.change'));

        $sale = Sale::first();
        $this->assertEquals(2973, (float) $sale->tax_amount); // 30.000 × 11/111 (PPN inklusif)
        $this->assertEquals(21000, (float) $sale->cost_total);  // HPP 7.000 × 3
        $this->assertEquals(97, (float) $p->fresh()->stock);
        $this->assertSame(1, StockMovement::where('reference_type', 'sale')->where('reference_id', $sale->id)->count());
        $this->assertDatabaseHas('stock_movements', ['reference_id' => $sale->id, 'type' => 'sale', 'qty' => -3, 'stock_before' => 100, 'stock_after' => 97]);
    }

    public function test_exclusive_tax_is_added_on_top(): void
    {
        $this->setting(['tax_inclusive' => '0']);
        $p = $this->product(['selling_price' => 10000]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 1]], [['cash', 11100]]))->assertOk()->assertJsonPath('sale.total', 11100);
    }

    public function test_same_client_uuid_never_creates_double_transaction_or_double_deduction(): void
    {
        $p = $this->product();
        $this->openShift($this->user());
        $cart = $this->cart([[$p, 2]], [['cash', 20000]]);
        $first = $this->checkout($cart)->assertOk()->json('sale.id');
        $second = $this->checkout($cart)->assertOk()->json('sale.id');
        $this->assertSame($first, $second);
        $this->assertSame(1, Sale::count());
        $this->assertEquals(98, (float) $p->fresh()->stock);
    }

    public function test_insufficient_stock_blocks_sale_and_keeps_stock(): void
    {
        $p = $this->product([], [[2, null, 7000]]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 3]], [['cash', 30000]]))->assertStatus(422)->assertJsonFragment(['message' => 'Stok "'.$p->name.'" tidak mencukupi. Tersedia 2, dibutuhkan 3.']);
        $this->assertSame(0, Sale::count());
        $this->assertEquals(2, (float) $p->fresh()->stock);
    }

    public function test_negative_stock_only_with_special_permission_flag(): void
    {
        $p = $this->product(['allow_negative_stock' => true], [[1, null, 7000]]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 3]], [['cash', 30000]]))->assertOk();
        $this->assertEquals(-2, (float) $p->fresh()->stock);
    }

    public function test_fefo_deducts_earliest_expiry_batch_first(): void
    {
        $p = $this->product(['track_expiry' => true], [[5, now()->addDays(60)->toDateString(), 7000], [5, now()->addDays(10)->toDateString(), 7000], [5, null, 7000]]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 7]], [['cash', 70000]]))->assertOk();
        $batches = $p->batches()->orderBy('id')->get();
        $this->assertEquals(3, (float) $batches[0]->qty_remaining); // exp +60 → sisa 3
        $this->assertEquals(0, (float) $batches[1]->qty_remaining); // exp +10 → habis lebih dulu
        $this->assertEquals(5, (float) $batches[2]->qty_remaining); // tanpa expiry → terakhir
    }

    public function test_payment_validation(): void
    {
        $p = $this->product();
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 1]], [['cash', 5000]]))->assertStatus(422)->assertJsonFragment(['message' => 'Pembayaran kurang Rp 5.000.']);
        $this->checkout($this->cart([[$p, 1]], [['qris', 15000]]))->assertStatus(422)->assertJsonFragment(['message' => 'Pembayaran non-tunai tidak boleh melebihi total belanja.']);
        $this->checkout($this->cart([[$p, 1]], [['qris', 8000], ['cash', 2000]]))->assertOk(); // pembayaran campuran
        $this->assertSame(['cash', 'qris'], Sale::first()->payments()->orderBy('method')->pluck('method')->all());
    }

    public function test_price_from_browser_is_ignored_and_wholesale_price_applies(): void
    {
        $p = $this->product(['selling_price' => 10000, 'wholesale_price' => 9000, 'wholesale_min_qty' => 12]);
        $this->openShift($this->user());
        $payload = $this->cart([[$p, 12]], [['cash', 108000]]);
        $payload['items'][0]['price'] = 1; // dicoba dimanipulasi
        $this->checkout($payload)->assertOk()->assertJsonPath('sale.total', 108000);
        $this->assertSame('wholesale', Sale::first()->items()->first()->price_type);
    }

    public function test_promotions_percent_and_buy_x_get_y(): void
    {
        $a = $this->product(['selling_price' => 10000]);
        $b = $this->product(['selling_price' => 5000]);
        $pr = Promotion::create(['code' => 'P1', 'name' => 'Diskon 20%', 'type' => 'percent', 'scope' => 'product', 'value' => 20, 'min_qty' => 1, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        $pr->items()->create(['product_id' => $a->id]);
        $bogo = Promotion::create(['code' => 'P2', 'name' => 'B2G1', 'type' => 'bogo', 'scope' => 'product', 'value' => 0, 'buy_qty' => 2, 'get_qty' => 1, 'min_qty' => 1, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        $bogo->items()->create(['product_id' => $b->id]);
        $this->openShift($this->user());
        // A: 2×10.000 −20% = 16.000; B: 6×5.000 − 2 gratis = 20.000 → total 36.000
        $this->checkout($this->cart([[$a, 2], [$b, 6]], [['cash', 36000]]))->assertOk()->assertJsonPath('sale.total', 36000);
        $this->assertEquals(14000, (float) Sale::first()->promo_discount);
    }

    public function test_voucher_and_points_redemption(): void
    {
        $p = $this->product(['selling_price' => 50000]);
        $m = $this->member(100);
        Voucher::create(['code' => 'HEMAT', 'name' => 'Hemat', 'type' => 'fixed', 'value' => 10000, 'min_purchase' => 50000, 'quota' => 1, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => true]);
        $this->setting(['point_value' => '100', 'points_per_amount' => '10000']);
        $this->openShift($this->user());
        // 100.000 − voucher 10.000 − 50 poin (5.000) = 85.000; poin baru = 8
        $this->checkout($this->cart([[$p, 2]], [['cash', 85000]], ['customer_id' => $m->id, 'voucher_code' => 'hemat', 'redeem_points' => 50]))->assertOk()->assertJsonPath('sale.total', 85000);
        $this->assertSame(58, $m->fresh()->points);
        $this->assertSame(1, Voucher::first()->used);
        // kuota voucher habis
        $this->checkout($this->cart([[$p, 2]], [['cash', 100000]], ['voucher_code' => 'HEMAT']))->assertStatus(422)->assertJsonFragment(['message' => 'Kuota voucher sudah habis.']);
    }

    public function test_manual_discount_above_cashier_limit_requires_supervisor_pin(): void
    {
        $this->setting(['discount_limit_cashier' => '10']);
        $p = $this->product(['selling_price' => 10000]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 1, 1000]], [['cash', 9000]]))->assertOk(); // 10% → boleh
        $this->checkout($this->cart([[$p, 1, 3000]], [['cash', 7000]]))->assertStatus(422)->assertJsonFragment(['message' => 'Otorisasi ditolak: username/PIN salah atau tidak berwenang.']);
        $this->checkout($this->cart([[$p, 1, 3000]], [['cash', 7000]], ['authorization' => ['username' => 'manajer', 'pin' => '000000']]))->assertStatus(422);
        $this->checkout($this->cart([[$p, 1, 3000]], [['cash', 7000]], ['authorization' => ['username' => 'manajer', 'pin' => '123456']]))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'authorization_failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'discount']);
    }

    public function test_void_restores_stock_to_original_batch_points_and_requires_authorization(): void
    {
        $p = $this->product(['track_expiry' => true], [[10, now()->addDays(30)->toDateString(), 7000]]);
        $m = $this->member(0);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 4]], [['cash', 40000]], ['customer_id' => $m->id]))->assertOk();
        $sale = Sale::first();
        $this->assertSame(4, $m->fresh()->points);

        $this->actingAs($this->user())->from('/sales/'.$sale->id)->post("/sales/{$sale->id}/void", ['reason' => 'salah input'])->assertSessionHas('error');
        $this->assertSame('completed', $sale->fresh()->status);
        $this->actingAs($this->user())->from('/sales/'.$sale->id)->post("/sales/{$sale->id}/void", ['reason' => 'salah input', 'auth_username' => 'manajer', 'auth_pin' => '123456'])->assertSessionHas('success');

        $this->assertSame('voided', $sale->fresh()->status);
        $this->assertEquals(10, (float) $p->fresh()->stock);
        $this->assertEquals(10, (float) $p->batches()->first()->qty_remaining);
        $this->assertSame(0, $m->fresh()->points);
        $this->assertDatabaseHas('audit_logs', ['action' => 'void']);
        // void kedua ditolak (tidak mengembalikan stok dua kali)
        $this->actingAs($this->user('superadmin'))->from('/sales/'.$sale->id)->post("/sales/{$sale->id}/void", ['reason' => 'ulang'])->assertSessionHas('error');
        $this->assertEquals(10, (float) $p->fresh()->stock);
    }

    public function test_partial_return_refunds_proportionally_and_restocks(): void
    {
        $p = $this->product(['selling_price' => 10000]);
        $this->openShift($this->user());
        $this->checkout($this->cart([[$p, 4]], [['cash', 36000]], ['transaction_discount' => 4000]))->assertOk(); // 40.000 − 4.000
        $sale = Sale::with('items')->first();
        $auth = ['auth_username' => 'manajer', 'auth_pin' => '123456'];
        $this->actingAs($this->user())->post("/sales/{$sale->id}/return", [
            'items' => [['sale_item_id' => $sale->items[0]->id, 'qty' => 1, 'condition' => 'good']], 'reason' => 'kemasan', 'refund_method' => 'qris',
        ] + $auth)->assertRedirect(route('sales.show', $sale));
        $this->assertSame('partially_returned', $sale->fresh()->status);
        $this->assertEquals(9000, (float) $sale->returns()->first()->refund_amount); // 36.000/4
        $this->assertEquals(97, (float) $p->fresh()->stock);

        // retur barang rusak: masuk lalu dikeluarkan sebagai rusak → stok tidak bertambah
        $this->actingAs($this->user())->post("/sales/{$sale->id}/return", [
            'items' => [['sale_item_id' => $sale->items[0]->id, 'qty' => 1, 'condition' => 'damaged']], 'reason' => 'rusak', 'refund_method' => 'qris',
        ] + $auth);
        $this->assertEquals(97, (float) $p->fresh()->stock);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $p->id, 'type' => 'damaged']);
        // melebihi sisa yang bisa diretur
        $this->actingAs($this->user())->from('/sales/'.$sale->id)->post("/sales/{$sale->id}/return", [
            'items' => [['sale_item_id' => $sale->items[0]->id, 'qty' => 5]], 'reason' => 'x', 'refund_method' => 'qris',
        ] + $auth)->assertSessionHas('error');
    }

    public function test_hold_and_resume_transaction(): void
    {
        $p = $this->product();
        $this->actingAs($this->user())->postJson('/pos/hold', ['label' => 'Bu Ani', 'items' => [['product_id' => $p->id, 'qty' => 2]]])->assertOk()->assertJsonPath('count', 1);
        $held = $this->actingAs($this->user())->getJson('/pos/held')->assertOk()->json('0.id');
        $this->actingAs($this->user())->postJson("/pos/held/{$held}/resume")->assertOk()->assertJsonPath('items.0.qty', 2);
        $this->actingAs($this->user('kasir2'))->postJson("/pos/held/{$held}/resume")->assertForbidden();
    }

    public function test_shift_reconciliation(): void
    {
        $k = $this->user();
        $shift = $this->openShift($k, 200000);
        $p = $this->product(['selling_price' => 10000]);
        $this->checkout($this->cart([[$p, 5]], [['cash', 100000]]))->assertOk();                    // tunai bersih 50.000
        $this->checkout($this->cart([[$p, 2]], [['qris', 20000]]))->assertOk();                      // non-tunai
        $this->actingAs($k)->post("/shifts/{$shift->id}/movement", ['type' => 'out', 'amount' => 15000, 'reason' => 'beli galon', 'expense_category' => 'Operasional']);
        $this->actingAs($k)->post("/shifts/{$shift->id}/close", ['actual_cash' => 234000])->assertRedirect();
        $shift->refresh();
        $this->assertEquals(235000, (float) $shift->expected_cash); // 200.000 + 50.000 − 15.000
        $this->assertEquals(-1000, (float) $shift->difference);
        $this->assertSame('closed', $shift->status);
        $this->assertDatabaseHas('expenses', ['amount' => 15000, 'category' => 'Operasional']);
    }

    public function test_cashier_sees_only_own_history(): void
    {
        $p = $this->product();
        $this->openShift($this->user('kasir2'));
        $this->checkout($this->cart([[$p, 1]], [['cash', 10000]]), 'kasir2')->assertOk();
        $sale = Sale::first();
        $this->actingAs($this->user('kasir1'))->get("/sales/{$sale->id}")->assertForbidden();
        $this->actingAs($this->user('kasir2'))->get("/sales/{$sale->id}")->assertOk();
        $this->actingAs($this->user('manajer'))->get("/sales/{$sale->id}")->assertOk();
        $this->actingAs($this->user('kasir2'))->get("/pos/receipt/{$sale->id}?width=58")->assertOk()->assertSee($sale->invoice_no);
    }
}
