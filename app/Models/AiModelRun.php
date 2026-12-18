<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModelRun extends Model
{
    protected $table = 'ai_model_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'test_actual' => 'array',
            'test_predicted' => 'array',
            'train_start' => 'date',
            'train_end' => 'date',
            'test_start' => 'date',
            'test_end' => 'date',
            'is_selected' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AiJob::class, 'ai_job_id');
    }
}
