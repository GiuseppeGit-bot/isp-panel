<?php

namespace App\Models;

use Database\Factories\InfrastructureNodeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InfrastructureNode extends Model
{
    /** @use HasFactory<InfrastructureNodeFactory> */
    use HasFactory;

    protected $fillable = ['code', 'name', 'address', 'city', 'latitude', 'longitude', 'status', 'notes'];

    public function ports(): HasMany
    {
        return $this->hasMany(InfrastructureNodePort::class);
    }

    public function pops(): HasMany
    {
        return $this->hasMany(InfrastructurePop::class);
    }
}
