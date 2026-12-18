<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBatch extends Model
{
    protected $table = 'stock_batches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'qty_initial' => 'decimal:3',
            'qty_remaining' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'expiry_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
