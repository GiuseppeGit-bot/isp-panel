<?php

namespace App\Models;

use Database\Factories\AnalyticsSnapshotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnalyticsSnapshot extends Model
{
    /** @use HasFactory<AnalyticsSnapshotFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id', 'period_start', 'metrics', 'source', 'engine_version',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'metrics' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
