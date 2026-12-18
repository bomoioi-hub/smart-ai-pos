<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $table = 'units';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allow_decimal' => 'boolean',
        ];
    }
}
