<?php

namespace App\Models;

use Database\Factories\MonitoringReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringReport extends Model
{
    /** @use HasFactory<MonitoringReportFactory> */
    use HasFactory;

    protected $fillable = [
        'customer_id', 'period_start', 'period_end', 'status', 'content', 'source_data', 'html', 'edited_at',
        'prepared_by', 'approved_by', 'sent_by', 'prepared_at', 'approved_at',
        'sent_at', 'locked_by', 'locked_until', 'scheduled_send_at', 'scheduled_send_format',
        'auto_send_authorized_by', 'auto_send_authorized_at', 'last_send_error', 'archive_error',
        // Scritti solo da UpdateMonthlyMonitoringReport (il Business
        // Insight è un documento generato automaticamente dal motore, non
        // esiste più un form di modifica manuale - separazione
        // dall'Editor Documentale, 10/09/2026), quindi non c'è bisogno di
        // escluderli da $fillable per "proteggerli": va fatto SOLO se
        // davvero non devono mai essere scrivibili in massa, e qui devono
        // esserlo - create()/update() dentro l'Action sono mass
        // assignment, un campo fuori da $fillable viene scartato in
        // silenzio, non salvato affatto (bug reale trovato testando
        // davvero).
        'pc_status_summary', 'security_summary', 'activity_summary', 'presence_summary', 'network_devices_summary',
        'security_scan_summary', 'device_uptime_summary',
        'raw_data_archive_path', 'raw_data_archived_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date', 'period_end' => 'date', 'content' => 'array', 'source_data' => 'array',
            'edited_at' => 'datetime', 'prepared_at' => 'datetime', 'approved_at' => 'datetime', 'sent_at' => 'datetime',
            'locked_until' => 'datetime', 'scheduled_send_at' => 'datetime', 'auto_send_authorized_at' => 'datetime',
            'pc_status_summary' => 'array',
            'security_summary' => 'array',
            'activity_summary' => 'array',
            'presence_summary' => 'array',
            'network_devices_summary' => 'array',
            'security_scan_summary' => 'array',
            'device_uptime_summary' => 'array',
            'raw_data_archived_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function autoSendAuthorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auto_send_authorized_by');
    }
}
