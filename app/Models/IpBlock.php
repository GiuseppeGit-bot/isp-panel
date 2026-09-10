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

    protected $fillable = ['name', 'cidr', 'type', 'description'];

    public function subnets(): HasMany
    {
        return $this->hasMany(IpSubnet::class);
    }
}
