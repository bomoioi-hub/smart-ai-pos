<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CashShift;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PointTransaction;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Logika transaksi kasir. Semua harga & diskon dihitung ulang di server
 * (harga dari browser tidak dipercaya), kemudian penjualan, pembayaran,
 * pemotongan stok, poin, dan voucher disimpan dalam SATU transaksi database.
 */
class SaleService
{
    public function __construct(
        protected InventoryService $inventory,
        protected PromotionService $promotions,
    ) {
    }

    /**
     * Pratinjau perhitungan (tanpa menyimpan). Dipakai layar kasir dan checkout.
     *
     * @return array<string, mixed>
     */
    public function calculate(array $data, ?User $user = null): array
    {
        $customer = ! empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;
        $isMember = (bool) ($customer?->is_member);
        $lines = [];
        $subtotal = $itemDiscount = $promoDiscount = 0.0;

        $productIds = collect($data['items'] ?? [])->pluck('product_id')->unique()->all();
        $products = Product::whereIn('id', $productIds)->where('is_active', true)->get()->keyBy('id');

        foreach ($data['items'] ?? [] as $row) {
            $product = $products->get((int) $row['product_id']);
            if (! $product) {
                throw new BusinessException('Produk tidak ditemukan atau tidak aktif.');
            }
            $qty = round((float) $row['qty'], 3);
            if ($qty <= 0) {
                throw new BusinessException("Kuantitas {$product->name} harus lebih dari nol.");
            }
            if (! $product->unit?->allow_decimal && abs($qty - round($qty)) > 0.0005) {
                throw new BusinessException("Produk {$product->name} hanya dapat dijual dalam jumlah bulat.");
            }
            ['price' => $price, 'price_type' => $priceType] = $this->promotions->unitPrice($product, $qty);
            $gross = round($qty * $price);
            $promo = $this->promotions->bestPromotion($product, $qty, $price, $isMember);
            $manual = max(0, round((float) ($row['discount_amount'] ?? 0)));
            if ($manual + $promo['discount'] > $gross) {
                $manual = max(0, $gross - $promo['discount']);
            }
            $lineTotal = $gross - $promo['discount'] - $manual;

            $lines[] = [
                'product' => $product,
                'product_id' => $product->id,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'qty' => $qty,
                'unit_price' => $price,
                'price_type' => $priceType,
                'gross' => $gross,
                'promotion_id' => $promo['promotion']?->id,
                'promo_label' => $promo['label'],
                'promo_discount' => $promo['discount'],
                'discount_amount' => $manual,
                'line_total' => $lineTotal,
            ];
            $subtotal += $gross;
            $itemDiscount += $manual;
            $promoDiscount += $promo['discount'];
        }

        $afterItems = $subtotal - $itemDiscount - $promoDiscount;
        $trxDiscount = min($afterItems, max(0, round((float) ($data['transaction_discount'] ?? 0))));
        $afterTrx = $afterItems - $trxDiscount;

        // Voucher
        $voucher = null;
        $voucherDiscount = 0.0;
        if (! empty($data['voucher_code'])) {
            $voucher = Voucher::where('code', strtoupper(trim($data['voucher_code'])))->first();
            $this->assertVoucherUsable($voucher, $afterTrx);
            $voucherDiscount = $voucher->type === 'percent'
                ? $afterTrx * (float) $voucher->value / 100
                : (float) $voucher->value;
            if ($voucher->max_discount) {
                $voucherDiscount = min($voucherDiscount, (float) $voucher->max_discount);
            }
            $voucherDiscount = round(min($voucherDiscount, $afterTrx));
        }
        $afterVoucher = $afterTrx - $voucherDiscount;

        // Penukaran poin
        $pointsRedeemed = (int) ($data['redeem_points'] ?? 0);
        $pointsDiscount = 0.0;
        if ($pointsRedeemed > 0) {
            if (! $customer || ! $customer->is_member) {
                throw new BusinessException('Penukaran poin hanya untuk pelanggan member.');
            }
            if ($pointsRedeemed > $customer->points) {
                throw new BusinessException("Poin tidak cukup. Saldo poin {$customer->points}.");
            }
            $pointsDiscount = min($afterVoucher, $pointsRedeemed * (float) setting('point_value', 100));
            $pointsRedeemed = (int) ceil($pointsDiscount / max(1, (float) setting('point_value', 100)));
        }
        $net = $afterVoucher - $pointsDiscount;

        // Pajak
        $tax = 0.0;
        $total = $net;
        if (setting('tax_enabled') == '1') {
            $rate = (float) setting('tax_rate', 0);
            if (setting('tax_inclusive') == '1') {
                $tax = round($net * $rate / (100 + $rate));
            } else {
                $tax = round($net * $rate / 100);
                $total = $net + $tax;
            }
        }
        $total = round($total);

        $pointsEarned = 0;
        if ($customer?->is_member) {
            $pointsEarned = (int) floor($total / max(1, (float) setting('points_per_amount', 10000)));
        }

        return [
            'customer' => $customer,
            'lines' => $lines,
            'subtotal' => round($subtotal),
            'item_discount' => round($itemDiscount),
            'promo_discount' => round($promoDiscount),
            'transaction_discount' => $trxDiscount,
            'voucher' => $voucher,
            'voucher_discount' => $voucherDiscount,
            'points_redeemed' => $pointsRedeemed,
            'points_discount' => round($pointsDiscount),
            'tax_amount' => $tax,
            'total' => $total,
            'points_earned' => $pointsEarned,
            'manual_discount_total' => round($itemDiscount + $trxDiscount),
        ];
    }

