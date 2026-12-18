<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['smartmart.demo.enabled' => true, 'smartmart.demo.password' => 'demo123', 'smartmart.demo.pin' => '123456']);
    }

    public function test_login_page_lists_demo_accounts_only_in_demo_mode(): void
    {
        $this->get('/login')->assertOk()->assertSee('Akun demo')->assertSee('demo123')->assertSee('data-u="kasir1"', false)->assertSee('data-u="superadmin"', false);
        config(['smartmart.demo.enabled' => false]);
        $this->get('/login')->assertOk()->assertDontSee('Akun demo')->assertDontSee('demo123');
    }

    public function test_missing_logo_file_falls_back_to_default(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'store_logo'], ['value' => 'uploads/branding/tidak-ada.png', 'group' => 'identity']);
        app(\App\Services\SettingService::class)->flush();
        $this->assertStringEndsWith('images/default-logo.svg', brand_logo_url());
        $this->get('/login')->assertSee('images/default-logo.svg')->assertDontSee('tidak-ada.png');
    }

    public function test_system_actions_are_blocked(): void
    {
        $admin = $this->user('superadmin');
        $this->actingAs($admin)->from('/system/backups')->post('/system/backups')->assertSessionHas('error');
        $this->assertSame(0, Backup::count());
        $this->actingAs($admin)->get('/system/backups/download-now')->assertRedirect();
        $this->actingAs($admin)->from('/system/users')->post('/system/users', ['name' => 'X', 'username' => 'penyusup', 'password' => 'Rahasia123', 'role_id' => 1])->assertSessionHas('error');
        $this->assertDatabaseMissing('users', ['username' => 'penyusup']);
        $this->actingAs($admin)->from('/system/settings')->put('/system/settings', ['tab' => 'identity', 'store_name' => 'Diretas'])->assertSessionHas('error');
        $this->assertNotSame('Diretas', setting('store_name'));
        // halaman sistem tetap dapat dilihat
        foreach (['/system/settings', '/system/users', '/system/roles', '/system/audit', '/system/backups'] as $p) {
            $this->actingAs($admin)->get($p)->assertOk();
        }
    }

    public function test_password_pin_delete_and_upload_are_blocked(): void
    {
        $kasir = $this->user('kasir1');
        $this->actingAs($kasir)->from('/profile')->put('/profile', ['name' => 'X', 'current_password' => 'password123', 'password' => 'GantiSaja123', 'password_confirmation' => 'GantiSaja123'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('password123', $kasir->fresh()->password));

        $admin = $this->user('admin');
        $p = $this->product();
        $this->actingAs($admin)->from('/products')->delete('/products/'.$p->id)->assertSessionHas('error');
        $this->assertNotNull(Product::find($p->id));
        $this->actingAs($admin)->from('/products')->post('/products/import', ['file' => UploadedFile::fake()->create('x.xlsx', 5)])->assertSessionHas('error');
        $this->actingAs($admin)->deleteJson('/products/'.$p->id)->assertForbidden()->assertJson(['message' => \App\Http\Middleware\DemoGuard::MESSAGE]);
    }

    public function test_cashier_can_still_sell_and_visitor_ip_is_not_stored(): void
    {
        $kasir = $this->user('kasir1');
        $this->openShift($kasir);
        $p = $this->product(['sell_price' => 5000]);
        $this->actingAs($kasir)->postJson('/pos/checkout', $this->cart([[$p, 2]], [['cash', 20000]]))->assertOk();
        $this->assertSame(1, Sale::count());
        $this->assertEquals(98, $p->fresh()->stock);

        $this->post('/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/login', ['username' => 'manajer', 'password' => 'password123']);
        $this->assertAuthenticatedAs($this->user('manajer'));
        $this->assertNotNull($this->user('manajer')->fresh()->last_login_at);
        $this->assertGreaterThan(0, AuditLog::where('action', 'login')->count());
        $this->assertNull($this->user('manajer')->fresh()->last_login_ip);
        $this->assertSame(0, AuditLog::whereNotNull('ip_address')->count());
        $this->assertSame(0, AuditLog::whereNotNull('user_agent')->count());
    }
}
