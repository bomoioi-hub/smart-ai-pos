<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Alur pengadaan: Purchase Request → Purchase Order → Persetujuan Manajer →
 * Penerimaan Barang (cocok PO vs terima) → Invoice → Pembayaran → Retur.
 * Rekomendasi AI hanya mengisi draft; pembelian tetap butuh persetujuan.
 */
class PurchaseService
{
    public function __construct(protected InventoryService $inventory)
    {
    }

    /** @param array<int, array{product_id:int, qty:float, supplier_id?:int|null, ai_recommended_qty?:float|null, notes?:string|null}> $items */
    public function createRequest(array $items, User $user, ?string $notes = null, string $source = 'manual'): PurchaseRequest
    {
        $items = array_values(array_filter($items, fn ($i) => (float) ($i['qty'] ?? 0) > 0));
        if (! $items) {
            throw new BusinessException('Isi minimal satu barang dengan jumlah lebih dari nol.');
        }

        return DB::transaction(function () use ($items, $user, $notes, $source) {
            $pr = PurchaseRequest::create([
                'request_no' => DocumentNumber::next('PR'), 'source' => $source, 'status' => 'draft',
                'notes' => $notes, 'requested_by' => $user->id,
            ]);
            foreach ($items as $i) {
                $product = Product::findOrFail($i['product_id']);
                $pr->items()->create([
                    'product_id' => $product->id,
                    'supplier_id' => $i['supplier_id'] ?? $product->supplier_id,
                    'qty' => $i['qty'],
                    'ai_recommended_qty' => $i['ai_recommended_qty'] ?? null,
                    'estimated_price' => $product->purchase_price,
                    'notes' => $i['notes'] ?? null,
                ]);
            }
            AuditLogger::log('create', 'purchase', "Membuat purchase request {$pr->request_no}".($source === 'ai' ? ' dari rekomendasi AI' : ''), $pr);

            return $pr;
        });
    }

    public function submitRequest(PurchaseRequest $pr): void
    {
        $this->assertStatus($pr->status, ['draft'], 'Purchase request');
        $pr->update(['status' => 'submitted']);
        AuditLogger::log('submit', 'purchase', "Mengajukan {$pr->request_no}", $pr);
    }

    public function decideRequest(PurchaseRequest $pr, bool $approve, User $user, ?string $reason = null): void
    {
        $this->assertStatus($pr->status, ['submitted'], 'Purchase request');
        $pr->update([
            'status' => $approve ? 'approved' : 'rejected', 'approved_by' => $user->id, 'approved_at' => now(),
            'rejection_reason' => $approve ? null : $reason,
        ]);
        AuditLogger::log($approve ? 'approve' : 'reject', 'purchase', ($approve ? 'Menyetujui ' : 'Menolak ')."{$pr->request_no}".($reason ? " ({$reason})" : ''), $pr);
    }

    /** Pecah PR yang disetujui menjadi PO per supplier. @return PurchaseOrder[] */
    public function convertRequest(PurchaseRequest $pr, User $user, int $locationId): array
    {
        $this->assertStatus($pr->status, ['approved'], 'Purchase request');

        return DB::transaction(function () use ($pr, $user, $locationId) {
            $pr->load('items.product');
            $groups = $pr->items->groupBy(fn ($i) => $i->supplier_id ?: $i->product->supplier_id);
            if ($groups->has('') || $groups->has(null)) {
                throw new BusinessException('Semua barang harus memiliki supplier sebelum dibuat PO.');
            }
            $orders = [];
            foreach ($groups as $supplierId => $items) {
                $orders[] = $this->createOrder((int) $supplierId, $items->map(fn ($i) => [
                    'product_id' => $i->product_id, 'qty' => (float) $i->qty, 'unit_cost' => (float) ($i->estimated_price ?: $i->product->purchase_price),
                ])->all(), $user, $locationId, now()->toDateString(), null, "Dari {$pr->request_no}", $pr->id);
            }
            $pr->update(['status' => 'converted']);

            return $orders;
        });
    }

