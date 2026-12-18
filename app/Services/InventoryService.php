<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA pintu perubahan stok.
 *
 * Prinsip:
 *  1. Setiap operasi berjalan di dalam DB transaction (dibuka pemanggil atau di sini).
 *  2. Baris produk dikunci (SELECT ... FOR UPDATE) sehingga transaksi kasir yang
 *     bersamaan pada produk yang sama diproses berurutan → tidak ada stok ganda.
 *  3. Pengeluaran stok memotong batch dengan urutan FEFO (kedaluwarsa paling awal
 *     lebih dulu, lalu FIFO berdasarkan tanggal terima).
 *  4. Setiap perubahan menghasilkan baris stock_movements (kartu stok) lengkap
 *     dengan waktu, produk, jumlah, jenis, referensi, dan pengguna.
 *  5. Stok negatif ditolak kecuali produk diberi izin khusus allow_negative_stock.
 */
class InventoryService
{
    public const EPS = 0.0005;

    /**
     * Tambah stok (penerimaan, retur pelanggan, penyesuaian +, opname +, transfer masuk).
     *
     * @param  array{unit_cost?:float, batch_no?:string, expiry_date?:string|null, update_cost?:bool,
     *               reference_type?:string, reference_id?:int, reference_no?:string, notes?:string,
     *               restore_batch_id?:int|null, user_id?:int|null}  $opt
     */
    public function receive(int $productId, int $locationId, float $qty, string $type, array $opt = []): StockMovement
    {
        if ($qty <= self::EPS) {
            throw new BusinessException('Jumlah stok masuk harus lebih dari nol.');
        }

        return DB::transaction(function () use ($productId, $locationId, $qty, $type, $opt) {
            $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
            $stockRow = $this->lockStockRow($productId, $locationId);
            $unitCost = (float) ($opt['unit_cost'] ?? $product->average_cost);

            // Kembalikan ke batch asal (dipakai saat void / retur) bila batch masih ada.
            $batch = null;
            if (! empty($opt['restore_batch_id'])) {
                $batch = StockBatch::whereKey($opt['restore_batch_id'])->where('location_id', $locationId)->lockForUpdate()->first();
                if ($batch) {
                    $batch->qty_remaining = round((float) $batch->qty_remaining + $qty, 3);
                    $batch->save();
                    $unitCost = (float) $batch->unit_cost;
                }
            }
            if (! $batch) {
                $batch = StockBatch::create([
                    'product_id' => $productId,
                    'location_id' => $locationId,
                    'batch_no' => $opt['batch_no'] ?? $this->autoBatchNo($opt['reference_no'] ?? $type),
                    'expiry_date' => $opt['expiry_date'] ?? null,
                    'qty_initial' => $qty,
                    'qty_remaining' => $qty,
                    'unit_cost' => $unitCost,
                    'source_type' => $opt['reference_type'] ?? $type,
                    'source_id' => $opt['reference_id'] ?? null,
                    'received_at' => now(),
                ]);
            }

            // HPP rata-rata tertimbang bergerak hanya diperbarui oleh pembelian/stok awal.
            if (! empty($opt['update_cost'])) {
                $currentTotal = max(0.0, (float) $product->stock);
                $currentAvg = (float) $product->average_cost;
                $product->average_cost = $currentTotal + $qty > 0
                    ? round((($currentTotal * $currentAvg) + ($qty * $unitCost)) / ($currentTotal + $qty), 4)
                    : $unitCost;
                $product->purchase_price = $unitCost;
            }

            $before = (float) $stockRow->qty;
            $stockRow->qty = round($before + $qty, 3);
            $stockRow->save();
            $product->stock = round((float) $product->stock + $qty, 3);
            $product->save();

            return $this->movement($product, $locationId, $batch->id, $type, $qty, $before, (float) $stockRow->qty, $unitCost, $opt);
        });
    }

    /**
     * Kurangi stok dengan FEFO. Mengembalikan daftar movement (satu per batch terpakai)
     * dan total biaya (HPP) yang keluar.
     *
     * @return array{movements: StockMovement[], cost: float, unit_cost: float}
     */
    public function issue(int $productId, int $locationId, float $qty, string $type, array $opt = []): array
    {
        if ($qty <= self::EPS) {
            throw new BusinessException('Jumlah stok keluar harus lebih dari nol.');
        }

        return DB::transaction(function () use ($productId, $locationId, $qty, $type, $opt) {
            $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
            $stockRow = $this->lockStockRow($productId, $locationId);
            $available = (float) $stockRow->qty;

            if ($available + self::EPS < $qty && ! $product->allow_negative_stock && empty($opt['allow_negative'])) {
                throw new BusinessException(sprintf(
                    'Stok "%s" tidak mencukupi. Tersedia %s, dibutuhkan %s.',
                    $product->name, qty($available), qty($qty)
                ));
            }

            $batchQuery = StockBatch::where('product_id', $productId)
                ->where('location_id', $locationId)
                ->where('qty_remaining', '>', 0);
            if (! empty($opt['batch_id'])) {
                $batchQuery->whereKey($opt['batch_id']);
            }
            // FEFO: tanggal kedaluwarsa terdekat dulu, batch tanpa expiry paling akhir, lalu FIFO.
            $batches = $batchQuery->orderByRaw('expiry_date IS NULL, expiry_date ASC, received_at ASC, id ASC')
                ->lockForUpdate()->get();

            $avgCost = (float) $product->average_cost;
            $remaining = $qty;
            $running = $available;
            $movements = [];

            foreach ($batches as $batch) {
                if ($remaining <= self::EPS) {
                    break;
                }
                $take = min($remaining, (float) $batch->qty_remaining);
                $batch->qty_remaining = round((float) $batch->qty_remaining - $take, 3);
                $batch->save();
                $after = round($running - $take, 3);
                $movements[] = $this->movement($product, $locationId, $batch->id, $type, -$take, $running, $after, $avgCost, $opt);
                $running = $after;
                $remaining = round($remaining - $take, 3);
            }

            if ($remaining > self::EPS) {
                if (! empty($opt['batch_id'])) {
                    throw new BusinessException('Sisa batch yang dipilih tidak mencukupi.');
                }
                // Hanya terjadi bila stok negatif diizinkan atau batch tidak sinkron (data lama).
                $after = round($running - $remaining, 3);
                $movements[] = $this->movement($product, $locationId, null, $type, -$remaining, $running, $after, $avgCost, $opt);
                $running = $after;
            }

            $stockRow->qty = $running;
            $stockRow->save();
            $product->stock = round((float) $product->stock - $qty, 3);
            $product->save();

            return ['movements' => $movements, 'cost' => round($avgCost * $qty, 4), 'unit_cost' => $avgCost];
        });
    }

