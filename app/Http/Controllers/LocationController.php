<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LocationController extends Controller
{
    public function index()
    {
        $locations = Location::orderBy('id')->get()->map(function ($l) {
            $l->stock_value = (float) DB::table('product_stocks')->join('products', 'products.id', '=', 'product_stocks.product_id')
                ->where('location_id', $l->id)->where('product_stocks.qty', '>', 0)->selectRaw('SUM(product_stocks.qty * products.average_cost) v')->value('v');
            $l->sku = DB::table('product_stocks')->where('location_id', $l->id)->where('qty', '>', 0)->count();

            return $l;
        });

        return view('locations.index', compact('locations'));
    }

    public function store(Request $request)
    {
        $loc = Location::create($this->validated($request));
        $this->ensureSingleSalesLocation($loc);
        AuditLogger::log('create', 'location', "Menambah lokasi {$loc->name}", $loc);

        return back()->with('success', 'Lokasi ditambahkan.');
    }

    public function update(Request $request, Location $location)
    {
        $location->update($this->validated($request, $location));
        $this->ensureSingleSalesLocation($location);
        AuditLogger::log('update', 'location', "Mengubah lokasi {$location->name}", $location);

        return back()->with('success', 'Lokasi diperbarui.');
    }

    protected function validated(Request $request, ?Location $loc = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('locations')->ignore($loc?->id)],
            'name' => 'required|string|max:100', 'type' => 'required|in:store,warehouse',
        ]);

        return $data + ['is_sales_location' => $request->boolean('is_sales_location'), 'is_active' => $request->boolean('is_active', true)];
    }

    /** Hanya satu lokasi yang dipotong oleh transaksi kasir. */
    protected function ensureSingleSalesLocation(Location $loc): void
    {
        if ($loc->is_sales_location) {
            Location::where('id', '!=', $loc->id)->update(['is_sales_location' => false]);
        } elseif (! Location::where('is_sales_location', true)->exists()) {
            $loc->update(['is_sales_location' => true]);
        }
    }
}
