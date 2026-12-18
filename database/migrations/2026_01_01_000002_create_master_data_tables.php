<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master data: kategori (dengan subkategori), merek, satuan, supplier, produk,
 * stok per lokasi, batch (untuk FEFO), pelanggan, dan hari libur (fitur AI).
 *
 * Kuantitas memakai DECIMAL(14,3) agar barang timbang (kg) tetap didukung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->string('code', 20)->unique();
            $t->string('name', 100);
            $t->string('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->timestamps();
        });

        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name', 50)->unique();     // Pcs, Kg, Liter, Dus ...
            $t->string('symbol', 15);
            $t->boolean('allow_decimal')->default(false);
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);              // nama perusahaan
            $t->string('contact_person', 120)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('email', 150)->nullable();
            $t->text('address')->nullable();
            $t->unsignedSmallInteger('lead_time_days')->default(3);
            $t->unsignedSmallInteger('payment_term_days')->default(30);
            $t->decimal('balance', 16, 2)->default(0); // saldo utang ke supplier
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('barcode', 64)->nullable()->unique();
            $t->string('name', 200)->index();
            $t->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $t->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('unit_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete(); // supplier utama
            $t->decimal('purchase_price', 16, 2)->default(0);   // harga beli terakhir
            $t->decimal('average_cost', 16, 4)->default(0);     // HPP rata-rata tertimbang
            $t->decimal('selling_price', 16, 2)->default(0);
            $t->decimal('wholesale_price', 16, 2)->nullable();
            $t->decimal('wholesale_min_qty', 14, 3)->nullable();
            $t->decimal('stock', 14, 3)->default(0);            // total semua lokasi (dipelihara InventoryService)
            $t->decimal('min_stock', 14, 3)->default(0);
            $t->decimal('max_stock', 14, 3)->default(0);
            $t->decimal('safety_stock', 14, 3)->nullable();     // override manual; kosong = dihitung AI
            $t->decimal('min_order_qty', 14, 3)->default(1);    // MOQ
            $t->unsignedSmallInteger('lead_time_days')->nullable(); // override lead time supplier
            $t->string('storage_location', 100)->nullable();    // rak/lorong
            $t->string('image')->nullable();
            $t->boolean('track_expiry')->default(false);
            $t->boolean('allow_negative_stock')->default(false); // izin khusus stok negatif
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('product_supplier', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $t->string('supplier_sku', 60)->nullable();
            $t->decimal('last_price', 16, 2)->nullable();
            $t->unique(['product_id', 'supplier_id']);
            $t->timestamps();
        });

        Schema::create('product_stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 14, 3)->default(0);
            $t->unique(['product_id', 'location_id']);
            $t->timestamps();
        });

        Schema::create('stock_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->string('batch_no', 60);
            $t->date('expiry_date')->nullable()->index();
            $t->decimal('qty_initial', 14, 3);
            $t->decimal('qty_remaining', 14, 3);
            $t->decimal('unit_cost', 16, 4)->default(0);
            $t->string('source_type', 60)->nullable();   // goods_receipt, opening, transfer, return ...
            $t->unsignedBigInteger('source_id')->nullable();
            $t->timestamp('received_at')->useCurrent();
            $t->timestamps();
            $t->index(['product_id', 'location_id', 'qty_remaining']);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('phone', 30)->nullable()->index();
            $t->string('email', 150)->nullable();
            $t->text('address')->nullable();
            $t->boolean('is_member')->default(false);
            $t->string('member_no', 30)->nullable()->unique();
            $t->enum('member_level', ['regular', 'silver', 'gold', 'platinum'])->default('regular');
            $t->date('member_since')->nullable();
            $t->integer('points')->default(0);
            $t->decimal('total_spent', 18, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->string('name', 150);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['holidays', 'customers', 'stock_batches', 'product_stocks', 'product_supplier', 'products',
            'suppliers', 'units', 'brands', 'categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
