<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\CashMovement;
use App\Models\CashShift;
use App\Models\Expense;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pembukaan kasir, kas masuk/keluar, dan penutupan kasir dengan
 * rekonsiliasi saldo sistem terhadap uang fisik di laci.
 */
class ShiftService
{
    public function current(User $user): ?CashShift
    {
        return CashShift::where('user_id', $user->id)->where('status', 'open')->first();
    }

    public function open(User $user, float $openingBalance, string $register, ?string $notes = null): CashShift
    {
        return DB::transaction(function () use ($user, $openingBalance, $register, $notes) {
            // Kunci baris user agar dua tab tidak membuka dua shift sekaligus.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->current($user)) {
                throw new BusinessException('Anda masih memiliki kas yang terbuka.');
            }
            if ($openingBalance < 0) {
                throw new BusinessException('Modal awal tidak boleh negatif.');
            }
            $shift = CashShift::create([
                'code' => DocumentNumber::next('SHF'),
                'user_id' => $user->id,
                'register_name' => $register ?: 'Kasir 1',
                'opened_at' => now(),
                'opening_balance' => $openingBalance,
                'status' => 'open',
                'notes' => $notes,
            ]);
            AuditLogger::log('open', 'shift', "Buka kas {$shift->code} modal ".rupiah($openingBalance), $shift);

            return $shift;
        });
    }

    public function addMovement(CashShift $shift, string $type, float $amount, string $reason, User $user, ?string $expenseCategory = null): CashMovement
    {
        if ($shift->status !== 'open') {
            throw new BusinessException('Kas sudah ditutup.');
        }
        if ($amount <= 0) {
            throw new BusinessException('Nominal harus lebih dari nol.');
        }

        return DB::transaction(function () use ($shift, $type, $amount, $reason, $user, $expenseCategory) {
            if ($type === 'out') {
                $summary = $this->summary($shift);
                if ($amount > $summary['expected_cash'] + 0.0001) {
                    throw new BusinessException('Kas keluar melebihi saldo tunai di laci ('.rupiah($summary['expected_cash']).').');
                }
            }
            $movement = CashMovement::create([
                'cash_shift_id' => $shift->id, 'type' => $type, 'amount' => $amount, 'reason' => $reason, 'user_id' => $user->id,
            ]);
            if ($type === 'out' && $expenseCategory) {
                Expense::create([
                    'expense_no' => DocumentNumber::next('EXP'), 'date' => now()->toDateString(), 'category' => $expenseCategory,
                    'amount' => $amount, 'description' => $reason, 'cash_movement_id' => $movement->id, 'user_id' => $user->id,
                ]);
            }
            AuditLogger::log('cash_'.$type, 'shift', ($type === 'in' ? 'Kas masuk ' : 'Kas keluar ').rupiah($amount)." — {$reason}", $shift);

            return $movement;
        });
    }

    /** @return array<string, mixed> */
    public function summary(CashShift $shift): array
    {
        $validSales = fn ($q) => $q->where('cash_shift_id', $shift->id)->where('status', '!=', 'voided');

        $byMethod = SalePayment::whereHas('sale', $validSales)
            ->selectRaw('method, SUM(amount) as total')->groupBy('method')->pluck('total', 'method')
            ->map(fn ($v) => (float) $v)->all();
        $change = (float) DB::table('sales')->where('cash_shift_id', $shift->id)->where('status', '!=', 'voided')->sum('change_amount');
        $salesTotal = (float) DB::table('sales')->where('cash_shift_id', $shift->id)->where('status', '!=', 'voided')->sum('total');
        $trxCount = DB::table('sales')->where('cash_shift_id', $shift->id)->where('status', '!=', 'voided')->count();
        $voidCount = DB::table('sales')->where('cash_shift_id', $shift->id)->where('status', 'voided')->count();
        $cashIn = (float) CashMovement::where('cash_shift_id', $shift->id)->where('type', 'in')->sum('amount');
        $cashOut = (float) CashMovement::where('cash_shift_id', $shift->id)->where('type', 'out')->sum('amount');
        $cashRefund = (float) SaleReturn::where('cash_shift_id', $shift->id)->where('refund_method', 'cash')->sum('refund_amount');

        $cashSales = ($byMethod['cash'] ?? 0) - $change;
        $expected = (float) $shift->opening_balance + $cashSales + $cashIn - $cashOut - $cashRefund;

        return [
            'opening_balance' => (float) $shift->opening_balance,
            'sales_total' => $salesTotal,
            'transactions' => $trxCount,
            'voided' => $voidCount,
            'payments' => $byMethod,
            'cash_sales' => $cashSales,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'cash_refund' => $cashRefund,
            'expected_cash' => round($expected, 2),
        ];
    }

    public function close(CashShift $shift, float $actualCash, User $user, ?string $notes = null): CashShift
    {
        return DB::transaction(function () use ($shift, $actualCash, $user, $notes) {
            $shift = CashShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw new BusinessException('Kas sudah ditutup.');
            }
            $summary = $this->summary($shift);
            $shift->update([
                'closed_at' => now(),
                'expected_cash' => $summary['expected_cash'],
                'actual_cash' => $actualCash,
                'difference' => round($actualCash - $summary['expected_cash'], 2),
                'closing_summary' => $summary,
                'status' => 'closed',
                'closed_by' => $user->id,
                'notes' => trim(($shift->notes ? $shift->notes."\n" : '').($notes ?? '')) ?: null,
            ]);
            AuditLogger::log('close', 'shift', "Tutup kas {$shift->code}: sistem ".rupiah($summary['expected_cash']).', fisik '.rupiah($actualCash).', selisih '.rupiah($shift->difference), $shift);

            return $shift;
        });
    }
}
