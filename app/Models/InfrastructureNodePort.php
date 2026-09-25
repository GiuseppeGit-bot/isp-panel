<?php

namespace App\Models;

use Database\Factories\InfrastructureNodePortFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureNodePort extends Model
{
    /** @use HasFactory<InfrastructureNodePortFactory> */
    use HasFactory;

    public const TYPES = ['ethernet', 'sfp', 'sfp_plus', 'qsfp', 'radio'];

    protected $fillable = ['infrastructure_node_id', 'name', 'port_type', 'speed_mbps', 'status', 'description'];

    public function node(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'infrastructure_node_id');
    }

    public function isOccupied(): bool
    {
        return InfrastructureLink::query()
            ->where('source_port_id', $this->id)
            ->orWhere('destination_port_id', $this->id)
            ->exists();
    }
}
