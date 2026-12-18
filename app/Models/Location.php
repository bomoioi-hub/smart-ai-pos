<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $table = 'locations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_sales_location' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
