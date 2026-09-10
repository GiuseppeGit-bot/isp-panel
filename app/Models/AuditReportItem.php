<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Residuo della vecchia pipeline di revisione/approvazione di AuditReport,
 * sostituita dal report mensile unificato (MonitoringReport - vedi
 * UpdateMonthlyMonitoringReport, che piega i numeri di un AuditReport nel
 * suo grafico di sicurezza fisso senza passare da qui). Nessun codice
 * scrive più righe qui: il model e la tabella restano solo per non
 * perdere eventuali dati storici già presenti.
 */
class AuditReportItem extends Model
{
    /**
     * Le 4 "sezioni" curabili di un report Audit - 'zabbix_problem' non
     * compare qui perché seguiva sempre il suo 'zabbix_host'.
     *
     * @var array<int, string>
     */
    public const CATEGORIES = ['zabbix_host', 'ssl', 'dns', 'ip'];

    protected $fillable = [
        'audit_report_id',
        'category',
        'item_key',
        'parent_key',
        'label',
        'detail',
        'included',
    ];

    protected function casts(): array
    {
        return [
            'included' => 'boolean',
        ];
    }

    public function auditReport(): BelongsTo
    {
        return $this->belongsTo(AuditReport::class);
    }
}
