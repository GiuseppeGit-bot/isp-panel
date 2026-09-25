<?php

namespace App\Models;

use Database\Factories\InfrastructureRackFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfrastructureRack extends Model
{
    /** @use HasFactory<InfrastructureRackFactory> */
    use HasFactory;

    protected $fillable = ['infrastructure_pop_id', 'name', 'units_total', 'units_used', 'status', 'notes'];

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infrastructure_pop_id');
    }
}
