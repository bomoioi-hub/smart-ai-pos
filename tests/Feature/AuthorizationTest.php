<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_cashier_access_is_limited(): void
    {
        $k = $this->user('kasir1');
        $this->actingAs($k)->get('/pos')->assertOk();
        $this->actingAs($k)->get('/sales')->assertOk();
        foreach (['/system/settings', '/system/users', '/system/roles', '/system/audit', '/system/backups', '/reports/finance', '/purchasing/orders/create', '/ai', '/products/create', '/inventory/adjustments'] as $url) {
            $this->actingAs($k)->get($url)->assertForbidden();
        }
    }

    public function test_warehouse_role(): void
    {
        $g = $this->user('gudang');
        $this->actingAs($g)->get('/inventory/stock')->assertOk();
        $this->actingAs($g)->get('/inventory/opnames')->assertOk();
        $this->actingAs($g)->get('/purchasing/receipts')->assertOk();
        $this->actingAs($g)->get('/pos')->assertForbidden();
        $this->actingAs($g)->get('/reports/sales')->assertForbidden();
    }

    public function test_purchasing_and_manager_roles(): void
    {
        $this->actingAs($this->user('pembelian'))->get('/purchasing/orders/create')->assertOk();
        $this->actingAs($this->user('pembelian'))->get('/ai/recommendations')->assertOk();
        $this->actingAs($this->user('pembelian'))->get('/system/users')->assertForbidden();
        $this->actingAs($this->user('manajer'))->get('/reports/finance')->assertOk();
        $this->actingAs($this->user('manajer'))->get('/ai')->assertOk();
        $this->actingAs($this->user('manajer'))->get('/products/create')->assertForbidden();
    }

    public function test_super_admin_can_access_everything(): void
    {
        $s = $this->user('superadmin');
        foreach (['/system/settings', '/system/users', '/system/roles', '/system/audit', '/system/backups', '/reports/finance', '/ai', '/pos'] as $url) {
            $this->actingAs($s)->get($url)->assertOk();
        }
    }

    public function test_permissions_can_be_changed_dynamically(): void
    {
        $role = Role::where('slug', 'cashier')->first();
        $k = $this->user('kasir1');
        $this->actingAs($k)->get('/reports/sales')->assertForbidden();

        $ids = $role->permissions()->pluck('permissions.id')->push(Permission::where('key', 'reports.sales')->value('id'))->all();
        $this->actingAs($this->user('superadmin'))->put("/system/roles/{$role->id}", ['name' => $role->name, 'permissions' => $ids])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'permission_change']);
        $this->actingAs($k->fresh())->get('/reports/sales')->assertOk();
    }

    public function test_admin_cannot_manage_super_admin_or_assign_super_admin_role(): void
    {
        $admin = $this->user('admin');
        $super = $this->user('superadmin');
        $this->actingAs($admin)->put("/system/users/{$super->id}", ['name' => 'X', 'username' => 'superadmin', 'role_id' => $super->role_id])->assertForbidden();
        $this->actingAs($admin)->post('/system/users', ['name' => 'Hacker', 'username' => 'hacker', 'role_id' => Role::where('slug', 'super-admin')->value('id'), 'password' => 'abcdefg123'])
            ->assertSessionHasErrors('role_id');
        $this->assertDatabaseMissing('users', ['username' => 'hacker']);
    }

    public function test_super_admin_role_permissions_cannot_be_edited(): void
    {
        $role = Role::where('slug', 'super-admin')->first();
        $this->actingAs($this->user('superadmin'))->put("/system/roles/{$role->id}", ['name' => 'X', 'permissions' => []])->assertForbidden();
    }

    public function test_json_requests_get_403_json(): void
    {
        $this->actingAs($this->user('gudang'))->postJson('/pos/checkout', [])->assertForbidden()->assertJson(['message' => 'Anda tidak memiliki hak akses untuk tindakan ini.']);
    }

    public function test_ai_config_permission_only_opens_ai_parameters(): void
    {
        $role = Role::where('slug', 'manager')->first();
        $role->permissions()->attach(Permission::where('key', 'ai.config')->value('id'));
        $m = $this->user('manajer')->fresh();
        $this->actingAs($m)->get('/system/settings')->assertRedirect(route('settings.edit', ['tab' => 'ai']));
        $this->actingAs($m)->get('/system/settings?tab=ai')->assertOk()->assertSee('Parameter AI')->assertDontSee('Identitas Swalayan');
        $this->actingAs($m)->put('/system/settings', ['tab' => 'identity', 'app_name' => 'X', 'store_name' => 'Y'])->assertForbidden();
        $this->actingAs($m)->put('/system/settings', ['tab' => 'ai', 'ai_lead_time_default' => 4, 'ai_review_period' => 7, 'ai_service_level' => '0.95',
            'ai_min_history_days' => 28, 'ai_lstm_min_days' => 120, 'ai_test_days' => 14])->assertRedirect();
        $this->assertSame('4', setting('ai_lead_time_default'));
    }
}
