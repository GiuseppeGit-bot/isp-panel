<?php

namespace App\Models;

use Database\Factories\ProvisioningStatusHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProvisioningStatusHistory extends Model
{
    /** @use HasFactory<ProvisioningStatusHistoryFactory> */
    use HasFactory;

    protected $fillable = [
        'site_assignment_id',
        'from_status',
        'to_status',
        'note',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    public function siteAssignment(): BelongsTo
    {
        return $this->belongsTo(SiteAssignment::class);
    }
}
