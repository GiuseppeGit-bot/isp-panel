<?php

namespace App\Models;

use Database\Factories\InfrastructureLinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureLink extends Model
{
    /** @use HasFactory<InfrastructureLinkFactory> */
    use HasFactory;

    protected $fillable = ['source_pop_id', 'destination_pop_id', 'source_port_id', 'destination_port_id', 'name', 'medium', 'capacity_mbps', 'status', 'notes'];

    public function sourcePop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'source_pop_id');
    }

    public function destinationPop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'destination_pop_id');
    }

    public function sourcePort(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNodePort::class, 'source_port_id');
    }

    public function destinationPort(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNodePort::class, 'destination_port_id');
    }
}