    public function createOrder(int $supplierId, array $items, User $user, int $locationId, string $orderDate, ?string $expectedDate = null, ?string $notes = null, ?int $prId = null, float $discount = 0, float $tax = 0): PurchaseOrder
    {
        $items = array_values(array_filter($items, fn ($i) => (float) ($i['qty'] ?? 0) > 0));
        if (! $items) {
            throw new BusinessException('PO harus memiliki minimal satu barang.');
        }
        $supplier = Supplier::findOrFail($supplierId);

        return DB::transaction(function () use ($supplier, $items, $user, $locationId, $orderDate, $expectedDate, $notes, $prId, $discount, $tax) {
            $po = PurchaseOrder::create([
                'po_no' => DocumentNumber::next('PO'), 'supplier_id' => $supplier->id, 'purchase_request_id' => $prId,
                'location_id' => $locationId, 'order_date' => $orderDate,
                'expected_date' => $expectedDate ?: now()->parse($orderDate)->addDays($supplier->lead_time_days)->toDateString(),
                'status' => 'draft', 'notes' => $notes, 'created_by' => $user->id,
            ]);
            $subtotal = 0;
            foreach ($items as $i) {
                $line = round((float) $i['qty'] * (float) $i['unit_cost'], 2);
                $po->items()->create([
                    'product_id' => $i['product_id'], 'qty_ordered' => $i['qty'], 'unit_cost' => $i['unit_cost'], 'subtotal' => $line,
                ]);
                $subtotal += $line;
            }
            $po->update(['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => max(0, $subtotal - $discount + $tax)]);
            AuditLogger::log('create', 'purchase', "Membuat PO {$po->po_no} ke {$supplier->name} senilai ".rupiah($po->total), $po);

            return $po;
        });
    }

    public function submitOrder(PurchaseOrder $po): void
    {
        $this->assertStatus($po->status, ['draft', 'rejected'], 'PO');
        $po->update(['status' => 'pending_approval', 'rejection_reason' => null]);
        AuditLogger::log('submit', 'purchase', "Mengajukan persetujuan PO {$po->po_no}", $po);
    }

    public function decideOrder(PurchaseOrder $po, bool $approve, User $user, ?string $reason = null): void
    {
        $this->assertStatus($po->status, ['pending_approval'], 'PO');
        if ($approve && $po->created_by === $user->id && ! $user->isSuperAdmin()) {
            throw new BusinessException('Pembuat PO tidak dapat menyetujui PO-nya sendiri (pemisahan tugas).');
        }
        $po->update([
            'status' => $approve ? 'approved' : 'rejected', 'approved_by' => $user->id, 'approved_at' => now(),
            'rejection_reason' => $approve ? null : $reason,
        ]);
        AuditLogger::log($approve ? 'approve' : 'reject', 'purchase', ($approve ? 'Menyetujui PO ' : 'Menolak PO ')."{$po->po_no} senilai ".rupiah($po->total).($reason ? " ({$reason})" : ''), $po);
    }

    public function cancelOrder(PurchaseOrder $po, string $reason): void
    {
        $this->assertStatus($po->status, ['draft', 'pending_approval', 'approved', 'rejected'], 'PO');
        if ($po->items()->where('qty_received', '>', 0)->exists()) {
            throw new BusinessException('PO yang sudah diterima sebagian tidak dapat dibatalkan.');
        }
        $po->update(['status' => 'cancelled', 'notes' => trim(($po->notes ?? '')."\nDibatalkan: ".$reason)]);
        AuditLogger::log('cancel', 'purchase', "Membatalkan PO {$po->po_no}: {$reason}", $po);
    }

    /**
     * Penerimaan barang atas PO. Barang masuk sebagai batch baru (nomor batch &
     * kedaluwarsa), HPP rata-rata diperbarui, invoice & utang supplier dibuat.
     *
     * @param array<int, array{purchase_order_item_id:int, qty_received:float, qty_rejected?:float, unit_cost?:float, batch_no?:string|null, expiry_date?:string|null, notes?:string|null}> $items
     */
    public function receive(PurchaseOrder $po, array $items, User $user, array $meta = []): GoodsReceipt
    {
        return DB::transaction(function () use ($po, $items, $user, $meta) {
            $po = PurchaseOrder::whereKey($po->id)->lockForUpdate()->with('supplier')->firstOrFail();
            $this->assertStatus($po->status, ['approved', 'partially_received'], 'PO');

            $receipt = GoodsReceipt::create([
                'receipt_no' => DocumentNumber::next('GRN'), 'purchase_order_id' => $po->id, 'supplier_id' => $po->supplier_id,
                'location_id' => $meta['location_id'] ?? $po->location_id, 'supplier_delivery_no' => $meta['delivery_no'] ?? null,
                'received_date' => $meta['received_date'] ?? now()->toDateString(), 'notes' => $meta['notes'] ?? null,
                'received_by' => $user->id,
            ]);

            $total = 0.0;
            $lines = 0;
            foreach ($items as $row) {
                $qtyIn = round((float) ($row['qty_received'] ?? 0), 3);
                $qtyRej = round((float) ($row['qty_rejected'] ?? 0), 3);
                if ($qtyIn <= 0 && $qtyRej <= 0) {
                    continue;
                }
                $poItem = PurchaseOrderItem::whereKey($row['purchase_order_item_id'])->where('purchase_order_id', $po->id)->lockForUpdate()->first();
                if (! $poItem) {
                    throw new BusinessException('Item penerimaan tidak sesuai dengan PO.');
                }
                $outstanding = (float) $poItem->qty_ordered - (float) $poItem->qty_received;
                if ($qtyIn > $outstanding + 0.0005) {
                    throw new BusinessException("Jumlah diterima {$poItem->product->name} melebihi sisa PO (".qty($outstanding).').');
                }
                $product = $poItem->product;
                if ($product->track_expiry && $qtyIn > 0 && empty($row['expiry_date'])) {
                    throw new BusinessException("Tanggal kedaluwarsa wajib diisi untuk {$product->name}.");
                }
                $cost = (float) ($row['unit_cost'] ?? $poItem->unit_cost);
                $batchId = null;
                if ($qtyIn > 0) {
                    $movement = $this->inventory->receive($product->id, $receipt->location_id, $qtyIn, 'purchase_receipt', [
                        'unit_cost' => $cost, 'update_cost' => true,
                        'batch_no' => $row['batch_no'] ?? null, 'expiry_date' => $row['expiry_date'] ?? null,
                        'reference_type' => 'goods_receipt', 'reference_id' => $receipt->id, 'reference_no' => $receipt->receipt_no,
                        'user_id' => $user->id, 'notes' => "PO {$po->po_no}",
                    ]);
                    $batchId = $movement->stock_batch_id;
                    $poItem->qty_received = round((float) $poItem->qty_received + $qtyIn, 3);
                    $poItem->save();
                    $product->suppliers()->syncWithoutDetaching([$po->supplier_id => ['last_price' => $cost]]);
                }
                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id, 'product_id' => $product->id, 'stock_batch_id' => $batchId,
                    'qty_received' => $qtyIn, 'qty_rejected' => $qtyRej, 'unit_cost' => $cost,
                    'batch_no' => $row['batch_no'] ?? null, 'expiry_date' => $row['expiry_date'] ?? null, 'notes' => $row['notes'] ?? null,
                ]);
                $total += $qtyIn * $cost;
                $lines++;
            }
            if ($lines === 0) {
                throw new BusinessException('Isi jumlah diterima minimal untuk satu barang.');
            }
            $receipt->update(['total' => round($total, 2)]);

            $po->load('items');
            $complete = $po->items->every(fn ($i) => (float) $i->qty_received + 0.0005 >= (float) $i->qty_ordered);
            $po->update(['status' => $complete ? 'received' : 'partially_received']);

            if ($total > 0) {
                PurchaseInvoice::create([
                    'invoice_no' => DocumentNumber::next('PINV'), 'supplier_invoice_no' => $meta['supplier_invoice_no'] ?? null,
                    'supplier_id' => $po->supplier_id, 'purchase_order_id' => $po->id, 'goods_receipt_id' => $receipt->id,
                    'invoice_date' => $receipt->received_date, 'due_date' => now()->parse($receipt->received_date)->addDays($po->supplier->payment_term_days),
                    'total' => round($total, 2), 'status' => 'unpaid', 'user_id' => $user->id,
                ]);
                Supplier::whereKey($po->supplier_id)->lockForUpdate()->first()->increment('balance', round($total, 2));
            }
            AuditLogger::log('receive', 'purchase', "Penerimaan {$receipt->receipt_no} atas PO {$po->po_no} senilai ".rupiah($total), $receipt);

            return $receipt;
        });
    }

