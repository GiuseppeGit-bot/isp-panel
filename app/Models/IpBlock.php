<?php

namespace App\Models;

use Database\Factories\IpBlockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpBlock extends Model
{
    /** @use HasFactory<IpBlockFactory> */
    use HasFactory;

    public const SOURCE_TYPES = ['provider' => 'Fornitore', 'ripe' => 'RIPE / proprio', 'cgnat' => 'CGNAT', 'private' => 'Privato', 'other' => 'Altro'];

    protected $fillable = ['name', 'cidr', 'type', 'description', 'source_type', 'source_name', 'announcer', 'access_kit', 'status'];

    public function subnets(): HasMany
    {
        return $this->hasMany(IpSubnet::class);
    }
}
