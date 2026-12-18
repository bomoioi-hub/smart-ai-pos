<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiForecast extends Model
{
    protected $table = 'ai_forecasts';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'forecast_date' => 'date',
            'generated_at' => 'datetime',
            'predicted_qty' => 'decimal:3',
            'lower_qty' => 'decimal:3',
            'upper_qty' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
