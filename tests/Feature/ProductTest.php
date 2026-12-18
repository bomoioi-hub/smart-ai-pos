<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\BarcodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    protected function payload(array $o = []): array
    {
        return array_merge(['name' => 'Kopi Bubuk 200g', 'category_id' => Category::whereNull('parent_id')->value('id'), 'unit_id' => Unit::where('name', 'Pcs')->value('id'),
            'purchase_price' => 12000, 'selling_price' => 15000, 'min_stock' => 5, 'max_stock' => 50, 'min_order_qty' => 1, 'is_active' => 1], $o);
    }

    public function test_create_product_with_auto_code_and_opening_stock(): void
    {
        $this->actingAs($this->user('admin'))->post('/products', $this->payload(['barcode' => '8991234567895', 'opening_qty' => 12]))->assertRedirect();
        $p = Product::where('name', 'Kopi Bubuk 200g')->first();
        $this->assertStringStartsWith('PRD', $p->code);
        $this->assertEquals(12, (float) $p->stock);
        $this->assertEquals(20.0, $p->margin_percent);
        $this->assertDatabaseHas('audit_logs', ['action' => 'create', 'module' => 'product']);
    }

    public function test_barcode_must_be_unique_and_selling_below_cost_needs_confirmation(): void
    {
        $this->product(['barcode' => '8991234567895']);
        $this->actingAs($this->user('admin'))->post('/products', $this->payload(['barcode' => '8991234567895']))->assertSessionHasErrors('barcode');
        $this->actingAs($this->user('admin'))->post('/products', $this->payload(['selling_price' => 10000]))->assertSessionHasErrors('selling_price');
        $this->actingAs($this->user('admin'))->post('/products', $this->payload(['selling_price' => 10000, 'confirm_below_cost' => 1]))->assertRedirect();
    }

    public function test_price_change_is_audited(): void
    {
        $p = $this->product();
        $this->actingAs($this->user('admin'))->put("/products/{$p->id}", $this->payload(['name' => $p->name, 'selling_price' => 12500, 'purchase_price' => 7000]))->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'price_change', 'subject_id' => $p->id]);
    }

    public function test_safe_delete_blocks_products_with_stock_and_soft_deletes_otherwise(): void
    {
        $withStock = $this->product();
        $this->actingAs($this->user('admin'))->from('/products')->delete("/products/{$withStock->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted('products', ['id' => $withStock->id]);
        $empty = $this->product([], []);
        $this->actingAs($this->user('admin'))->delete("/products/{$empty->id}")->assertRedirect();
        $this->assertSoftDeleted('products', ['id' => $empty->id]);
    }

    public function test_ean13_generation_scan_and_svg(): void
    {
        $svc = app(BarcodeService::class);
        $code = $svc->generateEan13();
        $this->assertTrue($svc->isValidEan13($code));
        $this->assertTrue($svc->isValidEan13('8992761111113') === ($svc->checkDigit('899276111111') === 3));
        $p = $this->product(['barcode' => $code]);
        $this->actingAs($this->user('kasir1'))->getJson('/pos/scan?code='.$code)->assertOk()->assertJsonPath('product_id', $p->id);
        $this->actingAs($this->user('kasir1'))->getJson('/pos/scan?code=000')->assertNotFound();
        $this->actingAs($this->user('admin'))->get("/products/{$p->id}/barcode.svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->actingAs($this->user('admin'))->post('/products/barcodes/print', ['items' => [['id' => $p->id, 'copies' => 3]], 'size' => 'medium', 'show_price' => 1])
            ->assertOk()->assertSee($code);
    }

    public function test_excel_export_then_import_updates_and_creates(): void
    {
        $p = $this->product(['name' => 'Gula 1kg', 'selling_price' => 18000]);
        $res = $this->actingAs($this->user('admin'))->get('/products/export');
        $res->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($tmp, $res->streamedContent());
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp);
        $sheet = $book->getActiveSheet();
        $rows = $sheet->toArray();
        $header = collect($rows)->search(fn ($r) => in_array('Nama Produk', $r, true));
        $priceCol = array_search('Harga Jual', $rows[$header], true);
        $sheet->setCellValue([$priceCol + 1, $header + 2], 19500);
        $newRow = $header + 3;
        foreach (['Nama Produk' => 'Produk Import Baru', 'Kategori' => 'Minuman', 'Satuan' => 'Pcs', 'Harga Beli' => 3000, 'Harga Jual' => 4000] as $col => $val) {
            $sheet->setCellValue([array_search($col, $rows[$header], true) + 1, $newRow], $val);
        }
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($tmp);
        $this->actingAs($this->user('admin'))->post('/products/import', ['file' => new UploadedFile($tmp, 'produk.xlsx', null, null, true)])->assertSessionHas('success');
        $this->assertEquals(19500, (float) $p->fresh()->selling_price);
        $new = Product::where('name', 'Produk Import Baru')->first();
        $this->assertNotNull($new);
        $this->assertTrue(app(BarcodeService::class)->isValidEan13($new->barcode));
    }
}
