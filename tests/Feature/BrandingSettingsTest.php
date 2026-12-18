<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_super_admin_changes_name_and_logo_and_it_appears_everywhere(): void
    {
        $logo = UploadedFile::fake()->image('logo.png', 120, 120);
        $this->actingAs($this->user('superadmin'))->put('/system/settings', ['tab' => 'identity', 'app_name' => 'POS MAKMUR', 'store_name' => 'Swalayan Makmur', 'logo' => $logo])->assertRedirect();
        $path = setting('store_logo');
        $this->assertStringStartsWith('uploads/branding/', $path);
        $this->assertFileExists(public_path($path));

        auth()->logout();
        $this->get('/login')->assertSee('Swalayan Makmur')->assertSee($path);
        $this->actingAs($this->user('admin'))->get('/dashboard')->assertSee('Swalayan Makmur')->assertSee('POS MAKMUR')->assertSee($path);
        $p = $this->product();
        $this->openShift($this->user());
        $id = $this->actingAs($this->user())->postJson('/pos/checkout', $this->cart([[$p, 1]], [['cash', 10000]]))->json('sale.id');
        $this->actingAs($this->user())->get("/pos/receipt/{$id}")->assertSee('Swalayan Makmur')->assertSee($path);
        @unlink(public_path($path));
    }

    public function test_only_super_admin_can_change_identity_and_svg_upload_rejected(): void
    {
        $this->actingAs($this->user('admin'))->put('/system/settings', ['tab' => 'identity', 'app_name' => 'X', 'store_name' => 'Y'])->assertForbidden();
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($this->user('superadmin'))->put('/system/settings', ['tab' => 'identity', 'app_name' => 'X', 'store_name' => 'Y', 'logo' => $svg])->assertSessionHasErrors('logo');
    }

    public function test_receipt_width_and_tax_settings(): void
    {
        $this->actingAs($this->user('superadmin'))->put('/system/settings', ['tab' => 'receipt', 'receipt_width' => '58', 'receipt_footer' => 'Sampai jumpa!'])->assertRedirect();
        $this->assertSame('58', setting('receipt_width'));
        $this->actingAs($this->user('superadmin'))->put('/system/settings', ['tab' => 'tax', 'tax_enabled' => '0', 'tax_name' => 'PPN', 'tax_rate' => 11, 'date_format' => 'd/m/Y', 'time_format' => 'H:i'])->assertRedirect();
        $this->assertSame('0', setting('tax_enabled'));
        $this->assertDatabaseHas('audit_logs', ['module' => 'settings']);
    }

    public function test_xss_is_escaped_in_product_names(): void
    {
        $p = $this->product(['name' => '<script>alert("x")</script>']);
        $this->actingAs($this->user('admin'))->get('/products')->assertDontSee('<script>alert("x")</script>', false)->assertSee('&lt;script&gt;', false);
    }
}
