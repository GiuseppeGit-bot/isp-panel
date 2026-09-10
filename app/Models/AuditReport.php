<?php

namespace App\Models;

use Database\Factories\AuditReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditReport extends Model
{
    /** @use HasFactory<AuditReportFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'status',
        'approved_at',
        'generated_at',
        'email_sent_at',
        'email_send_error',
        'received_at',
        'modules_run',
        'findings',
        'active_problems_count',
        'ssl_warning_count',
        'ssl_error_count',
        'spf_missing',
        'dmarc_missing',
        'dnsbl_listed_count',
        'html_path',
        'pdf_path',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'received_at' => 'datetime',
            'approved_at' => 'datetime',
            'modules_run' => 'array',
            'findings' => 'array',
            'spf_missing' => 'boolean',
            'dmarc_missing' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AuditReportItem::class);
    }
}
