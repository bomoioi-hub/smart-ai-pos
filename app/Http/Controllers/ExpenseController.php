<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Services\AuditLogger;
use App\Services\DocumentNumber;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $from = $request->from ?: now()->startOfMonth()->toDateString();
        $to = $request->to ?: now()->toDateString();
        $q = Expense::with('user')->whereBetween('date', [$from, $to])->when($request->category, fn ($w, $c) => $w->where('category', $c));

        return view('expenses.index', ['expenses' => (clone $q)->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString(),
            'total' => (float) $q->sum('amount'), 'from' => $from, 'to' => $to, 'categories' => Expense::distinct()->orderBy('category')->pluck('category')]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['date' => 'required|date|before_or_equal:today', 'category' => 'required|string|max:80', 'amount' => 'required|numeric|min:1', 'description' => 'required|string|max:255']);
        $e = Expense::create($data + ['expense_no' => DocumentNumber::next('EXP'), 'user_id' => $request->user()->id]);
        AuditLogger::log('create', 'expense', "Mencatat pengeluaran {$e->expense_no} ".rupiah($e->amount)." ({$e->category})", $e);

        return back()->with('success', 'Pengeluaran dicatat.');
    }

    public function destroy(Expense $expense)
    {
        if ($expense->cash_movement_id) {
            return back()->with('error', 'Pengeluaran dari kas kasir tidak dapat dihapus di sini.');
        }
        AuditLogger::log('delete', 'expense', "Menghapus pengeluaran {$expense->expense_no} ".rupiah($expense->amount), $expense);
        $expense->delete();

        return back()->with('success', 'Pengeluaran dihapus.');
    }
}