    public function pay(PurchaseInvoice $invoice, float $amount, string $method, User $user, ?string $date = null, ?string $reference = null): SupplierPayment
    {
        return DB::transaction(function () use ($invoice, $amount, $method, $user, $date, $reference) {
            $invoice = PurchaseInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $outstanding = round((float) $invoice->total - (float) $invoice->paid_amount - (float) $invoice->return_credit, 2);
            if ($amount <= 0 || $amount > $outstanding + 0.001) {
                throw new BusinessException('Nominal pembayaran harus antara Rp1 dan sisa tagihan '.rupiah($outstanding).'.');
            }
            $payment = SupplierPayment::create([
                'payment_no' => DocumentNumber::next('PAY'), 'supplier_id' => $invoice->supplier_id, 'purchase_invoice_id' => $invoice->id,
                'payment_date' => $date ?: now()->toDateString(), 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'user_id' => $user->id,
            ]);
            $invoice->paid_amount = (float) $invoice->paid_amount + $amount;
            $invoice->status = $this->invoiceStatus($invoice);
            $invoice->save();
            Supplier::whereKey($invoice->supplier_id)->lockForUpdate()->first()->decrement('balance', $amount);
            AuditLogger::log('pay', 'purchase', "Pembayaran {$payment->payment_no} untuk {$invoice->invoice_no}: ".rupiah($amount), $payment);

            return $payment;
        });
    }

