<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Fase 3 "Nuovi controlli PC" (15/09/2026, richiesto esplicitamente: ore
 * medie di accensione PC + spegnimenti anomali, dati orientati al
 * DISPOSITIVO, non alla persona). Nessuna modifica al bot: gli eventi
 * grezzi ci sono già - `windows_activity.ps1::Get-WifireWindowsActivity()`
 * legge da tempo gli Event ID 6005 (avvio Windows), 6006 (spegnimento
 * regolare) e 6008 (spegnimento anomalo) dal registro Security di ogni
 * PC, dentro `data.user_activity.events[]` - semplicemente nessun codice
 * qui li aggregava ancora in qualcosa di leggibile per il Business
 * Insight.
 *
 * Stesso principio di accoppiamento già usato da
 * `Add-WifireClosedSession` in windows_activity.ps1 per le sessioni
 * utente (avvio = inizio intervallo, spegnimento = fine), applicato qui
 * lato PHP ad avvio/spegnimento PC invece che a login/logout persona:
 * un PC acceso ma inattivo conta comunque come "acceso" (stessa
 * limitazione già accettata per l'uptime stimato via Zabbix in
 * ZabbixApiService::activityFromEvents() - qui è lo stesso concetto,
 * fonte diversa).
 */
class DeviceUptimeAnalyzer
{
    /** Stessi Type che windows_activity.ps1 assegna agli Event ID 6005/6006/6008. */
    private const BOOT = 'boot';

    private const SHUTDOWN = 'shutdown';

    private const UNEXPECTED_SHUTDOWN = 'unexpected_shutdown';

    /**
     * @param  list<array<string, mixed>>  $events  Elementi Type/Time/Computer (vedi windows_activity.ps1::Get-WifireWindowsActivity())
     * @return list<array{
     *     computer: string,
     *     daily_average_hours: float|null,
     *     days_with_data: int,
     *     abnormal_shutdowns: int,
     *     abnormal_shutdown_events: list<array{occurred_at: string}>,
     *     still_on: bool,
     * }>
     */
    public function summarize(array $events, Carbon $periodStart, Carbon $periodEnd): array
    {
        $byComputer = collect($events)
            ->filter(fn ($event): bool => is_array($event)
                && in_array($event['Type'] ?? null, [self::BOOT, self::SHUTDOWN, self::UNEXPECTED_SHUTDOWN], true)
                && filled($event['Time'] ?? null)
                && filled($event['Computer'] ?? null))
            ->groupBy('Computer');

        $periodEndClamped = $periodEnd->copy()->min(now());

        return $byComputer
            ->map(fn (Collection $computerEvents, string $computer): array => $this->summarizeComputer(
                $computer,
                $computerEvents->sortBy(fn (array $event): string => (string) $event['Time'])->values(),
                $periodEndClamped,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $events  già filtrati e ordinati per questo PC
     * @return array{computer: string, daily_average_hours: float|null, days_with_data: int, abnormal_shutdowns: int, abnormal_shutdown_events: list<array{occurred_at: string}>, still_on: bool}
     */
    private function summarizeComputer(string $computer, Collection $events, Carbon $periodEndClamped): array
    {
        $pendingBootAt = null;
        /** @var list<array{start: Carbon, end: Carbon, complete: bool}> $intervals */
        $intervals = [];
        /** @var list<array{occurred_at: string}> $abnormalEvents */
        $abnormalEvents = [];

        foreach ($events as $event) {
            $time = Carbon::parse($event['Time']);
            $type = $event['Type'];

            if ($type === self::UNEXPECTED_SHUTDOWN) {
                $abnormalEvents[] = ['occurred_at' => $time->toIso8601String()];
            }

            if ($type === self::BOOT) {
                // Un secondo avvio senza uno spegnimento registrato in
                // mezzo (evento perso, o il PC è stato spento a forza
                // prima che il log arrivasse fino a qui) - chiudiamo
                // comunque l'intervallo aperto AL momento di questo
                // nuovo avvio, marcato incompleto: stessa idea di
                // "nuovo_evento_inizio" già usata per le sessioni utente.
                if ($pendingBootAt !== null) {
                    $intervals[] = ['start' => $pendingBootAt, 'end' => $time, 'complete' => false];
                }
                $pendingBootAt = $time;

                continue;
            }

            // $type è shutdown o unexpected_shutdown da qui in poi.
            if ($pendingBootAt !== null) {
                $intervals[] = ['start' => $pendingBootAt, 'end' => $time, 'complete' => true];
                $pendingBootAt = null;
            }
            // Uno spegnimento senza un avvio noto in questa finestra (il
            // PC si era acceso prima dell'inizio del periodo osservato):
            // l'evento anomalo è comunque già stato contato sopra, solo
            // non c'è un intervallo "acceso" calcolabile per questa
            // transizione.
        }

        $stillOn = $pendingBootAt !== null;
        if ($stillOn) {
            $intervals[] = ['start' => $pendingBootAt, 'end' => $periodEndClamped, 'complete' => false];
        }

        [$dailyAverageHours, $daysWithData] = $this->averageHoursPerDay($intervals);

        return [
            'computer' => $computer,
            'daily_average_hours' => $dailyAverageHours,
            'days_with_data' => $daysWithData,
            'abnormal_shutdowns' => count($abnormalEvents),
            // I più recenti prima, limitati a 20 - stesso principio già
            // usato per gli "intervals" di ZabbixApiService::activityFromEvents():
            // un PC con centinaia di spegnimenti anomali (problema di
            // alimentazione serio) non deve gonfiare il report con
            // centinaia di righe.
            'abnormal_shutdown_events' => collect($abnormalEvents)
                ->sortByDesc('occurred_at')
                ->take(20)
                ->values()
                ->all(),
            'still_on' => $stillOn,
        ];
    }

    /**
     * Spezza ogni intervallo "acceso" per giornata di calendario (stesso
     * principio del ciclo $daily in windows_activity.ps1, applicato qui
     * ad avvio/spegnimento PC invece che a login/logout persona), poi fa
     * la media delle ore sulle sole giornate con almeno un minuto di
     * dato - un PC mai avviato in un giorno non conta come "0 ore quel
     * giorno", conta come "nessun dato quel giorno" (stesso principio già
     * applicato a DailyAverageHours in windows_activity.ps1).
     *
     * @param  list<array{start: Carbon, end: Carbon, complete: bool}>  $intervals
     * @return array{0: float|null, 1: int}
     */
    private function averageHoursPerDay(array $intervals): array
    {
        $minutesByDay = [];

        foreach ($intervals as $interval) {
            $cursor = $interval['start']->copy();
            $end = $interval['end'];
            if ($end->lt($cursor)) {
                continue;
            }

            while ($cursor->lt($end)) {
                $boundary = $cursor->copy()->startOfDay()->addDay();
                $segmentEnd = $end->lt($boundary) ? $end : $boundary;
                $day = $cursor->toDateString();
                $minutesByDay[$day] = ($minutesByDay[$day] ?? 0) + $cursor->diffInMinutes($segmentEnd);
                $cursor = $segmentEnd;
            }
        }

        if ($minutesByDay === []) {
            return [null, 0];
        }

        $totalHours = array_sum($minutesByDay) / 60;
        $days = count($minutesByDay);

        return [round($totalHours / $days, 1), $days];
    }
}
