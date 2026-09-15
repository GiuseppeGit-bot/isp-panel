<?php

namespace App\Jobs;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\Customer;
use App\Models\MachineReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;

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

    /**
     * Debug mirato "risoluzione definitiva timeout" (15/09/2026, richiesto
     * esplicitamente): UpdateMonthlyMonitoringReport::execute() rilegge
     * SEMPRE tutti i dati del cliente/periodo (query JSON_EXTRACT su ogni
     * MachineReport del mese, per sessioni/eventi) - mai solo l'ultimo
     * report arrivato. Con un cliente che manda report molto più spesso
     * del previsto (bug di frequenza lato bot, sotto indagine separata:
     * 300+ report/giorno per macchina invece degli ~8 attesi ogni 3 ore),
     * questo ricalcolo pesante ripartiva da capo più volte al minuto,
     * finendo spesso oltre il timeout della coda (osservato in produzione:
     * 4 job fabbriti con TimeoutExceededException in poche ore). Non è
     * un problema di dato perso - il MachineReport resta comunque salvato
     * subito, sempre, indipendentemente da questo - solo di quante volte
     * si rifà un calcolo che rilegge comunque tutto da capo ogni volta.
     */
    private const DEBOUNCE_SECONDS = 300;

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
     *
     * Debounce per cliente (15/09/2026, vedi DEBOUNCE_SECONDS): il primo
     * report di una "raffica" per questo cliente accoda il ricalcolo
     * SUBITO, come sempre; ogni report successivo entro la finestra non
     * ne accoda un altro identico (Cache::add() su $activeKey fallisce,
     * "già in corso/appena fatto per questo cliente") - ma il PRIMO di
     * quei report "assorbiti" accoda un SOLO ricalcolo di richiamo
     * ritardato alla fine della finestra (Cache::add() su $trailingKey,
     * stesso principio, evita di accodarne uno per ogni report assorbito).
     * UpdateMonthlyMonitoringReport::execute() rilegge sempre lo stato
     * più recente del cliente/periodo - il ricalcolo di richiamo, quando
     * gira, riflette comunque TUTTO quello arrivato nel frattempo: nessun
     * dato va perso, solo il momento in cui si riflette nel report si
     * sposta al massimo di DEBOUNCE_SECONDS.
     */
    public static function dispatch(Customer $customer, MachineReport $report): void
    {
        // Il debounce protegge un worker VERO che elabora un job alla
        // volta con latenza reale (QUEUE_CONNECTION=database in
        // produzione) - sotto 'sync' (test, e qualunque uso locale senza
        // worker) ogni dispatch gira comunque subito e per intero,
        // ->delay() non ha alcun effetto: saltare il debounce qui
        // preserva esattamente il comportamento "ogni report ricalcola
        // subito" che decine di test già si aspettano (stesso motivo
        // dell'eccezione a Queue::fake() in tests/TestCase.php).
        if (config('queue.default') === 'sync') {
            Bus::dispatch(new self($customer->id, $report->id));

            return;
        }

        $activeKey = 'business-insight-debounce:'.$customer->id;
        if (Cache::add($activeKey, true, self::DEBOUNCE_SECONDS)) {
            Bus::dispatch(new self($customer->id, $report->id));

            return;
        }

        $trailingKey = 'business-insight-debounce-trailing:'.$customer->id;
        if (Cache::add($trailingKey, true, self::DEBOUNCE_SECONDS)) {
            Bus::dispatch((new self($customer->id, $report->id))->delay(now()->addSeconds(self::DEBOUNCE_SECONDS)));
        }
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
