<?php

namespace App\Models;

use Database\Factories\FreeRadiusServerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FreeRadiusServer extends Model
{
    /** @use HasFactory<FreeRadiusServerFactory> */
    use HasFactory;

    protected $table = 'freeradius_servers';

    protected $fillable = [
        'name',
        'enabled',
        'host',
        'port',
        'database',
        'username',
        'password',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'port' => 'integer',
            'password' => 'encrypted',
        ];
    }
}