    /** @param array<int, array{product_id:int, qty:float, unit_cost:float}> $items */
    public function returnToSupplier(int $supplierId, int $locationId, array $items, string $reason, User $user, ?int $invoiceId = null): PurchaseReturn
    {
        return DB::transaction(function () use ($supplierId, $locationId, $items, $reason, $user, $invoiceId) {
            $ret = PurchaseReturn::create([
                'return_no' => DocumentNumber::next('RTS'), 'supplier_id' => $supplierId, 'purchase_invoice_id' => $invoiceId,
                'location_id' => $locationId, 'return_date' => now()->toDateString(), 'reason' => $reason, 'user_id' => $user->id,
            ]);
            $total = 0.0;
            foreach (collect($items)->sortBy('product_id') as $i) {
                $q = round((float) ($i['qty'] ?? 0), 3);
                if ($q <= 0) {
                    continue;
                }
                $this->inventory->issue((int) $i['product_id'], $locationId, $q, 'supplier_return', [
                    'reference_type' => 'purchase_return', 'reference_id' => $ret->id, 'reference_no' => $ret->return_no,
                    'user_id' => $user->id, 'notes' => $reason,
                ]);
                $sub = round($q * (float) $i['unit_cost'], 2);
                $ret->items()->create(['product_id' => $i['product_id'], 'qty' => $q, 'unit_cost' => $i['unit_cost'], 'subtotal' => $sub]);
                $total += $sub;
            }
            if ($total <= 0) {
                throw new BusinessException('Isi minimal satu barang yang diretur.');
            }
            $ret->update(['total' => $total]);

            if ($invoiceId) {
                $invoice = PurchaseInvoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();
                $outstanding = (float) $invoice->total - (float) $invoice->paid_amount - (float) $invoice->return_credit;
                $credit = min($total, max(0, $outstanding));
                $invoice->return_credit = (float) $invoice->return_credit + $credit;
                $invoice->status = $this->invoiceStatus($invoice);
                $invoice->save();
                if ($credit > 0) {
                    Supplier::whereKey($supplierId)->lockForUpdate()->first()->decrement('balance', $credit);
                }
            }
            AuditLogger::log('return', 'purchase', "Retur supplier {$ret->return_no}: ".rupiah($total)." ({$reason})", $ret);

            return $ret;
        });
    }

    protected function invoiceStatus(PurchaseInvoice $inv): string
    {
        $settled = (float) $inv->paid_amount + (float) $inv->return_credit;
        if ($settled + 0.01 >= (float) $inv->total) {
            return 'paid';
        }

        return $settled > 0 ? 'partial' : 'unpaid';
    }

    protected function assertStatus(string $current, array $allowed, string $doc): void
    {
        if (! in_array($current, $allowed, true)) {
            throw new BusinessException("{$doc} berstatus '{$current}' sehingga tindakan ini tidak dapat dilakukan.");
        }
    }
}
