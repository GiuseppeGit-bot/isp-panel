<?php

namespace App\Models;

use Database\Factories\InfrastructurePopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfrastructurePop extends Model
{
    /** @use HasFactory<InfrastructurePopFactory> */
    use HasFactory;

    protected $fillable = ['infrastructure_node_id', 'code', 'name', 'status', 'power_capacity_kw', 'notes'];

    public function node(): BelongsTo
    {
        return $this->belongsTo(InfrastructureNode::class, 'infrastructure_node_id');
    }

    public function racks(): HasMany
    {
        return $this->hasMany(InfrastructureRack::class);
    }

    public function uplinks(): HasMany
    {
        return $this->hasMany(InfrastructureUplink::class);
    }

    public function networkAccessServers(): HasMany
    {
        return $this->hasMany(NetworkAccessServer::class);
    }
}
