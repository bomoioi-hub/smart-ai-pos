<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Unit;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kategori & subkategori (satu tabel dengan parent_id). Layar juga menampilkan merek & satuan. */
class CategoryController extends Controller
{
    public function index()
    {
        return view('categories.index', [
            'categories' => Category::whereNull('parent_id')->withCount('products')->with(['children' => fn ($q) => $q->withCount(['products as sub_products_count' => fn ($p) => $p])])->orderBy('name')->get(),
            'brands' => Brand::withCount('products')->orderBy('name')->get(),
            'units' => Unit::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'parent_id' => 'nullable|exists:categories,id',
            'code' => 'required|alpha_dash|max:20|unique:categories,code', 'description' => 'nullable|string|max:255',
        ]);
        abort_if($data['parent_id'] && Category::find($data['parent_id'])->parent_id, 422, 'Subkategori hanya satu tingkat.');
        $c = Category::create($data);
        AuditLogger::log('create', 'category', "Menambah kategori {$c->name}", $c);

        return back()->with('success', 'Kategori ditambahkan.');
    }

    public function update(Request $request, Category $category)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('categories')->ignore($category->id)],
            'is_active' => 'nullable|boolean']);
        $category->update($data + ['is_active' => $request->boolean('is_active', true)]);

        return back()->with('success', 'Kategori diperbarui.');
    }

    public function destroy(Category $category)
    {
        if ($category->products()->exists() || \App\Models\Product::where('subcategory_id', $category->id)->exists() || $category->children()->exists()) {
            return back()->with('error', 'Kategori masih dipakai produk/subkategori sehingga tidak dapat dihapus. Nonaktifkan saja.');
        }
        $category->delete();

        return back()->with('success', 'Kategori dihapus.');
    }
}
