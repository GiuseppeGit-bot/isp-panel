<?php

namespace App\Observers;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\MachineSecurityScanDay;
use App\Models\SystemAlert;
use App\Notifications\SystemAlertNotification;
use App\Support\AlertRecipients;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

/**
 * Avvisa chi può vedere la scheda cliente (permesso 'clients.view', stesso
 * usato dalla pagina che mostra questi report) quando un agente installato
 * su una macchina cliente invia un report con severity critical/warning -
 * altrimenti l'unico modo per accorgersene era aprire la scheda cliente e
 * controllare a mano.
 *
 * BUG REALE trovato il 14/09/2026: updateMonthlyReport->execute() (sotto)
 * può chiamare Zabbix (UpdateMonthlyMonitoringReport::enrichWithZabbix())
 * con UNA richiesta HTTP separata per OGNI host del gruppo Zabbix della
 * sede (fino a 15 secondi di timeout ciascuna) - per un cliente con 20-30
 * PC questo può bloccare per minuti. Questo observer scatta in modo
 * sincrono su MachineReport::created(), che in PullRelayReports::
 * storeReport() avviene DENTRO una DB::transaction() ancora aperta: se
 * Zabbix è lento o irraggiungibile, la transazione restava bloccata per
 * minuti tenendo il lock sulla riga `machines`, bloccando ogni altra
 * scrittura sulla stessa tabella (osservato in produzione: lock a catena,
 * transazioni "RUNNING" con query NULL per 150+ secondi, e infine
 * "MySQL server has gone away" quando il timeout lato server MySQL scadeva
 * prima che Zabbix rispondesse). ShouldHandleEventsAfterCommit rimanda
 * l'intero observer a DOPO il commit della transazione che lo ha
 * innescato: le chiamate a Zabbix restano lente quanto vogliono, ma non
 * tengono più aperta nessuna transazione né nessun lock sul database.
 */
class MachineReportObserver implements ShouldHandleEventsAfterCommit
{
    private const ALERT_SEVERITIES = ['critical', 'warning'];

    public function __construct(private UpdateMonthlyMonitoringReport $updateMonthlyReport) {}

    public function created(MachineReport $report): void
    {
        $report->loadMissing(['customer', 'machine']);
        $this->updateMonthlyReport->execute($report->customer, $report);
        $this->alertOnSecurityScanFindings($report);
        $this->storeSecurityScanStatus($report);
        $this->suggestAssignedUsers($report);

        if (! in_array($report->severity, self::ALERT_SEVERITIES, true)) {
            return;
        }

        $level = $report->severity === 'critical' ? 'critical' : 'warning';
        $machineName = $report->machine->hostname ?? $report->machine->machine_id ?? 'macchina sconosciuta';
        $customerName = $report->customer->name ?? 'cliente sconosciuto';
        $activityAlerts = collect(data_get($report->summary, 'activity_alerts', []))
            ->filter(fn (mixed $message): bool => is_string($message) && $message !== '')
            ->implode(' ');
        $detail = $activityAlerts !== '' ? $activityAlerts : "{$machineName} ha inviato un report con stato \"{$report->severity}\".";

        SystemAlert::query()->firstOrCreate(
            ['source_type' => $report->getMorphClass(), 'source_id' => $report->id],
            [
                'customer_id' => $report->customer_id,
                'machine_id' => $report->machine_id,
                'severity' => $level,
                'title' => $level === 'critical' ? 'Report macchina critico' : 'Report macchina in warning',
                'message' => $detail,
                'detected_at' => $report->generated_at ?? now(),
            ],
        );

        Notification::send(
            AlertRecipients::forPermission('alerts.view'),
            new SystemAlertNotification(
                level: $level,
                title: $level === 'critical' ? 'Report macchina critico' : 'Report macchina in warning',
                message: "{$machineName} ({$customerName}): {$detail}",
                url: route('clients.machines.reports.show', [
                    'customer' => $report->customer_id,
                    'machine' => $report->machine_id,
                    'report' => $report->id,
                ]),
            ),
        );
    }

    /**
     * Un'alert per ogni PC su cui Microsoft Safety Scanner ha trovato una
     * minaccia (vedi monitor.ps1 -> data.security_scan_alerts, alimentato
     * dallo script GPO run-safety-scanner.ps1). source_type include
     * l'hostname così ogni PC ha il suo alert indipendente anche quando
     * arriva nello stesso report; source_id è l'id del report, che cambia
     * a ogni ciclo - monitor.ps1 sposta i log già segnalati in
     * "processed", quindi la stessa minaccia non genera un nuovo alert nei
     * cicli successivi. Sparisce dalla lista clienti non appena qualcuno
     * lo segna risolto, come gli altri SystemAlert.
     */
    private function alertOnSecurityScanFindings(MachineReport $report): void
    {
        // Sotto-opzione del bot, spuntabile per cliente: "sicurezza" - se
        // disattivata, ignoriamo del tutto i dati Safety Scanner che
        // arrivano comunque nel payload (l'agente non sa quali moduli sono
        // attivi lato gestionale), niente alert per questo cliente.
        if (! ($report->customer?->security_scan_enabled ?? true)) {
            return;
        }

        $findings = collect(data_get($report->payload, 'data.security_scan_alerts', []));
        if ($findings->isEmpty()) {
            return;
        }

        $customerName = $report->customer->name ?? 'cliente sconosciuto';

        foreach ($findings as $finding) {
            $hostname = data_get($finding, 'hostname') ?: ($report->machine->hostname ?? 'PC sconosciuto');
            $detectedAt = data_get($finding, 'detected_at');
            $message = "{$hostname} ({$customerName}): Microsoft Safety Scanner ha rilevato una minaccia. Log: ".data_get($finding, 'log_file', 'n/d');

            $alert = SystemAlert::query()->firstOrCreate(
                ['source_type' => "security_scan:{$hostname}", 'source_id' => $report->id],
                [
                    'customer_id' => $report->customer_id,
                    'machine_id' => $report->machine_id,
                    'severity' => 'critical',
                    'title' => 'Minaccia rilevata (Safety Scanner)',
                    'message' => $message,
                    'detected_at' => $detectedAt ?: now(),
                ],
            );

            if (! $alert->wasRecentlyCreated) {
                continue;
            }

            Notification::send(
                AlertRecipients::forPermission('alerts.view'),
                new SystemAlertNotification(
                    level: 'critical',
                    title: 'Minaccia rilevata (Safety Scanner)',
                    message: $message,
                    url: route('clients.show', ['customer' => $report->customer_id]),
                ),
            );
        }
    }

