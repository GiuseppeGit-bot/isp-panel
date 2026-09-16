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
     * "Riavvio inatteso" (segnale INFERITO, non un Event ID reale) tolto
     * da "Eventi Windows" il 16/09/2026 (richiesto esplicitamente: "devono
     * essere solo gli errori di Windows che registra") - restava dal
     * 15/09/2026, quando era stato aggiunto interpretando un buco nei dati
     * (un avvio senza uno spegnimento osservato prima), non un dato che
     * Windows scrive da solo. Nessuna costante qui: non esiste più come
     * segnale, solo la chiusura dell'intervallo "acceso" quando capita
     * (vedi summarizeComputer()) resta, per il calcolo delle ore.
     */

    /**
     * Stesso Type che windows_activity.ps1 assegna all'Event ID 1001
     * (componente BugCheck) - richiesto esplicitamente, 16/09/2026:
     * "Eventi Windows deve avere anche schermo blu crash". Un Event ID
     * diretto con la CERTEZZA della causa - un vero crash del kernel,
     * l'unico segnale che compone "Eventi Windows" oggi. Resta comunque
     * SOLO lì, mai in "Spegnimenti anomali" (quella colonna è riservata al
     * solo 6008, vedi il commento in summarizeComputer()).
     */
    private const BSOD_CRASH = 'bsod_crash';

    /** Stessi Type che windows_activity.ps1 assegna agli Event ID 42/1 (Kernel-Power). */
    private const SLEEP = 'sleep';

    private const RESUME = 'resume';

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
     * Soglie per riconoscere un ciclo di spegnimento AUTOMATICO regolare
     * (timer/presa di risparmio energetico) invece di guasti hardware
     * genuini e indipendenti tra loro - vedi isRegularAutomatedCycle().
     */
    private const REGULAR_CYCLE_MIN_EVENTS = 4;

    /**
     * Scarto massimo (in frazione del gap MEDIANO, non della media) perché
     * un singolo intervallo conti come "stesso ciclo" - vedi
     * isRegularAutomatedCycle() per il motivo del cambio da media/deviazione
     * standard a mediana/maggioranza (16/09/2026, primo caso reale:
     * l'algoritmo a media+deviazione standard su TUTTO il mese falliva
     * sempre con dati veri, perché anche un solo giorno di uso normale
     * inserisce intervalli molto più lunghi tra un ciclo e l'altro).
     */
    private const REGULAR_CYCLE_GAP_TOLERANCE = 0.4;

    /** Percentuale minima di intervalli che deve rientrare nella tolleranza sopra perché il pattern sia considerato "dominante" nel periodo. */
    private const REGULAR_CYCLE_MAJORITY_FRACTION = 0.6;

    /** Oltre questa distanza mediana (minuti) tra un evento e l'altro non è più un "ciclo" da riconoscere, sono eventi rari. */
    private const REGULAR_CYCLE_MAX_MEDIAN_MINUTES = 360;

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
     * @param  list<array<string, mixed>>  $deviceDetails  da summarize() (boot/shutdown - alimenta SOLO spegnimenti anomali/eventi Windows)
     * @param  list<array<string, mixed>>  $usageDetails  da summarizeUsage() (sessioni utente - alimenta SOLO le ore di utilizzo)
     * @return list<array<string, mixed>>
     */
    public function mergeIntoPcDetails(array $pcDetails, array $deviceDetails, array $usageDetails = []): array
    {
        $byComputer = collect($deviceDetails)->keyBy(fn (array $device): string => strtolower($device['computer']));
        $usageByComputer = collect($usageDetails)->keyBy(fn (array $usage): string => strtolower($usage['computer']));

        return collect($pcDetails)->map(function (array $pc) use ($byComputer, $usageByComputer): array {
            $device = $byComputer->get(strtolower($pc['name'] ?? ''));
            $usage = $usageByComputer->get(strtolower($pc['name'] ?? ''));
            $usageSource = 'windows_sessions';

            if ($usage === null) {
                $usage = $this->usageFromZabbixActivity($pc);
                $usageSource = $usage === null ? 'none' : 'zabbix_activity';
            }

            if ($device === null && $usage === null) {
                return $pc + [
                    'uptime_daily_average_hours' => null,
                    'uptime_total_hours' => null,
                    'uptime_days_with_data' => 0,
                    'uptime_source' => 'none',
                    'uptime_still_on' => false,
                    'uptime_tier' => 'nd',
                    'abnormal_shutdowns' => null,
                    'abnormal_shutdowns_tier' => 'nd',
                    'windows_events' => null,
                ];
            }

            // "Ore accensione" ridefinita (15/09/2026, richiesto
            // esplicitamente): viene ORA da $usage (sessioni utente
            // sbloccate, non fisicamente "PC acceso") - $device
            // (boot/shutdown) resta la fonte SOLO per spegnimenti anomali/
            // eventi Windows, le due cose sono indipendenti (un PC può
            // avere l'uno senza l'altro, es. nessun utente collegato ma
            // eventi di sistema sì, o viceversa).
            $abnormalShutdowns = $device['abnormal_shutdowns'] ?? null;

            return $pc + [
                'uptime_daily_average_hours' => $usage['daily_average_hours'] ?? null,
                'uptime_total_hours' => $usage['total_hours'] ?? null,
                'uptime_days_with_data' => $usage['days_with_data'] ?? 0,
                'uptime_source' => $usageSource,
                'uptime_still_on' => $device['still_on'] ?? false,
                'uptime_tier' => ($usage['daily_average_hours'] ?? null) === null ? 'nd' : 'ok',
                'abnormal_shutdowns' => $abnormalShutdowns,
                // Corretto 16/09/2026: il conteggio qui è già SOLO gli
                // spegnimenti isolati/fuori da un eventuale ciclo regolare
                // (vedi DeviceUptimeAnalyzer::excludeClusteredEvents()) -
                // nessun bisogno di "abbassare" la severità per un ciclo
                // riconosciuto, quel rumore è già stato tolto dal conteggio
                // stesso, non solo dalla severità.
                'abnormal_shutdowns_tier' => $device === null ? 'nd' : match (true) {
                    $abnormalShutdowns >= self::SEVERITY_CRITICAL_FROM => 'critical',
                    $abnormalShutdowns >= self::SEVERITY_MEDIUM_FROM => 'medium',
                    default => 'ok',
                },
                'abnormal_shutdown_events' => $device['abnormal_shutdown_events'] ?? [],
                // 'gpo_hibernate' invece del generico 'regular_cycle'
                // quando la mediana del ciclo trovato combacia (±20%) col
                // timeout di ibernazione VERO configurato sul PC
                // (richiesto esplicitamente, 16/09/2026: "un modo per
                // capire che quella è un'ibernazione dettata da noi" -
                // vedi monitor-local.ps1::Set-WifireHibernateTimeout()) -
                // non più solo un'inferenza statistica, una CONFERMA.
                'shutdown_pattern' => $this->confirmedShutdownPattern($device, $pc),
                'windows_events' => $device['windows_events'] ?? null,
            ];
        })->values()->all();
    }

    /**
     * Fallback per PC senza sessioni Windows nel periodo ma con attività
     * stimata da Zabbix: sono ore di host raggiungibile/acceso, non ore di
     * sessione sbloccata. Serve soprattutto per i PC che nel report
     * arrivano solo da Zabbix.
     *
     * @param  array<string, mixed>  $pc
     * @return array{total_hours: float|null, daily_average_hours: float|null, days_with_data: int}|null
     */
    private function usageFromZabbixActivity(array $pc): ?array
    {
        $activity = $pc['zabbix_activity'] ?? null;
        if (! is_array($activity) || ! is_numeric($activity['hours'] ?? null) || ! is_numeric($activity['daily_average'] ?? null)) {
            return null;
        }

        return [
            'total_hours' => (float) $activity['hours'],
            'daily_average_hours' => (float) $activity['daily_average'],
            'days_with_data' => (int) ($activity['days'] ?? 0),
        ];
    }

    /**
     * 'gpo_hibernate' quando la mediana del ciclo trovato (excludeClusteredEvents())
     * è vicina (±20%) al timeout di ibernazione VERO configurato sul PC
     * (letto da powercfg, vedi monitor-local.ps1::Set-WifireHibernateTimeout())
     * - richiesto esplicitamente, 16/09/2026. 'regular_cycle' resta il
     * ripiego quando un cluster è stato trovato ma non c'è (o non
     * combacia con) un dato di configurazione per confermarlo - un PC
     * senza l'agente aggiornato, o con l'ibernazione disattivata mentre
     * qualcos'altro (un timer esterno) causa comunque il ciclo.
     *
     * @param  array<string, mixed>|null  $device
     * @param  array<string, mixed>  $pc
     */
    private function confirmedShutdownPattern(?array $device, array $pc): ?string
    {
        $pattern = $device['shutdown_pattern'] ?? null;
        if ($pattern !== 'regular_cycle') {
            return $pattern;
        }

        $clusterMedian = $device['shutdown_cluster_median_minutes'] ?? null;
        $configuredTimeout = $pc['hibernate_timeout_minutes'] ?? null;
        if (! is_numeric($clusterMedian) || ! is_numeric($configuredTimeout) || (float) $configuredTimeout <= 0) {
            return $pattern;
        }

        $tolerance = (float) $configuredTimeout * 0.2;

        return abs((float) $clusterMedian - (float) $configuredTimeout) <= $tolerance ? 'gpo_hibernate' : $pattern;
    }

    public function summarize(array $events, Carbon $periodStart, Carbon $periodEnd): array
    {
        $byComputer = collect($events)
            ->filter(fn ($event): bool => is_array($event)
                && in_array($event['Type'] ?? null, [self::BOOT, self::SHUTDOWN, self::UNEXPECTED_SHUTDOWN, self::SLEEP, self::RESUME, self::BSOD_CRASH], true)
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
        // Correzione (15/09/2026, caso reale DESKTOP-3CO4HG5; corretta di
        // nuovo il 16/09/2026 dopo un secondo caso reale): un 6008
        // ("unexpected_shutdown") seguito, PRIMA del prossimo avvio pieno,
        // da una vera ripresa da sospensione (Event ID 1) non può essere un
        // guasto hardware/elettrico reale - dopo una perdita di corrente
        // vera Windows fa sempre un avvio pieno (POST + boot OS), MAI un
        // "resume da sospensione" (che richiede lo stato di RAM/disco
        // salvato intatto, impossibile dopo un power-cycle). La sequenza
        // (6008 -> ... -> resume, senza un avvio in mezzo) è quindi un
        // segnale che NON dipende dal tempo trascorso tra i due eventi.
        //
        // Prima versione (finestra fissa di 5 minuti) coprivo solo cicli di
        // ibernazione RAPIDI e ravvicinati (il caso originale, ogni 30
        // minuti in continuazione) - caso reale segnalato dall'utente il
        // 16/09/2026: una GPO che fa logout dopo 10 minuti di inattività e
        // iberna dopo 30, con la ripresa che arriva molto più tardi (es. il
        // giorno dopo, quando l'utente torna) - ben oltre 5 minuti dal
        // 6008. La finestra fissa non lo copriva, la sequenza sì.
        $hibernateCorrelatedShutdowns = $this->findHibernateCorrelatedShutdowns($events);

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

            // Correzione (16/09/2026, richiesto esplicitamente, MAIUSCOLO
            // nella richiesta - va rispettato alla lettera): "Eventi
            // Windows" NON deve mai includere/etichettare uno spegnimento
            // anomalo (6008) - quella colonna esiste SOLO per lui, un vero
            // crash del sistema, mai altro. Prima un 6008 finiva anche
            // dentro $anomalyEvents (quindi dentro "Eventi Windows",
            // mischiato con i riavvii inattesi) - ora resta SOLO in
            // $abnormalEvents ("Spegnimenti anomali"), le due colonne non
            // condividono più nessun evento.
            if ($type === self::UNEXPECTED_SHUTDOWN && ! in_array($event['Time'], $hibernateCorrelatedShutdowns, true)) {
                $abnormalEvents[] = ['occurred_at' => $time->toIso8601String()];
            }

            // Il BugCheck (1001) viene scritto DOPO il riavvio successivo
            // al crash, non è un vero "spegnimento" da chiudere - stesso
            // trattamento di sospensione/ripresa sopra: solo registrato in
            // "Eventi Windows", non deve toccare l'intervallo "acceso" in
            // corso né essere scambiato per uno spegnimento che chiude
            // l'intervallo (sarebbe un dato di uptime sbagliato).
            if ($type === self::BSOD_CRASH) {
                $anomalyEvents[] = ['type' => self::BSOD_CRASH, 'occurred_at' => $time->toIso8601String()];

                continue;
            }

            if ($type === self::BOOT) {
                // Un secondo avvio senza uno spegnimento registrato in
                // mezzo (evento perso, o il PC è stato spento a forza
                // prima che il log arrivasse fino a qui) - chiudiamo
                // comunque l'intervallo aperto AL momento di questo
                // nuovo avvio, marcato incompleto: stessa idea di
                // "nuovo_evento_inizio" già usata per le sessioni utente.
                //
                // NON più anche un "riavvio inatteso" in Eventi Windows
                // (tolto il 16/09/2026, richiesto esplicitamente: "devono
                // essere solo gli errori di Windows che registra" - questo
                // era un'INFERENZA nostra su un buco nei dati (un evento
                // perso, non necessariamente un problema vero del PC), non
                // un Event ID reale come il BSOD sopra. "Eventi Windows"
                // ora contiene solo segnali che Windows registra da solo.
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

        // Correzione (16/09/2026, richiesto esplicitamente dopo un caso
        // reale: "se il PC si spegne e poi non lo riaccendono più, quello
        // è un guasto vero, non va nascosto solo perché nello stesso mese
        // c'era anche un ciclo regolare") - la versione precedente
        // classificava l'INTERO PC come "ciclo regolare" o no, nascondendo
        // TUTTI i suoi spegnimenti anomali del mese in un colpo solo:
        // un guasto vero avvenuto lo stesso mese di un timer/GPO regolare
        // spariva insieme al rumore che doveva davvero essere filtrato.
        // excludeClusteredEvents() ora esclude SOLO gli spegnimenti che
        // fanno parte per davvero del pattern ripetuto, lasciando
        // visibile qualunque spegnimento isolato/fuori pattern.
        [$abnormalEvents, $hasRegularCluster, $clusterMedianMinutes] = $this->excludeClusteredEvents($abnormalEvents);

        return $this->buildComputerSummary($computer, $dailyAverageHours, $daysWithData, $abnormalEvents, $anomalyEvents, $stillOn, $hasRegularCluster, $clusterMedianMinutes);
    }

    /**
     * Distingue gli spegnimenti che fanno parte di un ciclo AUTOMATICO
     * regolare (timer/presa di risparmio energetico, GPO di spegnimento
     * pianificato) da quelli genuinamente isolati/irregolari - es. un vero
     * guasto elettrico capitato lo stesso mese di un timer che spegne il
     * PC ogni 30 minuti (caso reale segnalato dall'utente il 16/09/2026).
     * Nessuna assunzione sulla CAUSA: la sola regolarità statistica tra un
     * evento e i suoi vicini è il segnale.
     *
     * A differenza della prima versione (16/09/2026, poi corretta lo
     * stesso giorno): non classifica più l'INTERO PC come "un blocco
     * unico" - un evento resta "nel cluster" (quindi escluso) SOLO se ha
     * almeno un vicino (prima o dopo) a una distanza vicina alla MEDIANA
     * di tutti gli intervalli del PC; un evento isolato, anche in un mese
     * pieno di eventi regolari, resta visibile. Così un guasto vero
     * capitato lo stesso mese di un ciclo automatico non sparisce più
     * insieme al rumore che deve davvero essere filtrato.
     *
     * @param  list<array{occurred_at: string}>  $abnormalEvents
     * @return array{0: list<array{occurred_at: string}>, 1: bool, 2: float|null} eventi rimasti (non nel cluster) + se è stato trovato un cluster regolare + la sua mediana in minuti (per confermarlo contro il timeout di ibernazione configurato, vedi mergeIntoPcDetails())
     */
    private function excludeClusteredEvents(array $abnormalEvents): array
    {
        // Almeno 3 intervalli misurabili (4 eventi): con meno, 2-3 guasti
        // vicini per puro caso produrrebbero un falso positivo.
        if (count($abnormalEvents) < self::REGULAR_CYCLE_MIN_EVENTS) {
            return [$abnormalEvents, false, null];
        }

        $timestamps = collect($abnormalEvents)
            ->map(fn (array $event): Carbon => Carbon::parse($event['occurred_at']))
            ->sort()
            ->values();

        $gapsInMinutes = [];
        for ($i = 1; $i < $timestamps->count(); $i++) {
            $gapsInMinutes[] = $timestamps[$i - 1]->diffInMinutes($timestamps[$i]);
        }

        $sortedGaps = $gapsInMinutes;
        sort($sortedGaps);
        $middle = (int) floor(count($sortedGaps) / 2);
        $medianGapMinutes = count($sortedGaps) % 2 === 0
            ? ($sortedGaps[$middle - 1] + $sortedGaps[$middle]) / 2
            : $sortedGaps[$middle];

        // Oltre alcune ore di distanza mediana, non è più un "ciclo" nel
        // senso di un timer - sono eventi rari che vanno trattati come
        // potenziali guasti singoli, non come pattern automatico.
        if ($medianGapMinutes <= 0 || $medianGapMinutes > self::REGULAR_CYCLE_MAX_MEDIAN_MINUTES) {
            return [$abnormalEvents, false, null];
        }

        $tolerance = $medianGapMinutes * self::REGULAR_CYCLE_GAP_TOLERANCE;
        $inCluster = array_fill(0, $timestamps->count(), false);
        for ($i = 1; $i < $timestamps->count(); $i++) {
            if (abs($gapsInMinutes[$i - 1] - $medianGapMinutes) <= $tolerance) {
                $inCluster[$i - 1] = true;
                $inCluster[$i] = true;
            }
        }

        // Un cluster "vero" richiede comunque una massa minima di eventi -
        // due soli eventi vicini per puro caso non bastano a dire "questo
        // è un ciclo automatico" (stesso principio di REGULAR_CYCLE_MIN_EVENTS).
        $clusterSize = count(array_filter($inCluster));
        if ($clusterSize < self::REGULAR_CYCLE_MIN_EVENTS) {
            return [$abnormalEvents, false, null];
        }

        $kept = [];
        foreach ($timestamps as $index => $timestamp) {
            if (! $inCluster[$index]) {
                $kept[] = ['occurred_at' => $timestamp->toIso8601String()];
            }
        }

        return [$kept, true, $medianGapMinutes];
    }

    /**
     * @param  Collection<int, Carbon>  $resumeTimestamps
     */
    /**
     * Trova i 6008 ("unexpected_shutdown") seguiti, prima del prossimo
     * avvio pieno, da una vera ripresa da sospensione - vedi il commento
     * in summarizeComputer(). Un secondo 6008 prima che arrivi un
     * resume/avvio resta "in sospeso" da solo (l'unico plausibile nella
     * pratica: due ibernazioni di fila senza mai riprendere), i precedenti
     * non vengono persi ma restano correttamente non correlati.
     *
     * @param  Collection<int, array<string, mixed>>  $events  già ordinati per questo PC
     * @return list<string> valori grezzi di Time (stessa stringa dell'evento) dei 6008 correlati a un'ibernazione
     */
    private function findHibernateCorrelatedShutdowns(Collection $events): array
    {
        $correlated = [];
        $pendingShutdownTime = null;

        foreach ($events as $event) {
            $type = $event['Type'];

            if ($type === self::UNEXPECTED_SHUTDOWN) {
                $pendingShutdownTime = $event['Time'];

                continue;
            }

            if ($type === self::RESUME && $pendingShutdownTime !== null) {
                $correlated[] = $pendingShutdownTime;
                $pendingShutdownTime = null;

                continue;
            }

            if ($type === self::SHUTDOWN) {
                // Uno spegnimento REGOLARE (6006) dopo il 6008, senza mai
                // un resume in mezzo: la postazione è stata usata e spenta
                // normalmente in quella finestra, il 6008 precedente non
                // era un'ibernazione mai ripresa - resta un'anomalia
                // genuina. Un BOOT invece NON chiude la finestra apposta:
                // il risveglio da un'ibernazione può registrare un avvio
                // (6005) insieme al resume (Event ID 1), quasi nello stesso
                // istante - trattarlo come "sessione nuova" romperebbe
                // esattamente il caso che questa correlazione deve
                // riconoscere.
                $pendingShutdownTime = null;
            }
        }

        return $correlated;
    }

    /**
     * @param  list<array{occurred_at: string}>  $abnormalEvents
     * @param  list<array{type: string, occurred_at: string}>  $anomalyEvents
     * @return array{computer: string, daily_average_hours: float|null, days_with_data: int, abnormal_shutdowns: int, abnormal_shutdown_events: list<array{occurred_at: string}>, still_on: bool, shutdown_pattern: string, windows_events: array{count: int, severity: string, last_event: array{type: string, label: string, occurred_at: string}|null, description: string, recommended_action: string, events: list<array{type: string, label: string, occurred_at: string}>}}
     */
    private function buildComputerSummary(string $computer, ?float $dailyAverageHours, int $daysWithData, array $abnormalEvents, array $anomalyEvents, bool $stillOn, bool $hasRegularCluster, ?float $clusterMedianMinutes): array
    {
        return [
            'computer' => $computer,
            'daily_average_hours' => $dailyAverageHours,
            'days_with_data' => $daysWithData,
            // $abnormalEvents qui è già SOLO gli eventi fuori dal cluster
            // regolare (vedi excludeClusteredEvents()) - il conteggio resta
            // vero e visibile per gli spegnimenti genuinamente isolati,
            // anche in un mese che ha anche un ciclo automatico.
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
            // 'regular_cycle' = è stato trovato ED escluso un cluster
            // regolare per questo PC (vedi excludeClusteredEvents()) - solo
            // informativo/diagnostico, non cambia più la severità: il
            // conteggio sopra è già solo quello reale.
            'shutdown_pattern' => $hasRegularCluster ? 'regular_cycle' : 'irregular',
            // Mediana (minuti) del cluster trovato - null se nessun
            // cluster. Usata da mergeIntoPcDetails() per confermare
            // "questo è davvero il ciclo di ibernazione configurato dalla
            // GPO" confrontandola col timeout vero letto dal bot
            // (richiesto esplicitamente, 16/09/2026), invece di lasciare
            // "regular_cycle" come unica etichetta generica per qualunque
            // causa automatica.
            'shutdown_cluster_median_minutes' => $clusterMedianMinutes,
            'windows_events' => $this->windowsEventsSummary($anomalyEvents),
        ];
    }

    /**
     * "Eventi Windows da verificare" (richiesto esplicitamente, 15/09/2026,
     * ristretto il 16/09/2026 due volte - MAIUSCOLO nella richiesta
     * originale, va rispettato alla lettera): prima solo riavvii inattesi
     * (inferiti), poi anche quelli tolti perché "devono essere solo gli
     * errori di Windows che registra" - oggi contiene SOLO blocchi di
     * sistema/schermo blu (Event ID 1001, BugCheck), l'unico segnale certo
     * e diretto disponibile. MAI spegnimenti anomali (Event ID 6008), che
     * hanno una colonna propria ("Spegnimenti anomali") e un significato
     * preciso (un vero crash del sistema causato da spegnimento). Le due
     * colonne non condividono nessun evento.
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
        $minutesByDay = $this->minutesByDayFromIntervals($intervals);

        if ($minutesByDay === []) {
            return [null, 0];
        }

        $totalHours = array_sum($minutesByDay) / 60;
        $days = count($minutesByDay);

        return [round($totalHours / $days, 1), $days];
    }

    /**
     * @param  list<array{start: Carbon, end: Carbon}>  $intervals
     * @return array<string, int> minuti per giorno di calendario ("2026-09-13" => 60)
     */
    private function minutesByDayFromIntervals(array $intervals): array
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

        return $minutesByDay;
    }

    /**
     * "Ore accensione" ridefinita (15/09/2026, richiesto esplicitamente,
     * "conta le ore effettivo di utilizzo totale mensile... e poi c'è la
     * media giornaliera ma la media non la fa su tutti i giorni del
     * periodo, solo sui giorni in cui è stato contato acceso"): non più
     * "PC fisicamente acceso" (boot->shutdown, vedi summarize() sopra) ma
     * "postazione davvero USATA" - sessione utente sbloccata (Type
     * login/unlock, chiusa da lock/logout/session_end/rdp_disconnect),
     * esattamente le sessioni che windows_activity.ps1 già assembla per
     * "Attività PC" (Add-WifireClosedSession) - qui aggregate per
     * COMPUTER invece che per singolo utente.
     *
     * total_hours = somma di tutti i minuti "in uso" nel periodo (fino ad
     * "adesso" se il mese non è ancora finito, stesso clamp di
     * summarize()). daily_average_hours = total_hours diviso SOLO per il
     * numero di giorni di calendario in cui è stato registrato almeno un
     * minuto d'uso - non per tutti i giorni del periodo/dall'inizio alla
     * fine: 1 ora il 13 + 1 ora il 15 = 2 ore totali, media calcolata su 2
     * giorni (13 e 15), non su 3 (13-14-15).
     *
     * @param  list<array<string, mixed>>  $sessions  sessioni già assemblate dal bot (Computer/Start/End), stesso dato di mergedUserActivityPayload()
     * @return list<array{computer: string, total_hours: float|null, daily_average_hours: float|null, days_with_data: int}>
     */
    public function summarizeUsage(array $sessions, Carbon $periodStart, Carbon $periodEnd): array
    {
        $periodEndClamped = $periodEnd->copy()->min(now());

        return collect($sessions)
            ->filter(fn ($session): bool => is_array($session)
                && filled($session['Computer'] ?? null)
                && filled($session['Start'] ?? null)
                && filled($session['End'] ?? null))
            ->groupBy('Computer')
            ->map(function (Collection $computerSessions, string $computer) use ($periodEndClamped): array {
                $intervals = $computerSessions
                    ->map(function (array $session) use ($periodEndClamped): ?array {
                        $start = Carbon::parse($session['Start'])->min($periodEndClamped);
                        $end = Carbon::parse($session['End'])->min($periodEndClamped);

                        return $end->gt($start) ? ['start' => $start, 'end' => $end] : null;
                    })
                    ->filter()
                    ->values()
                    ->all();

                $minutesByDay = $this->minutesByDayFromIntervals($this->mergeOverlappingIntervals($intervals));
                if ($minutesByDay === []) {
                    return ['computer' => $computer, 'total_hours' => null, 'daily_average_hours' => null, 'days_with_data' => 0];
                }

                $totalHours = round(array_sum($minutesByDay) / 60, 1);
                $daysWithData = count($minutesByDay);

                return [
                    'computer' => $computer,
                    'total_hours' => $totalHours,
                    'daily_average_hours' => round($totalHours / $daysWithData, 1),
                    'days_with_data' => $daysWithData,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Più utenti sulla stessa postazione (es. account condiviso, RDP +
     * sessione locale insieme) possono generare sessioni sovrapposte - una
     * postazione "in uso" da due utenti insieme nella stessa ora conta
     * comunque UNA sola ora di utilizzo, non due: gli intervalli si
     * uniscono prima di sommare i minuti.
     *
     * @param  list<array{start: Carbon, end: Carbon}>  $intervals
     * @return list<array{start: Carbon, end: Carbon}>
     */
    private function mergeOverlappingIntervals(array $intervals): array
    {
        if ($intervals === []) {
            return [];
        }

        usort($intervals, fn (array $a, array $b): int => $a['start']->timestamp <=> $b['start']->timestamp);

        $merged = [$intervals[0]];
        foreach (array_slice($intervals, 1) as $interval) {
            $lastIndex = array_key_last($merged);
            if ($interval['start']->lte($merged[$lastIndex]['end'])) {
                if ($interval['end']->gt($merged[$lastIndex]['end'])) {
                    $merged[$lastIndex]['end'] = $interval['end'];
                }
            } else {
                $merged[] = $interval;
            }
        }

        return $merged;
    }
}
