<?php

namespace App\Models;

use Database\Factories\SiteAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SiteAssignment extends Model
{
    /** @use HasFactory<SiteAssignmentFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_site_id',
        'service_type',
        'label',
        'status',
        'activated_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(CustomerSite::class, 'customer_site_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ProvisioningStatusHistory::class)->orderBy('changed_at');
    }
}
