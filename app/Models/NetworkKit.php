<?php

namespace App\Models;

use Database\Factories\NetworkKitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NetworkKit extends Model
{
    /** @use HasFactory<NetworkKitFactory> */
    use HasFactory;

    protected $fillable = ['provider', 'code', 'name', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function subnets(): HasMany
    {
        return $this->hasMany(IpSubnet::class);
    }
}
