<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transaksi penjualan: shift kasir & kas, promosi, voucher, penjualan,
 * pembayaran (tunai / non-tunai / campuran), hold, retur & refund, poin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_shifts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('register_name', 50)->default('Kasir 1');
            $t->timestamp('opened_at');
            $t->decimal('opening_balance', 16, 2)->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->decimal('expected_cash', 16, 2)->nullable();  // saldo menurut sistem
            $t->decimal('actual_cash', 16, 2)->nullable();    // uang fisik dihitung
            $t->decimal('difference', 16, 2)->nullable();     // fisik - sistem
            $t->json('closing_summary')->nullable();          // rekap per metode bayar
            $t->enum('status', ['open', 'closed'])->default('open')->index();
            $t->text('notes')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cash_shift_id')->constrained()->cascadeOnDelete();
            $t->enum('type', ['in', 'out']);
            $t->decimal('amount', 16, 2);
            $t->string('reason', 255);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('promotions', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 150);
            // percent: diskon %, fixed: potongan nominal/unit, special_price: harga khusus, bogo: beli X gratis Y
            $t->enum('type', ['percent', 'fixed', 'special_price', 'bogo']);
            $t->enum('scope', ['product', 'category']);
            $t->decimal('value', 16, 2)->default(0);
            $t->unsignedInteger('buy_qty')->nullable();
            $t->unsignedInteger('get_qty')->nullable();
            $t->decimal('min_qty', 14, 3)->default(1);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->boolean('member_only')->default(false);
            $t->boolean('is_active')->default(true);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('promotion_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();
            $t->string('name', 150);
            $t->enum('type', ['percent', 'fixed']);
            $t->decimal('value', 16, 2);
            $t->decimal('min_purchase', 16, 2)->default(0);
            $t->decimal('max_discount', 16, 2)->nullable();
            $t->unsignedInteger('quota')->nullable();   // null = tak terbatas
            $t->unsignedInteger('used')->default(0);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_no', 30)->unique();
            $t->uuid('client_uuid')->unique();          // kunci idempotensi: cegah transaksi ganda
            $t->foreignId('cash_shift_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('subtotal', 16, 2);             // sebelum diskon apa pun
            $t->decimal('item_discount', 16, 2)->default(0);
            $t->decimal('promo_discount', 16, 2)->default(0);
            $t->decimal('transaction_discount', 16, 2)->default(0);
            $t->decimal('voucher_discount', 16, 2)->default(0);
            $t->decimal('points_discount', 16, 2)->default(0);
            $t->decimal('tax_amount', 16, 2)->default(0);
            $t->decimal('total', 16, 2);
            $t->decimal('paid_amount', 16, 2);
            $t->decimal('change_amount', 16, 2)->default(0);
            $t->decimal('cost_total', 18, 4)->default(0); // HPP
            $t->integer('points_earned')->default(0);
            $t->integer('points_redeemed')->default(0);
            $t->enum('status', ['completed', 'voided', 'partially_returned', 'returned'])->default('completed')->index();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('void_authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('voided_at')->nullable();
            $t->string('void_reason')->nullable();
            $t->unsignedInteger('print_count')->default(0);
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('promotion_id')->nullable()->constrained()->nullOnDelete();
            $t->string('product_name', 200);
            $t->string('barcode', 64)->nullable();
            $t->decimal('qty', 14, 3);
            $t->decimal('unit_price', 16, 2);
            $t->string('price_type', 20)->default('retail'); // retail / wholesale / special
            $t->decimal('discount_amount', 16, 2)->default(0); // diskon manual per item
            $t->decimal('promo_discount', 16, 2)->default(0);
            $t->decimal('line_total', 16, 2);               // qty*price - diskon
            $t->decimal('unit_cost', 16, 4)->default(0);    // HPP rata-rata saat jual
            $t->decimal('returned_qty', 14, 3)->default(0);
            $t->timestamps();
            $t->index(['product_id', 'created_at']);
        });

        Schema::create('sale_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $t->enum('method', ['cash', 'debit', 'credit', 'qris', 'transfer', 'ewallet']);
            $t->decimal('amount', 16, 2);
            $t->string('reference', 100)->nullable();
            $t->timestamps();
        });

        Schema::create('held_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 100);
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->json('payload');
            $t->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_no', 30)->unique();
            $t->foreignId('sale_id')->constrained()->restrictOnDelete();
            $t->foreignId('cash_shift_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('refund_amount', 16, 2);
            $t->enum('refund_method', ['cash', 'debit', 'credit', 'qris', 'transfer', 'ewallet']);
            $t->boolean('restock')->default(true);  // barang layak jual kembali ke stok
            $t->string('reason', 255);
            $t->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 14, 3);
            $t->decimal('refund_amount', 16, 2);
            $t->string('condition', 20)->default('good'); // good / damaged
        });

        Schema::create('point_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('type', ['earn', 'redeem', 'reversal', 'adjustment']);
            $t->integer('points');
            $t->integer('balance_after');
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('expense_no', 30)->unique();
            $t->date('date')->index();
            $t->string('category', 80);
            $t->decimal('amount', 16, 2);
            $t->string('description', 255);
            $t->foreignId('cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'point_transactions', 'sale_return_items', 'sale_returns', 'held_sales', 'sale_payments',
            'sale_items', 'sales', 'vouchers', 'promotion_items', 'promotions', 'cash_movements', 'cash_shifts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
