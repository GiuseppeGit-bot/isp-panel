<?php

namespace App\Models;

use Database\Factories\NetworkAccessServerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkAccessServer extends Model
{
    /** @use HasFactory<NetworkAccessServerFactory> */
    use HasFactory;

    protected $fillable = ['infrastructure_pop_id', 'freeradius_server_id', 'name', 'hostname', 'management_ip', 'status', 'notes'];

    public function pop(): BelongsTo
    {
        return $this->belongsTo(InfrastructurePop::class, 'infrastructure_pop_id');
    }

    public function freeRadiusServer(): BelongsTo
    {
        return $this->belongsTo(FreeRadiusServer::class);
    }
}
