<?php

namespace App\Models;

use Database\Factories\IpSubnetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpSubnet extends Model
{
    /** @use HasFactory<IpSubnetFactory> */
    use HasFactory;

    protected $fillable = ['ip_block_id', 'network_kit_id', 'network_access_server_id', 'cidr', 'gateway', 'vlan_id', 'description'];

    public function block(): BelongsTo
    {
        return $this->belongsTo(IpBlock::class, 'ip_block_id');
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(NetworkKit::class, 'network_kit_id');
    }

    public function networkAccessServer(): BelongsTo
    {
        return $this->belongsTo(NetworkAccessServer::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(IpAddress::class);
    }
}
