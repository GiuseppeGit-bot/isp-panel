<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\SystemAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Il "Safety Scanner per PC" mostrava una riga per macchina, ma la
 * scansione gira una sola volta al giorno per cliente (Customer::
 * security_scan_interval_hours, default 24) - elencare ogni PC ogni volta
 * era ripetitivo, richiesto esplicitamente un calendario: una riga per
 * giorno, "tutto ok" quando nessun PC ha trovato nulla, altrimenti solo i
 * PC con qualcosa da segnalare (cosa è stato trovato + se risolto).
 */
class SecurityScanDailySummaryBuilder
{
    /**
     * @return Collection<int, array{date: Carbon, scanned_at: Carbon, all_clean: bool, findings: array<int, array{hostname: string, message: string, resolved: bool}>}>
     */
    public static function build(Customer $customer): Collection
    {
        $days = $customer->machineSecurityScanDays()
            ->with('machine')
            ->orderByDesc('scan_date')
            ->get()
            ->groupBy(fn ($row) => $row->scan_date->toDateString());

        if ($days->isEmpty()) {
            return collect();
        }

        $alertsByDay = SystemAlert::query()
            ->where('customer_id', $customer->id)
            ->where('source_type', 'like', 'security_scan:%')
            ->get()
            ->groupBy(fn (SystemAlert $alert) => $alert->detected_at->toDateString());

        return $days->map(function (Collection $rows, string $date) use ($alertsByDay) {
            $allClean = $rows->every(fn ($row) => $row->result === 'clean');
            $dayAlerts = $alertsByDay->get($date, collect());

            $findings = [];
            if (! $allClean) {
                foreach ($rows->where('result', '!=', 'clean') as $row) {
                    $hostname = $row->machine?->hostname ?: ($row->machine?->machine_id ?? 'PC sconosciuto');
                    $alert = $dayAlerts->first(fn (SystemAlert $a) => $a->machine_id === $row->machine_id);

                    $findings[] = [
                        'hostname' => $hostname,
                        'message' => $alert?->message ?? ($row->result === 'unknown'
                            ? 'Esito della scansione non disponibile.'
                            : 'Minaccia rilevata da Microsoft Safety Scanner.'),
                        'resolved' => $alert !== null && $alert->status !== 'open',
                    ];
                }
            }

            return [
                'date' => Carbon::parse($date),
                'scanned_at' => $rows->max(fn ($row) => $row->scanned_at),
                'all_clean' => $allClean,
                'findings' => $findings,
            ];
        })->values();
    }
}