    /**
     * Simpan penjualan. Idempoten berdasarkan client_uuid: request yang sama
     * (mis. tombol bayar ditekan dua kali / koneksi putus lalu diulang) tidak
     * menghasilkan transaksi ganda maupun pemotongan stok ganda.
     */
    public function checkout(array $data, User $user): Sale
    {
        if (empty($data['client_uuid'])) {
            throw new BusinessException('Kunci transaksi (client_uuid) wajib ada.');
        }
        if ($existing = Sale::where('client_uuid', $data['client_uuid'])->first()) {
            return $existing;
        }
        if (empty($data['items'])) {
            throw new BusinessException('Keranjang masih kosong.');
        }

        $shift = CashShift::where('user_id', $user->id)->where('status', 'open')->first();
        if (! $shift) {
            throw new BusinessException('Kas belum dibuka. Lakukan pembukaan kasir terlebih dahulu.');
        }
        $location = Location::where('is_sales_location', true)->where('is_active', true)->first();
        if (! $location) {
            throw new BusinessException('Lokasi penjualan belum ditentukan. Hubungi administrator.');
        }

        // Otorisasi diskon diperiksa DI LUAR transaksi agar percobaan PIN salah tetap tercatat di audit log.
        $this->assertDiscountAuthorized($this->calculate($data, $user), $data, $user);

        try {
            return DB::transaction(function () use ($data, $user, $shift, $location) {
                $calc = $this->calculate($data, $user);
                [$payments, $paid, $change] = $this->validatePayments($data['payments'] ?? [], $calc['total']);

                $sale = Sale::create([
                    'invoice_no' => DocumentNumber::next('INV'),
                    'client_uuid' => $data['client_uuid'],
                    'cash_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'customer_id' => $calc['customer']?->id,
                    'location_id' => $location->id,
                    'voucher_id' => $calc['voucher']?->id,
                    'subtotal' => $calc['subtotal'],
                    'item_discount' => $calc['item_discount'],
                    'promo_discount' => $calc['promo_discount'],
                    'transaction_discount' => $calc['transaction_discount'],
                    'voucher_discount' => $calc['voucher_discount'],
                    'points_discount' => $calc['points_discount'],
                    'tax_amount' => $calc['tax_amount'],
                    'total' => $calc['total'],
                    'paid_amount' => $paid,
                    'change_amount' => $change,
                    'points_earned' => $calc['points_earned'],
                    'points_redeemed' => $calc['points_redeemed'],
                    'status' => 'completed',
                    'notes' => $data['notes'] ?? null,
                ]);

                // Kunci produk dalam urutan id yang sama untuk semua kasir → mencegah deadlock.
                $lines = collect($calc['lines'])->sortBy('product_id')->values();
                $costTotal = 0.0;
                foreach ($lines as $line) {
                    $issued = $this->inventory->issue($line['product_id'], $location->id, $line['qty'], 'sale', [
                        'reference_type' => 'sale', 'reference_id' => $sale->id, 'reference_no' => $sale->invoice_no,
                        'user_id' => $user->id, 'created_at' => $data['created_at'] ?? null,
                    ]);
                    $costTotal += $issued['cost'];
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $line['product_id'],
                        'promotion_id' => $line['promotion_id'],
                        'product_name' => $line['name'],
                        'barcode' => $line['barcode'],
                        'qty' => $line['qty'],
                        'unit_price' => $line['unit_price'],
                        'price_type' => $line['price_type'],
                        'discount_amount' => $line['discount_amount'],
                        'promo_discount' => $line['promo_discount'],
                        'line_total' => $line['line_total'],
                        'unit_cost' => $issued['unit_cost'],
                    ]);
                }
                $sale->cost_total = $costTotal;
                $sale->save();

                foreach ($payments as $p) {
                    $sale->payments()->create($p);
                }

                if ($calc['voucher']) {
                    $v = Voucher::whereKey($calc['voucher']->id)->lockForUpdate()->first();
                    $this->assertVoucherUsable($v, 0);
                    $v->increment('used');
                }

                if ($calc['customer']) {
                    $customer = Customer::whereKey($calc['customer']->id)->lockForUpdate()->first();
                    $customer->total_spent = (float) $customer->total_spent + $calc['total'];
                    if ($calc['points_redeemed'] > 0) {
                        if ($customer->points < $calc['points_redeemed']) {
                            throw new BusinessException('Saldo poin berubah, silakan ulangi.');
                        }
                        $customer->points -= $calc['points_redeemed'];
                        $this->pointLog($customer, $sale, 'redeem', -$calc['points_redeemed'], "Tukar poin {$sale->invoice_no}");
                    }
                    if ($calc['points_earned'] > 0) {
                        $customer->points += $calc['points_earned'];
                        $this->pointLog($customer, $sale, 'earn', $calc['points_earned'], "Poin belanja {$sale->invoice_no}");
                    }
                    $customer->save();
                }

                if ($calc['manual_discount_total'] > 0) {
                    AuditLogger::log('discount', 'sale', "Diskon manual {$sale->invoice_no}: ".rupiah($calc['manual_discount_total']), $sale);
                }

                return $sale->fresh(['items', 'payments', 'customer', 'user']);
            }, 3);
        } catch (QueryException $e) {
            // Dua request identik nyaris bersamaan: yang kalah mengembalikan transaksi pemenang.
            if (str_contains($e->getMessage(), 'client_uuid') && ($existing = Sale::where('client_uuid', $data['client_uuid'])->first())) {
                return $existing;
            }
            throw $e;
        }
    }

    /** Void seluruh transaksi: stok dikembalikan ke batch asal, poin & voucher dibalik. */
    public function void(Sale $sale, string $reason, User $user, ?User $authorizer): Sale
    {
        return DB::transaction(function () use ($sale, $reason, $user, $authorizer) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if ($sale->status !== 'completed') {
                throw new BusinessException('Hanya transaksi berstatus selesai (tanpa retur) yang dapat di-void.');
            }
            if ($sale->shift?->status !== 'open') {
                throw new BusinessException('Shift transaksi ini sudah ditutup. Gunakan menu retur/refund.');
            }

            $this->inventory->reverseReference('sale', $sale->id, 'sale_void', [
                'reference_no' => $sale->invoice_no, 'notes' => 'Void: '.$reason, 'user_id' => $user->id,
            ]);

            if ($sale->customer_id) {
                $customer = Customer::whereKey($sale->customer_id)->lockForUpdate()->first();
                $delta = $sale->points_redeemed - $sale->points_earned;
                $customer->points = max(0, $customer->points + $delta);
                $customer->total_spent = max(0, (float) $customer->total_spent - (float) $sale->total);
                $customer->save();
                if ($delta !== 0) {
                    $this->pointLog($customer, $sale, 'reversal', $delta, "Void {$sale->invoice_no}");
                }
            }
            if ($sale->voucher_id) {
                Voucher::whereKey($sale->voucher_id)->where('used', '>', 0)->decrement('used');
            }

            $sale->update([
                'status' => 'voided', 'voided_by' => $user->id, 'void_authorized_by' => $authorizer?->id,
                'voided_at' => now(), 'void_reason' => $reason,
            ]);
            AuditLogger::log('void', 'sale', "Void transaksi {$sale->invoice_no} ({$reason})".($authorizer ? " — otorisasi {$authorizer->name}" : ''), $sale,
                ['status' => 'completed', 'total' => $sale->total], ['status' => 'voided']);

            return $sale;
        });
    }

    /**
     * Retur pelanggan / refund sebagian atau penuh.
     *
     * @param  array<int, array{sale_item_id:int, qty:float, condition?:string}>  $items
     */
    public function processReturn(Sale $sale, array $items, string $reason, string $refundMethod, User $user, ?User $authorizer): SaleReturn
    {
        return DB::transaction(function () use ($sale, $items, $reason, $refundMethod, $user, $authorizer) {
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->with('items')->firstOrFail();
            if (! in_array($sale->status, ['completed', 'partially_returned'], true)) {
                throw new BusinessException('Transaksi ini tidak dapat diretur.');
            }
            $shift = CashShift::where('user_id', $user->id)->where('status', 'open')->first();
            if ($refundMethod === 'cash' && ! $shift) {
                throw new BusinessException('Refund tunai membutuhkan kas yang sedang dibuka.');
            }

            $lineSum = (float) $sale->items->sum('line_total');
            $ratio = $lineSum > 0 ? (float) $sale->total / $lineSum : 0; // alokasi diskon transaksi/voucher/poin/pajak
            $return = SaleReturn::create([
                'return_no' => DocumentNumber::next('RTJ'),
                'sale_id' => $sale->id,
                'cash_shift_id' => $shift?->id,
                'user_id' => $user->id,
                'authorized_by' => $authorizer?->id,
                'refund_amount' => 0,
                'refund_method' => $refundMethod,
                'restock' => true,
                'reason' => $reason,
            ]);

            $refundTotal = 0.0;
            $count = 0;
            foreach (collect($items)->sortBy('sale_item_id') as $row) {
                $qty = round((float) ($row['qty'] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                $item = $sale->items->firstWhere('id', (int) $row['sale_item_id']);
                if (! $item) {
                    throw new BusinessException('Item retur tidak termasuk dalam transaksi ini.');
                }
                $item = SaleItem::whereKey($item->id)->lockForUpdate()->first();
                $returnable = (float) $item->qty - (float) $item->returned_qty;
                if ($qty > $returnable + 0.0005) {
                    throw new BusinessException("Jumlah retur {$item->product_name} melebihi sisa yang dapat diretur (".qty($returnable).').');
                }
                $refund = round((float) $item->line_total / (float) $item->qty * $qty * $ratio);
                $condition = ($row['condition'] ?? 'good') === 'damaged' ? 'damaged' : 'good';

                $opt = ['reference_type' => 'sale_return', 'reference_id' => $return->id, 'reference_no' => $return->return_no,
                    'unit_cost' => (float) $item->unit_cost, 'user_id' => $user->id, 'notes' => "Retur {$sale->invoice_no}"];
                $this->inventory->receive($item->product_id, $sale->location_id, $qty, 'sale_return', $opt);
                if ($condition === 'damaged') {
                    $this->inventory->issue($item->product_id, $sale->location_id, $qty, 'damaged',
                        array_merge($opt, ['notes' => "Retur rusak {$sale->invoice_no}"]));
                }

                $item->returned_qty = (float) $item->returned_qty + $qty;
                $item->save();
                $return->items()->create([
                    'sale_item_id' => $item->id, 'product_id' => $item->product_id, 'qty' => $qty,
                    'refund_amount' => $refund, 'condition' => $condition,
                ]);
                $refundTotal += $refund;
                $count++;
            }
            if ($count === 0) {
                throw new BusinessException('Pilih minimal satu barang untuk diretur.');
            }
            $return->update(['refund_amount' => $refundTotal]);

            $fresh = $sale->fresh('items');
            $allReturned = $fresh->items->every(fn ($i) => (float) $i->returned_qty + 0.0005 >= (float) $i->qty);
            $sale->update(['status' => $allReturned ? 'returned' : 'partially_returned']);

            if ($sale->customer_id && $sale->points_earned > 0 && (float) $sale->total > 0) {
                $customer = Customer::whereKey($sale->customer_id)->lockForUpdate()->first();
                $pts = (int) floor($sale->points_earned * $refundTotal / (float) $sale->total);
                if ($pts > 0) {
                    $customer->points = max(0, $customer->points - $pts);
                    $customer->total_spent = max(0, (float) $customer->total_spent - $refundTotal);
                    $customer->save();
                    $this->pointLog($customer, $sale, 'reversal', -$pts, "Retur {$return->return_no}");
                }
            }

            AuditLogger::log('return', 'sale', "Retur {$return->return_no} atas {$sale->invoice_no}: refund ".rupiah($refundTotal)." ({$reason})", $return);

            return $return->fresh('items');
        });
    }

    /** Verifikasi otorisasi supervisor (username + PIN/password) untuk tindakan sensitif. */
    public function verifyAuthorizer(?string $username, ?string $secret, string $permission = 'pos.authorize'): User
    {
        $auth = User::where('username', $username)->where('is_active', true)->first();
        $ok = $auth && $secret !== null && $secret !== ''
            && (($auth->pin && Hash::check($secret, $auth->pin)) || Hash::check($secret, $auth->password));
        if (! $ok || ! $auth->hasPermission($permission)) {
            AuditLogger::log('authorization_failed', 'sale', "Otorisasi gagal untuk username '{$username}'");
            throw new BusinessException('Otorisasi ditolak: username/PIN salah atau tidak berwenang.');
        }

        return $auth;
    }

    protected function assertDiscountAuthorized(array $calc, array $data, User $user): void
    {
        if ($calc['manual_discount_total'] <= 0 || $user->hasPermission('pos.discount')) {
            return;
        }
        $limitPct = (float) setting('discount_limit_cashier', 10);
        $base = max(1, $calc['subtotal'] - $calc['promo_discount']);
        if ($calc['manual_discount_total'] / $base * 100 <= $limitPct + 0.0001) {
            return;
        }
        $auth = $data['authorization'] ?? [];
        $this->verifyAuthorizer($auth['username'] ?? null, $auth['pin'] ?? null);
    }

    /** @return array{0: array, 1: float, 2: float} */
    protected function validatePayments(array $payments, float $total): array
    {
        $valid = [];
        $sum = $nonCash = $cash = 0.0;
        foreach ($payments as $p) {
            $amount = round((float) ($p['amount'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            $method = $p['method'] ?? 'cash';
            if (! in_array($method, ['cash', 'debit', 'credit', 'qris', 'transfer', 'ewallet'], true)) {
                throw new BusinessException('Metode pembayaran tidak dikenal.');
            }
            $valid[] = ['method' => $method, 'amount' => $amount, 'reference' => $p['reference'] ?? null];
            $sum += $amount;
            $method === 'cash' ? $cash += $amount : $nonCash += $amount;
        }
        if ($sum + 0.0001 < $total) {
            throw new BusinessException('Pembayaran kurang '.rupiah($total - $sum).'.');
        }
        if ($nonCash > $total + 0.0001) {
            throw new BusinessException('Pembayaran non-tunai tidak boleh melebihi total belanja.');
        }
        $change = round($sum - $total);
        if ($change > $cash + 0.0001) {
            throw new BusinessException('Kembalian hanya dapat diberikan dari pembayaran tunai.');
        }

        return [$valid, $sum, $change];
    }

    protected function assertVoucherUsable(?Voucher $voucher, float $amount): void
    {
        if (! $voucher || ! $voucher->is_active) {
            throw new BusinessException('Voucher tidak ditemukan atau tidak aktif.');
        }
        if (now()->lt($voucher->starts_at) || now()->gt($voucher->ends_at)) {
            throw new BusinessException('Voucher di luar masa berlaku.');
        }
        if ($voucher->quota !== null && $voucher->used >= $voucher->quota) {
            throw new BusinessException('Kuota voucher sudah habis.');
        }
        if ($amount > 0 && $amount + 0.0001 < (float) $voucher->min_purchase) {
            throw new BusinessException('Minimal belanja untuk voucher ini '.rupiah($voucher->min_purchase).'.');
        }
    }

    protected function pointLog(Customer $customer, Sale $sale, string $type, int $points, string $desc): void
    {
        PointTransaction::create([
            'customer_id' => $customer->id, 'sale_id' => $sale->id, 'type' => $type,
            'points' => $points, 'balance_after' => $customer->points, 'description' => $desc,
        ]);
    }
}
