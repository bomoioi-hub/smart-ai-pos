<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Unit;
use Illuminate\Http\Request;

class UnitController extends Controller
{
    public function index()
    {
        return redirect()->route('categories.index', ['tab' => 'units']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:50|unique:units,name', 'symbol' => 'required|string|max:15']);
        Unit::create($data + ['allow_decimal' => $request->boolean('allow_decimal')]);

        return redirect()->route('categories.index', ['tab' => 'units'])->with('success', 'Satuan ditambahkan.');
    }

    public function update(Request $request, Unit $unit)
    {
        $data = $request->validate(['name' => 'required|string|max:50|unique:units,name,'.$unit->id, 'symbol' => 'required|string|max:15']);
        $unit->update($data + ['allow_decimal' => $request->boolean('allow_decimal')]);

        return redirect()->route('categories.index', ['tab' => 'units'])->with('success', 'Satuan diperbarui.');
    }

    public function destroy(Unit $unit)
    {
        if (Product::withTrashed()->where('unit_id', $unit->id)->exists()) {
            return back()->with('error', 'Satuan masih dipakai produk.');
        }
        $unit->delete();

        return redirect()->route('categories.index', ['tab' => 'units'])->with('success', 'Satuan dihapus.');
    }
}
