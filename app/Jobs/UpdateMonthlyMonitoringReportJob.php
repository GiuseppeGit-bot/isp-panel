<?php

namespace App\Jobs;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\Customer;
use App\Models\MachineReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

/**
 * Ricalcola/aggiorna il Business Insight mensile del cliente in
 * background - non deve mai far aspettare (né far fallire)
 * MachineReportObserver::created(), che scatta sincrono dentro
 * PullRelayReports::storeReport() e da cui dipende quanto in fretta un
 * report viene confermato al proxy relay (vedi il commento esteso in
 * MachineReportObserver).
 *
 * UpdateMonthlyMonitoringReport::execute() può chiamare Zabbix con una
 * richiesta HTTP per ogni host del gruppo della sede (fino a 15 secondi
 * di timeout ciascuna) - bloccare qui invece che nel flusso di
 * scaricamento report è esattamente il punto di questo job.
 *
 * ID invece dei model interi (come SyncCustomerToZammadJob): un job
 * serializzato che aspetta in coda deve rileggere i dati freschi al
 * momento in cui gira davvero, non portarsi dietro uno stato del
 * customer/report potenzialmente già superato.
 */
class UpdateMonthlyMonitoringReportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $customerId, public int $machineReportId) {}

    /**
     * BUG REALE trovato il 14/09/2026: l'helper `dispatch()` globale
     * restituisce un `PendingDispatch`, che spedisce il job sul serio
     * solo nel proprio `__destruct()` - non subito. Chiamato da dentro
     * un callback già differito da ShouldHandleEventsAfterCommit
     * (MachineReportObserver::created(), sotto RefreshDatabase nei
     * test), quel `PendingDispatch` non veniva mai distrutto in tempo:
     * `created()` scattava, `dispatch()` veniva chiamato, ma
     * `handle()` del job non partiva mai (verificato con log di debug
     * mirati - nessuna eccezione, il job spariva silenziosamente).
     * Chiamare il Dispatcher direttamente invece di passare da
     * `PendingDispatch` spedisce il job subito, senza dipendere da
     * quando il garbage collector di PHP decide di intervenire.
     */
    public static function dispatch(Customer $customer, MachineReport $report): void
    {
        Bus::dispatch(new self($customer->id, $report->id));
    }

    public function handle(UpdateMonthlyMonitoringReport $updateMonthlyReport): void
    {
        ini_set('memory_limit', '1024M');
        ini_set('max_execution_time', '0');

        $customer = Customer::find($this->customerId);
        $report = MachineReport::find($this->machineReportId);

        if (! $customer || ! $report) {
            return;
        }

        $updateMonthlyReport->execute($customer, $report);
    }
}
