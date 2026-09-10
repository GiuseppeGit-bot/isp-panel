<?php

namespace App\Models;

use Database\Factories\DaneaSyncRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DaneaSyncRun extends Model
{
    /** @use HasFactory<DaneaSyncRunFactory> */
    use HasFactory;

    protected $fillable = [
        'status',
        'source_checksum',
        'received_count',
        'created_count',
        'updated_count',
        'excluded_count',
        'archived_count',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }
}
