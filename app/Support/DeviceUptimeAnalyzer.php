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
     * NON un Event ID diretto: è un segnale INFERITO da questa classe (un
     * avvio senza uno spegnimento osservato in mezzo dal precedente),
     * richiesto esplicitamente (15/09/2026, "Raccogliere anche anomalie
     * Windows"): "riavvii inattesi" tra i segnali da aggregare, usando
     * SOLO eventi già presenti nel payload (nessuna modifica al bot) -
     * qui interpretiamo un dato già raccolto, non ne inventiamo uno nuovo.
     */
    private const UNEXPECTED_REBOOT = 'unexpected_reboot';

    /** Stessi Type che windows_activity.ps1 assegna agli Event ID 42/1 (Kernel-Power). */
    private const SLEEP = 'sleep';

    private const RESUME = 'resume';

    /**
     * Correzione (15/09/2026, richiesto esplicitamente, caso reale
     * DESKTOP-3CO4HG5 con GPO che ibernava il PC ogni 30 minuti): un
     * evento 6008 ("unexpected_shutdown") che il sistema operativo registra
     * subito prima/dopo una vera ripresa da sospensione (Event ID 1,
     * "resume") non è un guasto reale - è la conseguenza normale di un
     * ciclo di sospensione/ibernazione pianificato, che Windows non sa
     * distinguere da uno spegnimento anomalo genuino nel proprio log. La
     * finestra di tolleranza (minuti) copre la differenza tipica tra il
     * timestamp del 6008 e quello del resume/boot immediatamente successivo.
     */
    private const HIBERNATE_CORRELATION_WINDOW_MINUTES = 5;

    public function __construct(private readonly ReportTextResolver $text) {}

    /**
     * Soglie per "Eventi Windows da verificare" (spegnimenti anomali +
     * riavvii inattesi insieme) - decise per essere prudenti nel testo
     * ("da verificare", mai "guasto"), facili da cambiare in futuro se in
     * pratica segnalano troppo/troppo poco (stesso principio già usato
     * per la soglia "anomalous" di ZabbixApiService::activityFromEvents()).
     */
    private const SEVERITY_MEDIUM_FROM = 1;

    private const SEVERITY_CRITICAL_FROM = 3;

    /**
     * @param  list<array<string, mixed>>  $events  Elementi Type/Time/Computer (vedi windows_activity.ps1::Get-WifireWindowsActivity())
     * @return list<array{
     *     computer: string,
     *     daily_average_hours: float|null,
     *     days_with_data: int,
     *     abnormal_shutdowns: int,
     *     abnormal_shutdown_events: list<array{occurred_at: string}>,
     *     still_on: bool,
     *     windows_events: array{
     *         count: int,
     *         severity: string,
     *         last_event: array{type: string, label: string, occurred_at: string}|null,
     *         description: string,
     *         recommended_action: string,
     *         events: list<array{type: string, label: string, occurred_at: string}>,
     *     },
     * }>
     */
    /**
     * Correzione Fase 3 (15/09/2026, richiesto esplicitamente): "non
     * voglio mille sezioni nuove separate" - questi dati devono finire
     * DENTRO la riga della tabella "Salute PC" di ciascun PC, non in una
     * tabella a sé stante. Abbina ogni riga di $pcDetails (da
     * WindowsHostReportRenderer::healthDetails(), chiave 'name') alla
     * riga corrispondente di $deviceDetails (da summarize(), chiave
     * 'computer' - lo stesso $env:COMPUTERNAME) per nome, senza
     * distinguere maiuscole/minuscole (stessa hostname, fonti diverse:
     * Zabbix per pc_status_summary, registro Security locale per questo).
     * Un PC senza corrispondenza (nessun evento avvio/spegnimento
     * raccolto per lui in questo periodo) riceve "Dato non disponibile"
     * su ogni nuovo campo - mai un valore inventato.
     *
     * @param  list<array<string, mixed>>  $pcDetails  da WindowsHostReportRenderer::healthDetails()
     * @param  list<array<string, mixed>>  $deviceDetails  da summarize()
     * @return list<array<string, mixed>>
     */
    public function mergeIntoPcDetails(array $pcDetails, array $deviceDetails): array
    {
        $byComputer = collect($deviceDetails)->keyBy(fn (array $device): string => strtolower($device['computer']));

        return collect($pcDetails)->map(function (array $pc) use ($byComputer): array {
            $device = $byComputer->get(strtolower($pc['name'] ?? ''));

            if ($device === null) {
                return $pc + [
                    'uptime_daily_average_hours' => null,
                    'uptime_days_with_data' => 0,
                    'uptime_still_on' => false,
                    'uptime_tier' => 'nd',
                    'abnormal_shutdowns' => null,
                    'abnormal_shutdowns_tier' => 'nd',
                    'windows_events' => null,
                ];
            }

            $abnormalShutdowns = $device['abnormal_shutdowns'];

            return $pc + [
                'uptime_daily_average_hours' => $device['daily_average_hours'],
                'uptime_days_with_data' => $device['days_with_data'],
                'uptime_still_on' => $device['still_on'],
                'uptime_tier' => $device['daily_average_hours'] === null ? 'nd' : 'ok',
                'abnormal_shutdowns' => $abnormalShutdowns,
                'abnormal_shutdowns_tier' => match (true) {
                    $abnormalShutdowns >= self::SEVERITY_CRITICAL_FROM => 'critical',
                    $abnormalShutdowns >= self::SEVERITY_MEDIUM_FROM => 'medium',
                    default => 'ok',
                },
                'abnormal_shutdown_events' => $device['abnormal_shutdown_events'],
                'windows_events' => $device['windows_events'],
            ];
        })->values()->all();
    }

    public function summarize(array $events, Carbon $periodStart, Carbon $periodEnd): array
    {
        $byComputer = collect($events)
            ->filter(fn ($event): bool => is_array($event)
                && in_array($event['Type'] ?? null, [self::BOOT, self::SHUTDOWN, self::UNEXPECTED_SHUTDOWN, self::SLEEP, self::RESUME], true)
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
        // Correzione (15/09/2026, caso reale DESKTOP-3CO4HG5): un 6008
        // registrato entro pochi minuti da una vera ripresa da sospensione
        // (Event ID 1) è il ciclo di sospensione/ibernazione pianificato via
        // GPO, non un guasto - va escluso dal conteggio anomalie. Raccolti
        // PRIMA del loop principale, perché un resume può comparire nel
        // flusso eventi prima o dopo lo shutdown a cui è correlato.
        $resumeTimestamps = $events
            ->filter(fn (array $event): bool => $event['Type'] === self::RESUME)
            ->map(fn (array $event): Carbon => Carbon::parse($event['Time']))
            ->values();

        $pendingBootAt = null;
        /** @var list<array{start: Carbon, end: Carbon, complete: bool}> $intervals */
        $intervals = [];
        /** @var list<array{occurred_at: string}> $abnormalEvents */
        $abnormalEvents = [];
        /** @var list<array{type: string, occurred_at: string}> $anomalyEvents spegnimenti anomali + riavvii inattesi, insieme */
        $anomalyEvents = [];

        foreach ($events as $event) {
            $time = Carbon::parse($event['Time']);
            $type = $event['Type'];

            // Sospensione/ripresa servono solo per la correlazione sopra -
            // non sono avvio/spegnimento del dispositivo, non devono
            // interrompere/chiudere un intervallo "acceso" in corso.
            if ($type === self::SLEEP || $type === self::RESUME) {
                continue;
            }

            if ($type === self::UNEXPECTED_SHUTDOWN && ! $this->isHibernateCycle($time, $resumeTimestamps)) {
                $abnormalEvents[] = ['occurred_at' => $time->toIso8601String()];
                $anomalyEvents[] = ['type' => self::UNEXPECTED_SHUTDOWN, 'occurred_at' => $time->toIso8601String()];
            }

            if ($type === self::BOOT) {
                // Un secondo avvio senza uno spegnimento registrato in
                // mezzo (evento perso, o il PC è stato spento a forza
                // prima che il log arrivasse fino a qui) - chiudiamo
                // comunque l'intervallo aperto AL momento di questo
                // nuovo avvio, marcato incompleto: stessa idea di
                // "nuovo_evento_inizio" già usata per le sessioni utente.
                // Lo stesso momento è anche il segnale "riavvio inatteso"
                // richiesto esplicitamente (vedi UNEXPECTED_REBOOT sopra).
                if ($pendingBootAt !== null) {
                    $intervals[] = ['start' => $pendingBootAt, 'end' => $time, 'complete' => false];
                    $anomalyEvents[] = ['type' => self::UNEXPECTED_REBOOT, 'occurred_at' => $time->toIso8601String()];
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

        return $this->buildComputerSummary($computer, $dailyAverageHours, $daysWithData, $abnormalEvents, $anomalyEvents, $stillOn);
    }

    /**
     * @param  Collection<int, Carbon>  $resumeTimestamps
     */
    private function isHibernateCycle(Carbon $shutdownTime, Collection $resumeTimestamps): bool
    {
        return $resumeTimestamps->contains(
            fn (Carbon $resumeTime): bool => abs($resumeTime->diffInSeconds($shutdownTime)) <= self::HIBERNATE_CORRELATION_WINDOW_MINUTES * 60
        );
    }

    /**
     * @param  list<array{occurred_at: string}>  $abnormalEvents
     * @param  list<array{type: string, occurred_at: string}>  $anomalyEvents
     * @return array{computer: string, daily_average_hours: float|null, days_with_data: int, abnormal_shutdowns: int, abnormal_shutdown_events: list<array{occurred_at: string}>, still_on: bool, windows_events: array{count: int, severity: string, last_event: array{type: string, label: string, occurred_at: string}|null, description: string, recommended_action: string, events: list<array{type: string, label: string, occurred_at: string}>}}
     */
    private function buildComputerSummary(string $computer, ?float $dailyAverageHours, int $daysWithData, array $abnormalEvents, array $anomalyEvents, bool $stillOn): array
    {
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
            'windows_events' => $this->windowsEventsSummary($anomalyEvents),
        ];
    }

    /**
     * "Eventi Windows da verificare" (richiesto esplicitamente, 15/09/2026)
     * - terminologia prudente, MAI "PC guasto"/"errore certo": unisce
     * spegnimenti anomali (Event ID 6008) e riavvii inattesi (inferiti,
     * vedi UNEXPECTED_REBOOT) in un solo riepilogo per PC. Solo questi due
     * segnali oggi: il payload dell'agente non porta ancora altri Event ID
     * utili (BugCheck, WHEA, Service Control Manager, Ntfs, Disk...) - vedi
     * la nota "Bot V2" nella roadmap invece di inventare dati qui.
     *
     * @param  list<array{type: string, occurred_at: string}>  $anomalyEvents
     * @return array{count: int, severity: string, last_event: array{type: string, label: string, occurred_at: string}|null, description: string, recommended_action: string, events: list<array{type: string, label: string, occurred_at: string}>}
     */
    private function windowsEventsSummary(array $anomalyEvents): array
    {
        $sorted = collect($anomalyEvents)
            ->sortByDesc('occurred_at')
            ->take(20)
            ->map(fn (array $event): array => [
                'type' => $event['type'],
                'label' => $this->text->resolve('windows_events.type.'.$event['type']),
                'occurred_at' => $event['occurred_at'],
            ])
            ->values()
            ->all();

        $count = count($anomalyEvents);
        $severity = match (true) {
            $count >= self::SEVERITY_CRITICAL_FROM => 'critical',
            $count >= self::SEVERITY_MEDIUM_FROM => 'medium',
            default => 'ok',
        };

        return [
            'count' => $count,
            'severity' => $severity,
            'last_event' => $sorted[0] ?? null,
            'description' => $this->text->resolve("windows_events.{$severity}.description", ['count' => $count]),
            'recommended_action' => $this->text->resolve("windows_events.{$severity}.action"),
            'events' => $sorted,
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
