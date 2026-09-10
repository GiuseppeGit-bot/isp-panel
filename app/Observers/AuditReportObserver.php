<?php

namespace App\Observers;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\AuditReport;

/**
 * Aggiorna il report mensile quando il bot Python registra un nuovo
 * audit. Non genera più un SystemAlert "Problemi Zabbix rilevati" -
 * richiesto esplicitamente dall'utente: troppi problemi Zabbix minori
 * generavano continuamente alert poco utili. I problemi restano comunque
 * visibili nel report mensile e nella scheda cliente, solo senza
 * notifica/alert separato.
 */
class AuditReportObserver
{
    public function __construct(private UpdateMonthlyMonitoringReport $updateMonthlyReport) {}

    public function created(AuditReport $report): void
    {
        $report->loadMissing('customer');
        $this->updateMonthlyReport->execute($report->customer, $report);
    }
}
