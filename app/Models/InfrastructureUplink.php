<?php

namespace App\Models;

use Database\Factories\InfrastructureUplinkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureUplink extends Model
{
    /** @use HasFactory<InfrastructureUplinkFactory> */
    use HasFactory;

    protected $fillable = ['infrastructure_pop_id', 'provider', 'reference', 'capacity_mbps', 'handoff_type', 'status', 'notes'];

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infrastructure_pop_id');
    }
}
