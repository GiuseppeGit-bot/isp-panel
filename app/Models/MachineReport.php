<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'relay_uuid',
        'customer_id',
        'machine_id',
        'report_type',
        'status',
        'payload',
        'pdf_path',
        'summary',
        'severity',
        'generated_at',
        'relay_received_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'summary' => 'array',
        'generated_at' => 'datetime',
        'relay_received_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }
}
