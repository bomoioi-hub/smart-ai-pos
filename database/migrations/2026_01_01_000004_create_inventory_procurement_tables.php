<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventaris (pergerakan stok, penyesuaian, opname, transfer) dan
 * pengadaan (purchase request, purchase order, penerimaan barang,
 * invoice, pembayaran, retur supplier).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_batch_id')->nullable()->constrained()->nullOnDelete();
            // jenis pergerakan stok
            $t->enum('type', [
                'opening', 'purchase_receipt', 'sale', 'sale_void', 'sale_return',
                'adjustment_in', 'adjustment_out', 'opname', 'transfer_in', 'transfer_out',
                'damaged', 'expired', 'supplier_return',
            ])->index();
            $t->decimal('qty', 14, 3);              // bertanda: + masuk, - keluar
            $t->decimal('stock_before', 14, 3);     // stok lokasi sebelum
            $t->decimal('stock_after', 14, 3);      // stok lokasi sesudah
            $t->decimal('unit_cost', 16, 4)->default(0);
            $t->string('reference_type', 60)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('reference_no', 40)->nullable();
            $t->string('notes', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['product_id', 'created_at']);
            $t->index(['reference_type', 'reference_id']);
        });

        Schema::create('stock_adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('adjustment_no', 30)->unique();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->enum('type', ['adjustment', 'damaged', 'expired', 'stock_in', 'stock_out']);
            $t->string('reason', 255);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('qty', 14, 3);  // bertanda
            $t->decimal('unit_cost', 16, 4)->default(0);
            $t->string('batch_no', 60)->nullable();
            $t->date('expiry_date')->nullable();
            $t->string('notes')->nullable();
        });

        Schema::create('stock_opnames', function (Blueprint $t) {
            $t->id();
            $t->string('opname_no', 30)->unique();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->enum('status', ['draft', 'completed', 'cancelled'])->default('draft');
            $t->unsignedBigInteger('snapshot_movement_id')->default(0); // id kartu stok terakhir saat lembar dibuat
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('stock_opname_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('system_qty', 14, 3);
            $t->decimal('physical_qty', 14, 3)->nullable();
            $t->decimal('difference', 14, 3)->nullable();
            $t->string('notes')->nullable();
            $t->unique(['stock_opname_id', 'product_id']);
        });

        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('transfer_no', 30)->unique();
            $t->foreignId('from_location_id')->constrained('locations')->restrictOnDelete();
            $t->foreignId('to_location_id')->constrained('locations')->restrictOnDelete();
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 14, 3);
        });

        Schema::create('purchase_requests', function (Blueprint $t) {
            $t->id();
            $t->string('request_no', 30)->unique();
            $t->enum('source', ['manual', 'ai'])->default('manual');
            $t->enum('status', ['draft', 'submitted', 'approved', 'rejected', 'converted'])->default('draft')->index();
            $t->text('notes')->nullable();
            $t->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('rejection_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_request_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('qty', 14, 3);
            $t->decimal('ai_recommended_qty', 14, 3)->nullable();
            $t->decimal('estimated_price', 16, 2)->default(0);
            $t->string('notes')->nullable();
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('po_no', 30)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_request_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete(); // lokasi tujuan penerimaan
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->enum('status', ['draft', 'pending_approval', 'approved', 'rejected', 'partially_received', 'received', 'cancelled'])
                ->default('draft')->index();
            $t->decimal('subtotal', 16, 2)->default(0);
            $t->decimal('discount', 16, 2)->default(0);
            $t->decimal('tax', 16, 2)->default(0);
            $t->decimal('total', 16, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('rejection_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty_ordered', 14, 3);
            $t->decimal('qty_received', 14, 3)->default(0);
            $t->decimal('unit_cost', 16, 2);
            $t->decimal('subtotal', 16, 2);
        });

        Schema::create('goods_receipts', function (Blueprint $t) {
            $t->id();
            $t->string('receipt_no', 30)->unique();
            $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->string('supplier_delivery_no', 60)->nullable(); // no. surat jalan
            $t->date('received_date');
            $t->decimal('total', 16, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('stock_batch_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('qty_received', 14, 3);
            $t->decimal('qty_rejected', 14, 3)->default(0);
            $t->decimal('unit_cost', 16, 2);
            $t->string('batch_no', 60)->nullable();
            $t->date('expiry_date')->nullable();
            $t->string('notes')->nullable();
        });

        Schema::create('purchase_invoices', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_no', 30)->unique();          // nomor internal
            $t->string('supplier_invoice_no', 60)->nullable(); // nomor dari supplier
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('goods_receipt_id')->nullable()->constrained()->nullOnDelete();
            $t->date('invoice_date');
            $t->date('due_date');
            $t->decimal('total', 16, 2);
            $t->decimal('paid_amount', 16, 2)->default(0);
            $t->decimal('return_credit', 16, 2)->default(0);
            $t->enum('status', ['unpaid', 'partial', 'paid'])->default('unpaid')->index();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $t) {
            $t->id();
            $t->string('payment_no', 30)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_invoice_id')->constrained()->restrictOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 16, 2);
            $t->enum('method', ['cash', 'transfer', 'giro', 'other'])->default('transfer');
            $t->string('reference', 100)->nullable();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('return_no', 30)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('goods_receipt_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('purchase_invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('location_id')->constrained()->restrictOnDelete();
            $t->date('return_date');
            $t->decimal('total', 16, 2)->default(0);
            $t->string('reason', 255);
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('qty', 14, 3);
            $t->decimal('unit_cost', 16, 2);
            $t->decimal('subtotal', 16, 2);
        });
    }

    public function down(): void
    {
        foreach (['purchase_return_items', 'purchase_returns', 'supplier_payments', 'purchase_invoices',
            'goods_receipt_items', 'goods_receipts', 'purchase_order_items', 'purchase_orders',
            'purchase_request_items', 'purchase_requests', 'stock_transfer_items', 'stock_transfers',
            'stock_opname_items', 'stock_opnames', 'stock_adjustment_items', 'stock_adjustments', 'stock_movements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