    /**
     * Balikkan seluruh pengurangan stok milik sebuah referensi (mis. void penjualan).
     * Stok dikembalikan ke batch asalnya agar FEFO tetap akurat.
     * Idempoten: referensi yang sudah dibalik tidak dibalik dua kali.
     */
    public function reverseReference(string $referenceType, int $referenceId, string $newType, array $opt = []): int
    {
        return DB::transaction(function () use ($referenceType, $referenceId, $newType, $opt) {
            $alreadyReversed = StockMovement::where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)->where('type', $newType)->exists();
            if ($alreadyReversed) {
                throw new BusinessException('Pergerakan stok untuk dokumen ini sudah pernah dibalik.');
            }

            $outgoing = StockMovement::where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)->where('qty', '<', 0)
                ->orderBy('product_id')->get();

            foreach ($outgoing as $m) {
                $this->receive($m->product_id, $m->location_id, abs((float) $m->qty), $newType, array_merge($opt, [
                    'restore_batch_id' => $m->stock_batch_id,
                    'unit_cost' => (float) $m->unit_cost,
                    'reference_type' => $referenceType,
                    'reference_id' => $referenceId,
                ]));
            }

            return $outgoing->count();
        });
    }

    /** Stock opname: set stok fisik, selisih dibukukan sebagai pergerakan "opname". */
    public function setPhysical(int $productId, int $locationId, float $physical, array $opt = []): ?float
    {
        return DB::transaction(function () use ($productId, $locationId, $physical, $opt) {
            Product::whereKey($productId)->lockForUpdate()->firstOrFail();
            $system = (float) $this->lockStockRow($productId, $locationId)->qty;
            $diff = round($physical - $system, 3);
            if (abs($diff) <= self::EPS) {
                return 0.0;
            }
            if ($diff > 0) {
                $this->receive($productId, $locationId, $diff, 'opname', $opt);
            } else {
                $this->issue($productId, $locationId, abs($diff), 'opname', array_merge($opt, ['allow_negative' => true]));
            }

            return $diff;
        });
    }

    /** Transfer stok antar lokasi dengan mempertahankan nomor batch & tanggal kedaluwarsa. */
    public function transfer(int $productId, int $fromId, int $toId, float $qty, array $opt = []): void
    {
        if ($fromId === $toId) {
            throw new BusinessException('Lokasi asal dan tujuan tidak boleh sama.');
        }
        DB::transaction(function () use ($productId, $fromId, $toId, $qty, $opt) {
            $result = $this->issue($productId, $fromId, $qty, 'transfer_out', $opt);
            foreach ($result['movements'] as $m) {
                $batch = $m->stock_batch_id ? StockBatch::find($m->stock_batch_id) : null;
                $this->receive($productId, $toId, abs((float) $m->qty), 'transfer_in', array_merge($opt, [
                    'unit_cost' => $batch ? (float) $batch->unit_cost : (float) $m->unit_cost,
                    'batch_no' => $batch?->batch_no,
                    'expiry_date' => $batch?->expiry_date?->toDateString(),
                ]));
            }
        });
    }

    public function stockAt(int $productId, int $locationId): float
    {
        return (float) (ProductStock::where('product_id', $productId)->where('location_id', $locationId)->value('qty') ?? 0);
    }

    protected function lockStockRow(int $productId, int $locationId): ProductStock
    {
        DB::insert('INSERT IGNORE INTO product_stocks (product_id, location_id, qty, created_at, updated_at) VALUES (?, ?, 0, ?, ?)',
            [$productId, $locationId, now(), now()]);

        return ProductStock::where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->firstOrFail();
    }

    protected function movement(Product $product, int $locationId, ?int $batchId, string $type, float $qty, float $before, float $after, float $unitCost, array $opt): StockMovement
    {
        return StockMovement::create([
            'product_id' => $product->id,
            'location_id' => $locationId,
            'stock_batch_id' => $batchId,
            'type' => $type,
            'qty' => round($qty, 3),
            'stock_before' => round($before, 3),
            'stock_after' => round($after, 3),
            'unit_cost' => $unitCost,
            'reference_type' => $opt['reference_type'] ?? null,
            'reference_id' => $opt['reference_id'] ?? null,
            'reference_no' => $opt['reference_no'] ?? null,
            'notes' => isset($opt['notes']) ? mb_substr($opt['notes'], 0, 255) : null,
            'user_id' => $opt['user_id'] ?? auth()->id(),
            'created_at' => $opt['created_at'] ?? now(),
        ]);
    }

    protected function autoBatchNo(string $ref): string
    {
        return mb_substr($ref, 0, 40).'-'.now()->format('ymdHis');
    }
}
