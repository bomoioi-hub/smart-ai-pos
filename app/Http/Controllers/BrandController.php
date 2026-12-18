<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use Illuminate\Http\Request;

class BrandController extends Controller
{
    public function index()
    {
        return redirect()->route('categories.index', ['tab' => 'brands']);
    }

    public function store(Request $request)
    {
        Brand::create($request->validate(['name' => 'required|string|max:100|unique:brands,name']));

        return redirect()->route('categories.index', ['tab' => 'brands'])->with('success', 'Merek ditambahkan.');
    }

    public function update(Request $request, Brand $brand)
    {
        $brand->update($request->validate(['name' => 'required|string|max:100|unique:brands,name,'.$brand->id]));

        return redirect()->route('categories.index', ['tab' => 'brands'])->with('success', 'Merek diperbarui.');
    }

    public function destroy(Brand $brand)
    {
        if ($brand->products()->exists()) {
            return back()->with('error', 'Merek masih dipakai produk.');
        }
        $brand->delete();

        return redirect()->route('categories.index', ['tab' => 'brands'])->with('success', 'Merek dihapus.');
    }
}
