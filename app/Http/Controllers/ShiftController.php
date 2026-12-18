<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Services\ShiftService;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function __construct(protected ShiftService $shifts)
    {
    }

    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->hasPermission('shift.manage', 'shift.view_all'), 403);
        $shifts = CashShift::with('user')->when(! $u->hasPermission('shift.view_all'), fn ($q) => $q->where('user_id', $u->id))
            ->when($request->from, fn ($q, $v) => $q->where('opened_at', '>=', $v.' 00:00:00'))
            ->when($request->to, fn ($q, $v) => $q->where('opened_at', '<=', $v.' 23:59:59'))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('id')->paginate(25)->withQueryString();

        return view('shifts.index', ['shifts' => $shifts, 'current' => $this->shifts->current($u)]);
    }

    /** Potongan HTML untuk modal kas di layar kasir. */
    public function current(Request $request)
    {
        $shift = $this->shifts->current($request->user());
        abort_unless($shift, 404, 'Tidak ada kas terbuka.');

        return view('shifts.current', ['shift' => $shift->load('movements.user'), 'summary' => $this->shifts->summary($shift)]);
    }

    public function open(Request $request)
    {
        $data = $request->validate(['opening_balance' => 'required|numeric|min:0|max:100000000', 'register_name' => 'required|string|max:50', 'notes' => 'nullable|string|max:255']);
        $this->shifts->open($request->user(), (float) $data['opening_balance'], $data['register_name'], $data['notes'] ?? null);

        return redirect()->route('pos.index')->with('success', 'Kas dibuka. Selamat bertugas!');
    }

    public function movement(Request $request, CashShift $shift)
    {
        abort_unless($shift->user_id === $request->user()->id, 403);
        $data = $request->validate(['type' => 'required|in:in,out', 'amount' => 'required|numeric|min:1', 'reason' => 'required|string|max:255', 'expense_category' => 'nullable|string|max:80']);
        $this->shifts->addMovement($shift, $data['type'], (float) $data['amount'], $data['reason'], $request->user(), $data['type'] === 'out' ? ($data['expense_category'] ?? null) : null);

        return $request->expectsJson() ? response()->json(['message' => 'Kas dicatat.']) : back()->with('success', 'Kas dicatat.');
    }

    public function close(Request $request, CashShift $shift)
    {
        abort_unless($shift->user_id === $request->user()->id || $request->user()->hasPermission('shift.view_all'), 403);
        $data = $request->validate(['actual_cash' => 'required|numeric|min:0', 'notes' => 'nullable|string|max:500']);
        $shift = $this->shifts->close($shift, (float) $data['actual_cash'], $request->user(), $data['notes'] ?? null);

        return redirect()->route('shifts.show', $shift)->with('success', 'Kasir ditutup. Selisih: '.rupiah($shift->difference));
    }

    public function show(Request $request, CashShift $shift)
    {
        $this->authorizeView($request, $shift);

        return view('shifts.show', ['shift' => $shift->load('user', 'closer', 'movements.user'), 'summary' => $shift->status === 'closed' ? $shift->closing_summary : $this->shifts->summary($shift)]);
    }

    public function print(Request $request, CashShift $shift)
    {
        $this->authorizeView($request, $shift);

        return view('shifts.print', ['shift' => $shift->load('user', 'movements'), 'summary' => $shift->status === 'closed' ? $shift->closing_summary : $this->shifts->summary($shift)]);
    }

    protected function authorizeView(Request $request, CashShift $shift): void
    {
        abort_unless($shift->user_id === $request->user()->id || $request->user()->hasPermission('shift.view_all'), 403);
    }
}