    /**
     * A differenza di alertOnSecurityScanFindings() (solo quando trova una
     * minaccia), run-safety-scanner.ps1 scrive uno stato per OGNI PC a
     * ogni esecuzione - "richiesto esplicitamente: il risultato di ogni
     * singolo PC, non solo un alert quando c'è un problema". Aggiorna
     * Machine invece di creare un SystemAlert: è uno stato che si
     * sovrascrive, non un evento da notificare/risolvere.
     */
    private function storeSecurityScanStatus(MachineReport $report): void
    {
        if (! ($report->customer?->security_scan_enabled ?? true)) {
            return;
        }

        $statuses = collect(data_get($report->payload, 'data.security_scan_status', []));
        if ($statuses->isEmpty()) {
            return;
        }

        $machinesByHostname = Machine::query()
            ->where('customer_id', $report->customer_id)
            ->get()
            ->filter(fn (Machine $machine): bool => filled($machine->hostname))
            ->keyBy(fn (Machine $machine): string => strtolower($machine->hostname));

        foreach ($statuses as $status) {
            $hostname = data_get($status, 'hostname');
            if (! $hostname) {
                continue;
            }

            $machine = $machinesByHostname->get(strtolower($hostname));
            if (! $machine) {
                continue;
            }

            $scannedAt = Carbon::parse(data_get($status, 'last_run_at') ?: now());
            $result = data_get($status, 'result', 'unknown');

            $machine->forceFill([
                'last_security_scan_at' => $scannedAt,
                'last_security_scan_result' => $result,
            ])->saveQuietly();

            // Storico giorno-per-giorno, separato dall'ultimo esito sopra:
            // serve per il calendario "Safety Scanner" (un giorno al
            // giorno, non un PC alla volta - vedi
            // SecurityScanDailySummaryBuilder). Non updateOrCreate(): il
            // cast 'date' di scan_date lo salva come datetime completo
            // ("2026-09-07 00:00:00"), ma updateOrCreate confronta gli
            // attributi con il valore grezzo passato ("2026-09-07") senza
            // applicare il cast alla query - whereDate() confronta la data
            // vera, indipendentemente dal formato salvato.
            $existingDay = MachineSecurityScanDay::query()
                ->where('machine_id', $machine->id)
                ->whereDate('scan_date', $scannedAt->toDateString())
                ->first();

            if ($existingDay) {
                $existingDay->update(['customer_id' => $report->customer_id, 'scanned_at' => $scannedAt, 'result' => $result]);
            } else {
                MachineSecurityScanDay::query()->create([
                    'machine_id' => $machine->id,
                    'customer_id' => $report->customer_id,
                    'scan_date' => $scannedAt->toDateString(),
                    'scanned_at' => $scannedAt,
                    'result' => $result,
                ]);
            }
        }
    }

    /**
     * "Utente assegnato" per PC (es. "Mario Rossi" invece di solo
     * "DESKTOP-3CO4HG5") - suggerito dall'utente loggato che l'agente
     * rileva da solo (remote_metrics.LoggedOnUser), mai sovrascritto se
     * il tecnico l'ha già scritto a mano (Machine::suggestAssignedUser()).
     * Stesso giro di data.remote_metrics.0.value già usato per il report
     * (WindowsHostReportRenderer) - qui serve solo Host/LoggedOnUser.
     */
    private function suggestAssignedUsers(MachineReport $report): void
    {
        $entries = collect(data_get($report->payload, 'data.remote_metrics.0.value', []));
        if ($entries->isEmpty()) {
            return;
        }

        $machinesByHostname = Machine::query()
            ->where('customer_id', $report->customer_id)
            ->get()
            ->filter(fn (Machine $machine): bool => filled($machine->hostname))
            ->keyBy(fn (Machine $machine): string => strtolower($machine->hostname));

        foreach ($entries as $entry) {
            $hostname = data_get($entry, 'Host') ?: data_get($entry, 'Name');
            if (! $hostname) {
                continue;
            }

            $machine = $machinesByHostname->get(strtolower($hostname));
            $machine?->suggestAssignedUser(data_get($entry, 'LoggedOnUser'));
        }
    }
}
