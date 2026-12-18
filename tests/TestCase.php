<?php

namespace Tests;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SettingService;
use Database\Seeders\BaseDataSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Data dasar: hak akses, peran, akun, lokasi, kategori, satuan. */
    protected function seedBase(): void
    {
        $this->seed([RolePermissionSeeder::class, BaseDataSeeder::class]);
        app(SettingService::class)->flush();
    }

    protected function user(string $username = 'kasir1'): User
    {
        return User::where('username', $username)->firstOrFail();
    }

    protected function makeUser(string $roleSlug, array $attrs = []): User
    {
        return User::create(array_merge([
            'name' => 'User '.$roleSlug, 'username' => $roleSlug.uniqid(), 'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'password' => 'password123', 'is_active' => true,
        ], $attrs));
    }

    protected function salesLocation(): Location
    {
        return Location::where('is_sales_location', true)->first();
    }

    protected function supplier(): Supplier
    {
        return Supplier::firstOrCreate(['code' => 'SUPT'], ['name' => 'Supplier Uji', 'lead_time_days' => 3, 'payment_term_days' => 30]);
    }

    /** Produk + stok awal (opsional beberapa batch: [[qty, expiry, cost], ...]). */
    protected function product(array $attrs = [], array $batches = [[100, null, 7000]]): Product
    {
        static $n = 0;
        $n++;
        $p = Product::create(array_merge([
            'code' => 'TST'.str_pad((string) $n, 5, '0', STR_PAD_LEFT).uniqid(), 'barcode' => '200'.str_pad((string) random_int(0, 999999999), 9, '0').$n % 10,
            'name' => 'Produk Uji '.$n, 'category_id' => Category::whereNull('parent_id')->value('id'), 'unit_id' => Unit::where('name', 'Pcs')->value('id'),
            'supplier_id' => $this->supplier()->id, 'purchase_price' => 7000, 'average_cost' => 7000, 'selling_price' => 10000,
            'min_stock' => 5, 'max_stock' => 200, 'min_order_qty' => 1, 'is_active' => true,
        ], $attrs));
        foreach ($batches as [$qty, $expiry, $cost]) {
            app(InventoryService::class)->receive($p->id, $this->salesLocation()->id, $qty, 'opening', [
                'unit_cost' => $cost, 'expiry_date' => $expiry, 'update_cost' => true, 'reference_no' => 'UJI', 'user_id' => $this->user('admin')->id,
            ]);
        }

        return $p->fresh();
    }

    protected function member(int $points = 0): Customer
    {
        return Customer::create(['code' => 'C'.uniqid(), 'name' => 'Member Uji', 'is_member' => true, 'member_no' => 'M'.uniqid(), 'points' => $points]);
    }

    protected function setting(array $values): void
    {
        app(SettingService::class)->set($values);
    }

    /** Payload checkout kasir. */
    protected function cart(array $items, array $payments, array $extra = []): array
    {
        return array_merge([
            'client_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'items' => array_map(fn ($i) => ['product_id' => $i[0]->id, 'qty' => $i[1], 'discount_amount' => $i[2] ?? 0], $items),
            'payments' => array_map(fn ($p) => ['method' => $p[0], 'amount' => $p[1]], $payments),
        ], $extra);
    }

    protected function openShift(User $user, float $opening = 100000): \App\Models\CashShift
    {
        return app(\App\Services\ShiftService::class)->open($user, $opening, 'Kasir Uji');
    }
}
