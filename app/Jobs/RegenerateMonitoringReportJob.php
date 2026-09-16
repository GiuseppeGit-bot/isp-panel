<?php

namespace App\Jobs;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\MonitoringReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * "Rigenera dai dati più recenti" (pulsante manuale, MonitoringReportsController::
 * regenerate()) spostato in coda (16/09/2026, richiesto esplicitamente): la
 * rigenerazione può superare i 10 minuti su un cliente con storico pesante
 * (verificato per davvero: 504 anche con 600s di timeout su entrambi i layer
 * nginx) - tenere il browser in attesa di una risposta HTTP non è mai la
 * soluzione giusta per un lavoro così lungo, il timeout andrebbe sempre
 * rincorso all'infinito. Il pulsante ora accoda subito e torna, il cliente
 * vede un banner "in corso" sulla pagina del report finché isRegenerating()
 * non torna false.
 */
class RegenerateMonitoringReportJob implements ShouldQueue
{
    use Queueable;

    /**
     * Più larga del default del worker (--timeout=300 in docker-compose,
     * vedi wifire_relay_queue_worker) - una property $timeout sul job
     * stesso prevale su quella globale del worker (documentato Laravel),
     * niente bisogno di toccare la configurazione del container per
     * questo singolo job. 20 minuti: ampio margine, non un numero
     * indovinato - stesso principio già usato per i timeout nginx.
     */
    public int $timeout = 1200;

    public function __construct(public int $monitoringReportId) {}

    /**
     * Chiave di cache usata da MonitoringReport::isRegenerating() per
     * mostrare il banner "in corso" - impostata PRIMA di accodare (vedi
     * MonitoringReportsController::regenerate()), tolta qui sia in caso di
     * successo sia di fallimento (finally), mai lasciata "appesa" per
     * sempre se il job fallisce con un'eccezione.
     */
    public static function cacheKey(int $monitoringReportId): string
    {
        return "monitoring-report-regenerating:{$monitoringReportId}";
    }

    public function handle(UpdateMonthlyMonitoringReport $regenerateReport): void
    {
        ini_set('memory_limit', '1G');

        try {
            $report = MonitoringReport::find($this->monitoringReportId);
            if ($report === null) {
                return;
            }

            $regenerateReport->regenerate($report);
        } finally {
            Cache::forget(self::cacheKey($this->monitoringReportId));
        }
    }
}
