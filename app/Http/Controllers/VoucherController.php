<?php

namespace App\Http\Controllers;

use App\Models\Voucher;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VoucherController extends Controller
{
    public function index()
    {
        return redirect()->route('promotions.index', ['tab' => 'vouchers']);
    }

    public function store(Request $request)
    {
        $v = Voucher::create($this->validated($request));
        AuditLogger::log('create', 'promotion', "Membuat voucher {$v->code}", $v);

        return redirect()->route('promotions.index', ['tab' => 'vouchers'])->with('success', 'Voucher dibuat.');
    }

    public function update(Request $request, Voucher $voucher)
    {
        $voucher->update($this->validated($request, $voucher));

        return redirect()->route('promotions.index', ['tab' => 'vouchers'])->with('success', 'Voucher diperbarui.');
    }

    public function destroy(Voucher $voucher)
    {
        if ($voucher->used > 0) {
            $voucher->update(['is_active' => false]);

            return back()->with('success', 'Voucher sudah dipakai, jadi dinonaktifkan.');
        }
        $voucher->delete();

        return back()->with('success', 'Voucher dihapus.');
    }

    protected function validated(Request $request, ?Voucher $v = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:30', Rule::unique('vouchers')->ignore($v?->id)], 'name' => 'required|string|max:150',
            'type' => 'required|in:percent,fixed', 'value' => 'required|numeric|min:1', 'min_purchase' => 'required|numeric|min:0',
            'max_discount' => 'nullable|numeric|min:1', 'quota' => 'nullable|integer|min:1', 'starts_at' => 'required|date', 'ends_at' => 'required|date|after:starts_at',
        ]);
        $data['code'] = strtoupper($data['code']);

        return $data + ['is_active' => $request->boolean('is_active')];
    }
}
