<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Perhitungan keuangan yang dipakai bersama oleh dashboard & laporan,
 * agar angka di semua layar selalu sama.
 *
 *  Penjualan bersih  = total transaksi (non-void) − PPN (bila harga termasuk pajak)
 *  Retur bersih      = refund − PPN di dalamnya
 *  HPP               = HPP terjual − HPP barang yang diretur
 *  Laba kotor        = penjualan bersih − retur bersih − HPP
 */
class FinanceCalculator
{
    public function summary(string $from, string $to, ?int $userId = null): array
    {
        $sales = DB::table('sales')->where('status', '!=', 'voided')->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']);
        if ($userId) {
            $sales->where('user_id', $userId);
        }
        $s = (clone $sales)->selectRaw('COUNT(*) trx, COALESCE(SUM(subtotal),0) gross, COALESCE(SUM(item_discount + promo_discount + transaction_discount + voucher_discount + points_discount),0) discounts,
            COALESCE(SUM(tax_amount),0) tax, COALESCE(SUM(total),0) total, COALESCE(SUM(cost_total),0) cost')->first();

        $ret = DB::table('sale_returns')->join('sale_return_items as ri', 'ri.sale_return_id', '=', 'sale_returns.id')
            ->join('sale_items as si', 'si.id', '=', 'ri.sale_item_id')
            ->whereBetween('sale_returns.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw('COALESCE(SUM(ri.refund_amount),0) refund, COALESCE(SUM(ri.qty * si.unit_cost),0) cost')->first();

        // Total transaksi selalu sudah memuat PPN (inklusif maupun eksklusif), jadi penjualan bersih = total − PPN.
        $rate = setting('tax_enabled') == '1' ? (float) setting('tax_rate', 0) : 0;
        $refundTax = $rate > 0 ? (float) $ret->refund * $rate / (100 + $rate) : 0;
        $netSales = (float) $s->total - (float) $s->tax;
        $netReturns = (float) $ret->refund - $refundTax;
        $cogs = (float) $s->cost - (float) $ret->cost;
        $expenses = (float) DB::table('expenses')->whereBetween('date', [$from, $to])->sum('amount');

        return [
            'transactions' => (int) $s->trx,
            'gross_sales' => (float) $s->gross,
            'discounts' => (float) $s->discounts,
            'tax' => (float) $s->tax - $refundTax,
            'total_collected' => (float) $s->total,
            'net_sales' => $netSales,
            'returns' => $netReturns,
            'refund_total' => (float) $ret->refund,
            'revenue' => $netSales - $netReturns,
            'cogs' => $cogs,
            'gross_profit' => $netSales - $netReturns - $cogs,
            'gross_margin' => ($netSales - $netReturns) > 0 ? ($netSales - $netReturns - $cogs) / ($netSales - $netReturns) * 100 : 0,
            'expenses' => $expenses,
            'operating_profit' => $netSales - $netReturns - $cogs - $expenses,
            'avg_ticket' => $s->trx ? (float) $s->total / $s->trx : 0,
        ];
    }
}
