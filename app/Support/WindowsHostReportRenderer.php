<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Traduce in HTML i dati strutturati inviati dall'agente Windows. Questo è
 * l'unico renderer del report: l'agente non genera più una seconda copia
 * HTML/PDF prima di inviare il pacchetto al gestionale.
 *
 * Usa SOLO i tag che sopravvivono a ReportHtmlSanitizer (niente <div>,
 * niente colori/badge): un tecnico può modificare il report mensile senza
 * che il salvataggio "spogli" questo blocco della sua struttura.
 */
class WindowsHostReportRenderer
{
    /**
     * @param  array<string, mixed>  $payload  MachineReport::payload (il JSON grezzo di monitor.ps1)
     */
    public function render(array $payload): string
    {
        [$rated, $domainOnly] = $this->computeRated($payload);

        $totalRows = count($rated) + count($domainOnly);
        if ($totalRows === 0) {
            return $this->renderPasswordExpiry($payload);
        }

        // I PC senza dati sufficienti - né host con un punteggio vero né
        // dominio-only - vanno in una sezione a parte, come "Password in
        // scadenza": non mischiati alla tabella principale, che mostra solo
        // PC con una valutazione reale.
        $withData = array_values(array_filter($rated, fn (array $item) => $item[2] !== null));
        $withoutData = array_values(array_filter($rated, fn (array $item) => $item[2] === null));

        // Ordine richiesto esplicitamente: password in scadenza, PC (con
        // una valutazione vera), e per ultimi i PC senza dati sufficienti -
        // i meno urgenti da leggere, in fondo. Niente più tabella
        // "Riepilogo PC monitorati" qui - tolta su richiesta esplicita,
        // era ridondante con il grafico fisso "Distribuzione stato PC"
        // (MonitoringReport::pc_status_summary, mai dentro $report->html),
        // che mostra la stessa distribuzione OK/Medio/Critico/N-D.
        // "Presenze e ore rilevate dalle sessioni Windows"
        // (renderUserActivity()) tolta anche lei, su richiesta esplicita:
        // ridondante con la sezione fissa "Presenze per PC"
        // (presenceByUser()), più completa (include anche l'inattività da
        // Zabbix) e mai a rischio di rompersi con una modifica del
        // report - le due sezioni mostravano lo stesso concetto due volte,
        // spesso entrambe vuote quando WEF non è ancora configurato.
        // "Apparati di rete" (renderNetworkDevices()) tolta anche lei, su
        // richiesta esplicita - stessa idea di "Sicurezza e rete": un dato
        // tecnico utile a chi gestisce il cliente, non da mandare nel
        // report che il cliente riceve - vedi networkDevices() e la
        // sezione fissa MonitoringReport::network_devices_summary.
        $html = $this->renderPasswordExpiry($payload);
        $html .= $this->renderTable($withData);
        $html .= $this->renderUnavailableSection($withoutData, $domainOnly);

        return $html;
    }

    /**
     * Conteggi PC per stato (ok/medium/critical/nd, totale) - non HTML: per
     * il grafico a torta fisso della pagina/stampa (MonitoringReport::
     * pc_status_summary), che deve restare uguale qualunque cosa un
     * tecnico modifichi nel testo del report. Stessa logica di
     * renderSummary(), esposta qui in forma di dati puri.
     *
     * @param  array<string, mixed>  $payload
     * @return array{total: int, ok: int, medium: int, critical: int, nd: int}
     */
    public function summaryCounts(array $payload): array
    {
        [$rated, $domainOnly] = $this->computeRated($payload);

        $scores = collect($rated)->pluck(2);

        return [
            'total' => count($rated) + count($domainOnly),
            'ok' => $scores->filter(fn (?int $score) => $score === 5)->count(),
            'medium' => $scores->filter(fn (?int $score) => $score !== null && $score >= 3 && $score <= 4)->count(),
            'critical' => $scores->filter(fn (?int $score) => $score !== null && $score <= 2)->count(),
            'nd' => $scores->filter(fn (?int $score) => $score === null)->count() + count($domainOnly),
        ];
    }

    /** @return list<array<string, string>> */
    public function healthDetails(array $payload): array
    {
        [$rated] = $this->computeRated($payload);

        return collect($rated)->filter(fn (array $item): bool => $item[2] !== null)
            ->map(fn (array $item): array => $this->healthRow($item[0], $item[1], (int) $item[2], $item[3]))
            ->values()->all();
    }

    /** @return list<array{name: string, description: string, last_access: string}> */
    public function unavailableDetails(array $payload): array
    {
        [$rated, $domainOnly] = $this->computeRated($payload);

        // Testo unificato (15/09/2026, richiesto esplicitamente): "I dati
        // della postazione non sono sufficienti per una valutazione
        // completa nel periodo." - stesso concetto di "dati mancanti"
        // della tabella Salute PC, sia per un PC irraggiungibile ORA sia
        // per uno mai raggiunto (la differenza resta comunque leggibile
        // in "Ultimo accesso": N/D per il primo caso, una data per il
        // secondo).
        $missingDataDescription = 'I dati della postazione non sono sufficienti per una valutazione completa nel periodo.';

        $unavailable = collect($rated)
            ->filter(fn (array $item): bool => $item[2] === null)
            ->map(fn (array $item): array => [
                'name' => (string) (data_get($item[0], 'name') ?: data_get($item[0], 'host') ?: 'PC'),
                'description' => $missingDataDescription,
                'last_access' => 'N/D',
            ]);

        return $unavailable->concat(collect($domainOnly)->map(fn (array $pc): array => [
            'name' => (string) (data_get($pc, 'Name') ?: data_get($pc, 'Host') ?: 'PC'),
            'description' => $missingDataDescription,
            'last_access' => $this->formatDotNetDate(data_get($pc, 'LastLogonDate')),
        ]))->values()->all();
    }

    /**
     * Quanti PC hanno una media giornaliera di attività (da Zabbix: PC
     * raggiungibile/acceso, dal primo del mese al giorno della scansione -
     * vedi ZabbixApiService::findActivityHoursForGroup()) in ciascuna
     * fascia oraria - non HTML: per il grafico (a barre, non a torta)
     * fisso della pagina/stampa (MonitoringReport::activity_summary). Un PC
     * senza il dato (Zabbix non ha il trigger giusto per lui) finisce nel
     * bucket 'nd', non viene escluso dal conteggio.
     *
     * @param  array<string, mixed>  $payload
     * @return array{buckets: array<string, int>, average: float|null}
     */
    public function activityHistogram(array $payload): array
    {
        $userActivity = $this->userActivity($payload);
        $totals = data_get($userActivity, 'totals', []);
        if (is_array($totals) && $totals !== []) {
            $buckets = ['0-2h' => 0, '2-4h' => 0, '4-6h' => 0, '6-8h' => 0, '8h+' => 0, 'N/D' => 0];
            $averages = [];

            foreach ($totals as $total) {
                $dailyAverage = data_get($total, 'DailyAverageHours');
                if (! is_numeric($dailyAverage)) {
                    $buckets['N/D']++;

                    continue;
                }

                $dailyAverage = (float) $dailyAverage;
                $averages[] = $dailyAverage;
                $bucket = match (true) {
                    $dailyAverage < 2 => '0-2h',
                    $dailyAverage < 4 => '2-4h',
                    $dailyAverage < 6 => '4-6h',
                    $dailyAverage < 8 => '6-8h',
                    default => '8h+',
                };
                $buckets[$bucket]++;
            }

            return [
                'buckets' => $buckets,
                'average' => $averages === [] ? null : round(array_sum($averages) / count($averages), 1),
                'source' => 'windows_sessions',
            ];
        }

        [$rated] = $this->computeRated($payload);

        $buckets = ['0-2h' => 0, '2-4h' => 0, '4-6h' => 0, '6-8h' => 0, '8h+' => 0, 'N/D' => 0];
        $averages = [];

        foreach ($rated as $item) {
            $dailyAverage = data_get($item[0], 'metrics.activity.daily_average');
            if (! is_numeric($dailyAverage)) {
                $buckets['N/D']++;

                continue;
            }

            $dailyAverage = (float) $dailyAverage;
            $averages[] = $dailyAverage;
            $bucket = match (true) {
                $dailyAverage < 2 => '0-2h',
                $dailyAverage < 4 => '2-4h',
                $dailyAverage < 6 => '4-6h',
                $dailyAverage < 8 => '6-8h',
                default => '8h+',
            };
            $buckets[$bucket]++;
        }

        return [
            'buckets' => $buckets,
            'average' => $averages === [] ? null : round(array_sum($averages) / count($averages), 1),
            'source' => 'computer_uptime',
        ];
    }

    /**
     * Stessa idea di activityHistogram() (fasce orarie + media), ma
     * calcolata direttamente dalle sessioni UNITE di tutte le macchine del
     * cliente (UpdateMonthlyMonitoringReport::mergedUserActivityPayload()),
     * non dal campo "totals" del payload - quello arriva da UNA SOLA
     * macchina (quella che ha innescato l'aggiornamento): con l'agente
     * per-PC la media finiva quasi sempre vicina a zero, perché mediava
     * solo le poche sessioni di un singolo PC invece di tutto il cliente
     * (bug reale, segnalato: "non funziona la tabella ore"). Stesso filtro
     * "sessioni da 0 minuti" di presenceSummaryForUser() - stesso rumore,
     * stesso motivo.
     *
     * @param  array<string, mixed>  $payload
     * @return array{buckets: array<string, int>, average: float|null, source: string}
     */
    public function activityHistogramFromSessions(array $payload): array
    {
        $activity = $this->userActivity($payload);
        $sessions = data_get($activity, 'sessions', []);
        $sessions = is_array($sessions) ? $sessions : [];

        $byUser = [];
        foreach ($sessions as $session) {
            $user = (string) (data_get($session, 'User') ?: null);
            $minutes = (int) data_get($session, 'Minutes', 0);
            $start = data_get($session, 'Start');
            if ($user === '' || $minutes === 0 || $start === null || $this->isServiceOrSystemAccount($user)) {
                continue;
            }

            $day = $this->localTime($start)->toDateString();
            $byUser[$user]['days'][$day] = true;
            $byUser[$user]['minutes'] = ($byUser[$user]['minutes'] ?? 0) + $minutes;
        }

        $buckets = ['0-2h' => 0, '2-4h' => 0, '4-6h' => 0, '6-8h' => 0, '8h+' => 0, 'N/D' => 0];
        $averages = [];
        foreach ($byUser as $data) {
            $daysCount = count($data['days']);
            if ($daysCount === 0) {
                $buckets['N/D']++;

                continue;
            }

            $dailyAverage = round(($data['minutes'] / 60) / $daysCount, 2);
            $averages[] = $dailyAverage;
            $bucket = match (true) {
                $dailyAverage < 2 => '0-2h',
                $dailyAverage < 4 => '2-4h',
                $dailyAverage < 6 => '4-6h',
                $dailyAverage < 8 => '6-8h',
                default => '8h+',
            };
            $buckets[$bucket]++;
        }

        return [
            'buckets' => $buckets,
            'average' => $averages === [] ? null : round(array_sum($averages) / count($averages), 1),
            'source' => 'windows_sessions',
        ];
    }

    /**
     * Nomi Windows noti che NON sono persone - account di sistema, di
     * servizio, o creati automaticamente (l'installazione di Windows,
     * l'anteprima di login/desktop). "Presenze per utente" li mostrava
     * come se fossero dipendenti reali, decine di righe quasi identiche
     * senza nessun valore informativo per chi legge il report - richiesto
     * esplicitamente ("troppo confusionaria"). Confrontato sulla parte
     * dopo l'ultimo '\' (il dominio davanti cambia da cliente a cliente),
     * case-insensitive.
     */
    private const KNOWN_NON_HUMAN_ACCOUNTS = [
        'administrator', 'guest', 'defaultaccount', 'wdagutilityaccount',
        'defaultuser0', 'krbtgt', 'iis_iusrs', 'system', 'local service',
        'network service', 'anonymous logon',
    ];

    /**
     * Oltre alla lista sopra: gli account macchina finiscono sempre con
     * '$' (es. "DOMINIO\PC-01$"), "DWM-"/"UMFD-" sono gli account interni
     * di Windows per il compositing desktop/UAC, e "*_tmp_XXXXX" è il
     * profilo temporaneo creato da Lenovo Vantage/Windows Update durante
     * l'installazione di un driver (segnalato: decine di
     * "lenovo_tmp_dwtnOAWA" ecc. mai una persona reale).
     */
    private function isServiceOrSystemAccount(string $user): bool
    {
        $local = strtolower(str_contains($user, '\\') ? substr($user, strrpos($user, '\\') + 1) : $user);

        return str_ends_with($local, '$')
            || str_starts_with($local, 'dwm-')
            || str_starts_with($local, 'umfd-')
            || preg_match('/_tmp_[a-z0-9]+$/', $local) === 1
            || in_array($local, self::KNOWN_NON_HUMAN_ACCOUNTS, true);
    }

    /** @return array<string, mixed> */
    private function userActivity(array $payload): array
    {
        $activity = data_get($payload, 'data.user_activity', []);
        if (is_array($activity) && array_is_list($activity) && isset($activity[0]) && is_array($activity[0])) {
            $activity = $activity[0];
        }

        return is_array($activity) ? $activity : [];
    }

    /**
     * Presenze/inattività per UTENTE (non HTML, non per PC): per la sezione
     * fissa "Presenze per utente" della pagina/stampa (MonitoringReport::
     * presence_summary), mai dentro $report->html - con 30 PC su un mese
     * intero le sessioni/eventi diventano centinaia di righe (verificato
     * con dati reali, un report da 30 PC ne genera oltre 800 in tutto),
     * troppe per stare all'inizio del corpo che il tecnico modifica, prima
     * di Salute PC/Problemi.
     *
     * Raggruppata per utente invece che per PC (richiesto esplicitamente:
     * "per utente è più comodo") - una persona che lavora su più PC ora ha
     * una sola riga con tutte le sue sessioni, il PC compare per ogni
     * singola voce dentro `entries` invece di essere la chiave principale.
     * Solo le SESSIONI (login/sblocco → logout/blocco/spegnimento) hanno un
     * utente vero: gli eventi di sistema senza utente noto (spegnimento
     * anomalo, periodi di inattività Zabbix - PC spento/irraggiungibile)
     * restano fuori da questa vista, sono un concetto per PC, non per
     * persona - restano comunque nella descrizione di ogni PC nella
     * tabella "Salute PC" (vedi zabbixInactivitySummary()).
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{
     *     user: string,
     *     first: string,
     *     last: string,
     *     total_hours: string,
     *     daily_average: string,
     *     quality_label: string,
     *     quality_tier: string,
     *     entries: list<array{pc: string, start: string, end: string, duration: string, quality: string}>,
     * }>
     */
    public function presenceByUser(array $payload): array
    {
        $activity = $this->userActivity($payload);
        $sessions = data_get($activity, 'sessions', []);
        $sessions = is_array($sessions) ? $sessions : [];

        // Intervalli REALI di inattività (mouse/tastiera fermi), dal
        // trigger Zabbix "Inattività prolungata" - vedi
        // ZabbixApiService::findIdleIntervalsForGroup() e
        // UpdateMonthlyMonitoringReport::mergedZabbixIdleIntervals(). Solo
        // dove Zabbix è configurato per quel PC: altrimenti
        // presenceSummaryForUser() ripiega sulla stima dai buchi tra
        // sessioni, come prima.
        $idleIntervalsByHost = data_get($payload, 'data.zabbix_idle_intervals', []);
        $idleIntervalsByHost = is_array($idleIntervalsByHost) ? $idleIntervalsByHost : [];

        $byUser = [];
        foreach ($sessions as $session) {
            $user = (string) (data_get($session, 'User') ?: null);
            if ($user === '' || $this->isServiceOrSystemAccount($user)) {
                continue;
            }
            $byUser[$user][] = [
                'time' => (string) data_get($session, 'Start', ''),
                'pc' => (string) (data_get($session, 'Computer') ?: 'PC'),
                'start' => data_get($session, 'Start'),
                'end' => data_get($session, 'End'),
                'minutes' => (int) data_get($session, 'Minutes', 0),
                'complete' => data_get($session, 'Complete') === true,
            ];
        }

        return collect($byUser)
            ->map(fn (array $entries, string $user): array => $this->presenceSummaryForUser($user, $entries, $idleIntervalsByHost))
            // Se dopo i filtri (sessioni da 0 minuti, giorni sotto la soglia
            // minima) non resta più nessuna sessione, la riga non deve
            // comparire affatto - altrimenti resta una riga "fantasma" con
            // ogni colonna a N/D, priva di senso (segnalato: "perché c'è
            // questa cosa così").
            ->reject(fn (array $summary) => empty($summary['entries']))
            ->values()
            ->sortBy('user')
            ->values()
            ->all();
    }

    /**
     * Un giorno con meno di questi minuti totali (per utente) è rumore -
     * sblocchi isolati, un accesso di un minuto per controllare qualcosa -
     * non "presenza al lavoro": richiesto esplicitamente di non mostrarlo
     * affatto nel report.
     */
    private const MIN_DAY_MINUTES = 60;

    /**
     * Un giorno con più di queste ore (per utente) è quasi certamente una
     * sessione rimasta aperta per errore (PC lasciato loggato tutta la
     * notte, es. 17h in un giorno), non ore lavorate reali. In un primo
     * tempo restava visibile con un avviso "escluso dal totale" - tolto su
     * richiesta esplicita: un numero palesemente sbagliato in un report
     * che deve "controllare se le persone lavorano o no" toglie
     * credibilità a tutto il resto. Stesso trattamento del giorno sotto la
     * soglia minima: il giorno intero sparisce.
     */
    private const MAX_DAY_MINUTES = 600;

    /**
     * @param  list<array{time: string, pc: string, start: mixed, end: mixed, minutes: int, complete: bool}>  $rawEntries
     * @param  array<string, list<array{started_at: string, minutes: int}>>  $idleIntervalsByHost  da ZabbixApiService::findIdleIntervalsForGroup() - vuoto se Zabbix non configurato
     * @return array{user: string, first: string, last: string, total_hours: string, daily_average: string, inactivity: string, inactivity_tier: string, quality_label: string, quality_tier: string, days: list<array{date: string, date_label: string, first_login: string, last_logout: string, worked: string, inactivity: string, inactivity_tier: string, inactivity_source: string}>, entries: list<array{pc: string, start: string, end: string, duration: string, quality: string}>}
     */
    private function presenceSummaryForUser(string $user, array $rawEntries, array $idleIntervalsByHost = []): array
    {
        // Sessioni da 0 minuti (sblocchi/accessi ravvicinati che si
        // chiudono a vicenda quasi subito - "nuovo_evento_inizio" in
        // windows_activity.ps1): rumore segnalato dall'utente, niente
        // presenza reale da mostrare, tolte prima di contare/mostrare.
        // ->timezone('Europe/Rome'): l'agente manda gli orari delle sessioni
        // in UTC (windows_activity.ps1, ToUniversalTime()) - senza questa
        // conversione sia il giorno di raggruppamento sia gli orari
        // mostrati risultavano indietro di 2 ore rispetto all'Italia
        // (segnalato: "i giorni corretti, gli orari no").
        $withDay = collect($rawEntries)
            ->reject(fn (array $entry) => $entry['minutes'] === 0)
            ->sortBy('time')
            ->values()
            ->map(fn (array $entry) => [...$entry, 'day' => $entry['start'] !== null ? $this->localTime($entry['start'])->toDateString() : null]);

        $minutesByDay = $withDay->groupBy('day')->map(fn ($entries) => (int) $entries->sum('minutes'));

        // Giorno sotto la soglia minima (rumore) O sopra il tetto (quasi
        // certamente un logout mancato, es. 17h in un giorno - non un dato
        // vero su cui basare un controllo di presenza): il giorno intero
        // non compare nel report. Prima restava visibile con una nota,
        // ma un numero palesemente sbagliato in un report che deve
        // "controllare se le persone lavorano o no" toglie credibilità a
        // tutto il resto (segnalato esplicitamente) - meglio ometterlo che
        // mostrarlo.
        $excludedDays = $minutesByDay
            ->filter(fn (int $minutes) => $minutes < self::MIN_DAY_MINUTES || $minutes > self::MAX_DAY_MINUTES)
            ->keys();
        $sorted = $withDay
            ->reject(fn (array $entry) => $entry['day'] === null || $excludedDays->contains($entry['day']))
            ->values();

        $totalMinutes = (int) $sorted->sum('minutes');
        $daysWithSessions = $sorted->pluck('day')->unique()->count();
        $sessionsTotal = $sorted->count();
        $sessionsIncomplete = $sorted->where('complete', false)->count();

        $times = $sorted->pluck('start')->filter()->map(fn (mixed $value) => $this->localTime($value));

        // Riepilogo giorno per giorno: primo accesso, ultimo accesso, ore
        // lavorate e inattività - richiesto esplicitamente ("a fine dei
        // giorni ci deve essere colonne riassuntive del giorno"), invece
        // del solo elenco di sessioni grezze (troppe righe quasi
        // identiche, "troppo confusionaria"). Inattività REALE (mouse/
        // tastiera fermi, dal trigger Zabbix - vedi
        // findIdleIntervalsForGroup()) quando il/i PC di quel giorno hanno
        // questo dato disponibile; altrimenti si ripiega sulla STIMA: la
        // parte della giornata (dal primo accesso all'ultimo) NON coperta
        // da nessuna sessione attiva - blocco schermo (anche quello
        // automatico della nostra policy NIS2, LockAfterSeconds), pausa,
        // disconnessione: non importa il motivo, ogni "buco" conta
        // (richiesto esplicitamente: "fa il logout... poi rifarà il
        // login"). "Sostituirla quando disponibile" - richiesto
        // esplicitamente, non affiancarla.
        $dayStats = $sorted->groupBy('day')->map(function ($dayEntries, string $day) use ($idleIntervalsByHost) {
            $dayTimes = $dayEntries->pluck('start')->filter()->map(fn (mixed $value) => $this->localTime($value));
            $dayEndTimes = $dayEntries->map(fn (array $entry) => $this->localTime($entry['end'] ?? $entry['start']));
            $firstLogin = $dayTimes->min();
            $lastLogout = $dayEndTimes->max();
            $workedMinutes = (int) $dayEntries->sum('minutes');

            $hosts = $dayEntries->pluck('pc')->unique()->values();
            $hasRealIdleData = $firstLogin && $lastLogout && $hosts->isNotEmpty()
                && $hosts->every(fn (string $pc) => array_key_exists($pc, $idleIntervalsByHost));

            if ($hasRealIdleData) {
                $inactiveMinutes = $this->overlapIdleMinutes($idleIntervalsByHost, $hosts, $firstLogin, $lastLogout);
                $inactivitySource = 'zabbix';
            } else {
                $spanMinutes = $firstLogin && $lastLogout ? max(0, (int) round(($lastLogout->getTimestamp() - $firstLogin->getTimestamp()) / 60)) : 0;
                $inactiveMinutes = max(0, $spanMinutes - $workedMinutes);
                $inactivitySource = 'estimated';
            }

            return [
                'date' => $day,
                'inactivity_source' => $inactivitySource,
                'first_login' => $firstLogin,
                'last_logout' => $lastLogout,
                'worked_minutes' => $workedMinutes,
                'inactive_minutes' => $inactiveMinutes,
            ];
        })->sortKeys()->values();

        $days = $dayStats->map(fn (array $day) => [
            'date' => $day['date'],
            'date_label' => Carbon::parse($day['date'])->translatedFormat('l j F Y'),
            'first_login' => $day['first_login']?->format('H:i') ?? '-',
            'last_logout' => $day['last_logout']?->format('H:i') ?? '-',
            'worked' => $this->formatMinutes($day['worked_minutes']),
            'inactivity' => $this->formatMinutes($day['inactive_minutes']),
            // Colore a colpo d'occhio (richiesto esplicitamente, tabella
            // "troppo confusionaria"): fino a mezz'ora di buchi in un
            // giorno è normale (pause, un blocco veloce), oltre le 2 ore
            // merita un'occhiata.
            'inactivity_tier' => match (true) {
                $day['inactive_minutes'] <= 30 => 'ok',
                $day['inactive_minutes'] <= 120 => 'medium',
                default => 'critical',
            },
            // 'zabbix' = mouse/tastiera davvero fermi (trigger Zabbix);
            // 'estimated' = stima dai buchi tra sessioni, quando Zabbix non
            // è configurato per questo PC - mostrato in chiaro nel report,
            // non c'è motivo di far credere che sia lo stesso dato.
            'inactivity_source' => $day['inactivity_source'],
        ])->values()->all();

        $inactivityMinutes = (int) $dayStats->sum('inactive_minutes');

        // Valutazione a parole invece della frazione grezza "X/Y complete" -
        // richiesto esplicitamente, più immediata da leggere a colpo
        // d'occhio (stesso principio dei quadrati di rating della tabella
        // "Salute PC"). La frazione resta comunque tra parentesi per chi
        // vuole il dettaglio esatto.
        $qualityTier = match (true) {
            $sessionsTotal === 0 => 'nd',
            $sessionsIncomplete === 0 => 'ok',
            $sessionsIncomplete < $sessionsTotal / 2 => 'medium',
            default => 'critical',
        };
        $qualityWord = match ($qualityTier) {
            'ok' => 'Regolare',
            'medium' => 'Buono',
            'critical' => 'Da verificare',
            default => 'N/D',
        };

        return [
            'user' => $user,
            'first' => $times->isEmpty() ? 'N/D' : $times->min()->translatedFormat('d/m/Y'),
            'last' => $times->isEmpty() ? 'N/D' : $times->max()->translatedFormat('d/m/Y'),
            'total_hours' => $totalMinutes > 0 ? $this->formatMinutes($totalMinutes) : 'N/D',
            'daily_average' => $daysWithSessions > 0 ? $this->formatMinutes((int) round($totalMinutes / $daysWithSessions)) : 'N/D',
            'inactivity' => $daysWithSessions > 0 ? $this->formatMinutes($inactivityMinutes) : 'N/D',
            // Stessa soglia di inactivity_tier per giorno, applicata alla
            // MEDIA giornaliera (il totale del periodo da solo crescerebbe
            // sempre con più giorni, non direbbe nulla sull'abitudine).
            'inactivity_tier' => match (true) {
                $daysWithSessions === 0 => 'nd',
                ($inactivityMinutes / $daysWithSessions) <= 30 => 'ok',
                ($inactivityMinutes / $daysWithSessions) <= 120 => 'medium',
                default => 'critical',
            },
            'quality_label' => $sessionsTotal > 0 ? "{$qualityWord} (".($sessionsTotal - $sessionsIncomplete)."/{$sessionsTotal})" : 'N/D',
            'quality_tier' => $qualityTier,
            'days' => $days,
            'entries' => $sorted->map(fn (array $entry): array => [
                'pc' => $entry['pc'],
                'start' => $entry['start'] !== null ? $this->localTime($entry['start'])->translatedFormat('d/m/Y H:i') : '-',
                'end' => $entry['end'] !== null ? $this->localTime($entry['end'])->translatedFormat('d/m/Y H:i') : '-',
                'duration' => $this->formatMinutes($entry['minutes']),
                'quality' => $entry['complete'] ? 'Completa' : 'Incompleta',
            ])->values()->all(),
        ];
    }

    /**
     * L'agente (windows_activity.ps1) e Zabbix mandano gli orari sempre in
     * UTC (ToUniversalTime()/formato con offset esplicito) - il server
     * tiene le date in UTC (config app.timezone), quindi senza questa
     * conversione ogni orario mostrato risultava indietro di 2 ore
     * rispetto all'Italia (segnalato dall'utente: "i giorni corretti, gli
     * orari no"). Usare SOLO su valori confermati UTC (con 'Z' o offset
     * esplicito) - non su valori già locali senza fuso (es.
     * FirstUnlockToday/LastUnlockToday), che verrebbero spostati di nuovo
     * per errore.
     */
    private function localTime(mixed $value): Carbon
    {
        return Carbon::parse($value)->timezone('Europe/Rome');
    }

    /**
     * Minuti di inattività REALE (Zabbix) che ricadono dentro
     * [$firstLogin, $lastLogout] per uno o più PC dello stesso giorno -
     * un intervallo che iniziasse prima del primo accesso o finisse dopo
     * l'ultimo logout viene tagliato ai bordi della giornata lavorativa
     * (non ha senso contare inattività quando la persona non aveva ancora
     * fatto login).
     *
     * @param  array<string, list<array{started_at: string, minutes: int}>>  $idleIntervalsByHost
     * @param  Collection<int, string>  $hosts
     */
    private function overlapIdleMinutes(array $idleIntervalsByHost, Collection $hosts, Carbon $firstLogin, Carbon $lastLogout): int
    {
        $minutes = 0;
        foreach ($hosts as $host) {
            foreach ($idleIntervalsByHost[$host] ?? [] as $interval) {
                $start = $this->localTime($interval['started_at']);
                $end = $start->clone()->addMinutes((int) $interval['minutes']);
                $overlapStart = $start->max($firstLogin);
                $overlapEnd = $end->min($lastLogout);
                if ($overlapEnd->greaterThan($overlapStart)) {
                    $minutes += (int) round(($overlapEnd->getTimestamp() - $overlapStart->getTimestamp()) / 60);
                }
            }
        }

        return $minutes;
    }

    private function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        return $hours > 0 ? "{$hours}h {$remaining}m" : "{$remaining}m";
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{0: list<array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: int|null, 3: string}>, 1: list<array<string, mixed>>}
     */
    private function computeRated(array $payload): array
    {
        $hosts = $this->buildHosts($payload);
        $problems = data_get($payload, 'data.zabbix_problems', []);

        $rated = [];
        foreach ($hosts as $host) {
            $hostProblems = $this->problemsForHost($problems, (string) data_get($host, 'hostid'));
            [$score, $label] = $this->rating($host, $hostProblems);
            $rated[] = [$host, $hostProblems, $score, $label];
        }

        // PC noti al dominio (Active Directory) ma senza nessun dato -
        // nemmeno tentato, o mai raggiunto in nessuno dei due modi (Zabbix,
        // raccolta diretta).
        $domainOnly = $this->domainOnlyComputers($payload, $rated);

        return [$rated, $domainOnly];
    }

    /**
     * Il meglio dei due mondi, PC per PC: nessuno dei due sistemi da solo
     * copre tutto il parco macchine di un cliente reale (Zabbix richiede un
     * suo agente configurato correttamente su ogni PC, spesso non lo è;
     * la raccolta diretta via WMI/CIM richiede WinRM raggiungibile, spesso
     * non abilitato sulle workstation). Per ogni PC: se il nostro bot lo ha
     * raggiunto via WinRM in questo ciclo, quello vince sempre (dato più
     * fresco, raccolto in questo stesso momento). Altrimenti, se Zabbix ha
     * per quello stesso PC dati REALI (non 'no_telemetry', vedi
     * ZabbixApiService::findMetricsForHostId) li usa come ripiego, invece
     * di mostrare N/D quando in realtà un dato vero esisteva altrove. Un
     * host Zabbix senza alcun corrispondente nella raccolta WinRM (PC
     * risultato offline al ping in questo ciclo) resta comunque in elenco
     * con i suoi dati Zabbix, per non perderlo.
     *
     * @return list<array<string, mixed>>
     */
    private function buildHosts(array $payload): array
    {
        $remoteMetrics = data_get($payload, 'data.remote_metrics.0.value', []);
        // Switch/AP/firewall/router (interfaccia SNMP, non Agente Zabbix -
        // vedi ZabbixApiService::findAllHostsInGroup) non sono PC: non
        // avranno mai CPU/RAM/disco stile Windows, quindi finirebbero
        // sempre e solo nella sezione "senza dati" di questa tabella, senza
        // motivo (non è un guasto, semplicemente non sono macchine Windows).
        $zabbixHosts = collect(data_get($payload, 'data.zabbix_hosts', []))
            ->filter(fn (array $host): bool => ($host['is_network_device'] ?? false) !== true)
            ->unique(fn (array $host): string => (string) (data_get($host, 'hostid') ?: $this->normalizeHostKey((string) (data_get($host, 'name') ?: data_get($host, 'host')))))
            ->values()
            ->all();

        if (blank($remoteMetrics) && blank($zabbixHosts)) {
            return [$this->fallbackHostFromDisk($payload)];
        }

        $passwordExpiry = data_get($payload, 'data.password_expiry.0.value', []);
        $zabbixByKey = collect($zabbixHosts)->keyBy(
            fn (array $host) => $this->normalizeHostKey((string) (data_get($host, 'name') ?: data_get($host, 'host') ?: ''))
        );

        $hosts = [];
        $handledKeys = [];
        foreach ($remoteMetrics as $metrics) {
            $key = $this->normalizeHostKey((string) (data_get($metrics, 'Host') ?: data_get($metrics, 'Name') ?: ''));
            $handledKeys[] = $key;

            $zabbixHost = $zabbixByKey->get($key);
            $zabbixHasRealData = $zabbixHost !== null && data_get($zabbixHost, 'metrics.no_telemetry') !== true;
            $reachableByUs = (bool) data_get($metrics, 'Reachable', false);

            $hosts[] = (! $reachableByUs && $zabbixHasRealData)
                ? $this->withMonitoringOnlySourceMark($zabbixHost)
                // Unione vera bot<->Zabbix campo per campo (richiesto
                // esplicitamente, 16/09/2026: "deve essere una unione e non
                // un distacco - il bot manda i dati, se nel report manca un
                // dato cerca in Zabbix, se non lo trova N/D, idem
                // viceversa"): quando il bot (fonte primaria, dato più
                // fresco) non ha un campo per questo PC, si ripiega sullo
                // stesso campo di Zabbix per lo stesso host invece di
                // mostrare subito N/D - vedi $zabbixFallback dentro
                // hostFromRemoteMetrics(). La CPU resta un caso speciale
                // (soglia 25%, non solo "manca"), vedi
                // cpuUsedPercentCrossCheckedWithZabbix().
                : $this->hostFromRemoteMetrics($metrics, $passwordExpiry, [
                    'activity' => data_get($zabbixHost, 'metrics.activity'),
                    'cpu_used_percent' => data_get($zabbixHost, 'metrics.cpu_used_percent'),
                    'ram_used_percent' => data_get($zabbixHost, 'metrics.ram_used_percent'),
                    'disk_free_percent' => data_get($zabbixHost, 'metrics.disk_free_percent'),
                    'network_speed' => data_get($zabbixHost, 'metrics.network_speed'),
                ]);
        }

        foreach ($zabbixHosts as $zabbixHost) {
            $key = $this->normalizeHostKey((string) (data_get($zabbixHost, 'name') ?: data_get($zabbixHost, 'host') ?: ''));
            if (! in_array($key, $handledKeys, true)) {
                $hosts[] = $this->withMonitoringOnlySourceMark($zabbixHost);
            }
        }

        return $hosts;
    }

    /**
     * @param  array<string, mixed>  $host
     * @return array<string, mixed>
     */
    private function withMonitoringOnlySourceMark(array $host): array
    {
        // Solo un flag, MAI il nome stesso: 'name'/'host' restano puliti
        // apposta perché DeviceUptimeAnalyzer::mergeIntoPcDetails() li usa
        // per abbinare questa riga agli eventi avvio/spegnimento dello
        // stesso PC (per nome) - un nome alterato qui romperebbe quel
        // match per OGNI PC che arriva solo dal monitoraggio di rete (bug
        // reale, trovato subito in test). Il simbolo va aggiunto solo nel
        // testo finale mostrato (renderHostRow()/healthRow()), mai nella
        // chiave usata per confronti interni.
        $host['monitoring_only_source'] = true;

        return $host;
    }

    /**
     * Confronta i nomi macchina tra le due fonti (raccolta WinRM e Zabbix)
     * ignorando maiuscole/minuscole e un eventuale suffisso di dominio DNS
     * (pc.devivo.lan -> pc), che una delle due fonti può avere e l'altra no.
     *
     * Per i valori Zabbix, PREFERISCE 'name' a 'host' (16/09/2026, richiesto
     * esplicitamente: "diciamo a Zabbix di prendere il nome corretto"): il
     * campo 'host' è l'identificativo TECNICO usato dagli item/trigger
     * dell'agente Zabbix attivo per il proprio host - rinominarlo per farlo
     * combaciare con l'hostname reale rompe la corrispondenza con l'agente
     * (verificato per davvero: gli host diventavano tutti "non disponibili"
     * appena rinominato 'host'). 'name' invece è solo l'etichetta
     * visualizzata, libera da rinominare senza alcun effetto sul
     * monitoraggio - è lì che va scritto l'hostname reale (via un item WMI
     * dedicato, "Windows: Real computer name"), non in 'host'.
     */
    private function normalizeHostKey(string $value): string
    {
        return strtolower(explode('.', $value)[0] ?? $value);
    }

    /**
     * Uppercase, senza separatori (":"/"-"/"."), sempre 12 caratteri
     * esadecimali o null - stesso formato di ZabbixApiService::
     * normalizedMacAddress(), così un PC raggiunto dall'agente WiFire e lo
     * stesso PC visto da Zabbix si confrontano alla pari per identificativo
     * invece che per nome (che può differire/essere rinominato tra le due
     * fonti - richiesto esplicitamente, 16/09/2026). Pubblico: usato anche
     * da script di verifica manuale (tinker) fuori da questa classe.
     */
    public static function normalizedMacAddress(string $value): ?string
    {
        $normalized = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $value) ?? '');

        return strlen($normalized) === 12 ? $normalized : null;
    }

    /**
     * PC che compaiono nell'inventario di dominio (Active Directory) ma non
     * hanno nessuna riga già coperta da $rated (né Zabbix né raccolta
     * diretta): niente dato di CPU/RAM/disco per loro, solo quello che
     * Active Directory sa - nome, sistema operativo, ultimo accesso.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: int|null, 3: string}>  $rated
     * @return list<array<string, mixed>>
     */
    private function domainOnlyComputers(array $payload, array $rated): array
    {
        $computers = data_get($payload, 'data.computers_all.0.value', []);
        if ($computers === []) {
            return [];
        }

        $ratedKeys = collect($rated)->map(
            fn (array $item) => $this->normalizeHostKey((string) (data_get($item[0], 'host') ?: data_get($item[0], 'name') ?: ''))
        )->all();

        return array_values(array_filter($computers, function (array $pc) use ($ratedKeys): bool {
            $name = $this->normalizeHostKey((string) (data_get($pc, 'Name') ?: ''));
            $host = $this->normalizeHostKey((string) (data_get($pc, 'Host') ?: ''));

            return ! in_array($name, $ratedKeys, true) && ! in_array($host, $ratedKeys, true);
        }));
    }

    /**
     * @param  array<int, array<string, mixed>>  $passwordExpiry
     * @param  array{activity?: mixed, cpu_used_percent?: mixed, ram_used_percent?: mixed, disk_free_percent?: mixed, network_speed?: mixed}  $zabbixFallback
     */
    private function hostFromRemoteMetrics(array $metrics, array $passwordExpiry, array $zabbixFallback = []): array
    {
        $reachable = (bool) data_get($metrics, 'Reachable', false);
        $ip = data_get($metrics, 'IPAddress');
        $loggedOnUser = data_get($metrics, 'LoggedOnUser');
        $totalRam = data_get($metrics, 'RamTotalBytes');
        $freeRam = data_get($metrics, 'RamFreeBytes');
        $diskTotal = data_get($metrics, 'DiskTotalBytes');
        $diskFree = data_get($metrics, 'DiskFreeBytes');

        // Unione bot<->Zabbix campo per campo: il bot vince sempre quando
        // ha il dato, altrimenti si ripiega su Zabbix per lo stesso PC
        // prima di arrendersi a N/D (richiesto esplicitamente, 16/09/2026).
        $diskFreePercent = data_get($metrics, 'DiskFreePercent');
        $diskFreePercent = is_numeric($diskFreePercent) ? $diskFreePercent : ($zabbixFallback['disk_free_percent'] ?? null);

        $ramUsedPercent = data_get($metrics, 'RamUsedPercent');
        $ramUsedPercent = is_numeric($ramUsedPercent) ? $ramUsedPercent : ($zabbixFallback['ram_used_percent'] ?? null);

        $networkSpeed = NetworkSpeedFormatter::format(data_get($metrics, 'NetworkSpeedBps')) ?? ($zabbixFallback['network_speed'] ?? null);

        return [
            'hostid' => (string) data_get($metrics, 'Host'),
            'host' => data_get($metrics, 'Host'),
            'name' => data_get($metrics, 'Name') ?: data_get($metrics, 'Host'),
            'status' => '0',
            'interfaces' => filled($ip) ? [['ip' => $ip]] : [],
            'groups' => [],
            'password_matches' => blank($loggedOnUser) ? [] : collect($passwordExpiry)
                ->filter(fn (array $entry) => strtolower((string) (data_get($entry, 'SamAccountName') ?: '')) === strtolower((string) $loggedOnUser))
                ->values()->all(),
            'metrics' => [
                'os' => data_get($metrics, 'OS'),
                'computer_name' => data_get($metrics, 'Host'),
                'cpu_cores' => data_get($metrics, 'CpuCores'),
                'process_count' => data_get($metrics, 'ProcessCount'),
                'disk_free_gb' => is_numeric($diskFree) ? $diskFree / 1073741824 : null,
                'disk_total_gb' => is_numeric($diskTotal) ? $diskTotal / 1073741824 : null,
                'disk_free_percent' => $diskFreePercent,
                'ram_total_gb' => is_numeric($totalRam) ? $totalRam / 1073741824 : null,
                'ram_used_gb' => (is_numeric($totalRam) && is_numeric($freeRam)) ? ($totalRam - $freeRam) / 1073741824 : null,
                'ram_free_gb' => is_numeric($freeRam) ? $freeRam / 1073741824 : null,
                'ram_used_percent' => $ramUsedPercent,
                'cpu_used_percent' => data_get($metrics, 'CpuUsedPercent'),
                // Media mensile vera (richiesto esplicitamente, 15/09/2026:
                // "RAM media"/"CPU media" mostrava sempre solo l'ultima
                // lettura per i PC senza Zabbix) - valorizzata solo da
                // UpdateMonthlyMonitoringReport::withMonthlyHardwareAverages(),
                // che rilegge lo storico dei report del mese; assente
                // (null) finché quel calcolo non gira, healthRow() usa
                // comunque il fallback all'istantaneo tramite monthlyOrInstant().
                'ram_used_percent_avg' => data_get($metrics, 'RamUsedPercentAvg'),
                'cpu_used_percent_avg' => data_get($metrics, 'CpuUsedPercentAvg'),
                // Solo per il controllo incrociato sotto il 25% (richiesto
                // esplicitamente, 16/09/2026) - vedi monthlyOrInstant()/
                // cpuUsedPercentCrossCheckedWithZabbix(). Mai mostrato da
                // solo, mai usato per PC senza dato agente.
                'zabbix_cpu_used_percent' => $zabbixFallback['cpu_used_percent'] ?? null,
                'logged_on_user' => $loggedOnUser,
                'collection_failed' => ! $reachable,
                'last_update_id' => data_get($metrics, 'LastUpdateId'),
                'last_update_installed_on' => data_get($metrics, 'LastUpdateInstalledOn'),
                // Inattività (PC spento/irraggiungibile secondo Zabbix) è
                // un dato SOLO di Zabbix, indipendente da chi vince per
                // CPU/RAM/disco - vedi il commento in buildHosts().
                'activity' => is_array($zabbixFallback['activity'] ?? null) ? $zabbixFallback['activity'] : null,
                // Sblocco schermo di OGGI (giorno della scansione) letto
                // dal registro di sicurezza DI QUESTO PC (non del Domain
                // Controller - verificato con dati reali che lì non serve
                // a niente, solo autenticazioni di rete). Presenza vera,
                // non una media mensile: la scansione pesante gira
                // raramente, questo è solo "com'era oggi".
                'last_boot_up_time' => data_get($metrics, 'LastBootUpTime'),
                'first_unlock_today' => data_get($metrics, 'FirstUnlockToday'),
                'last_unlock_today' => data_get($metrics, 'LastUnlockToday'),
                'unlock_count_today' => data_get($metrics, 'UnlockCountToday'),
                // Fase 2 "Estensione bot per dati hardware/rete"
                // (15/09/2026, richiesto esplicitamente): campi opzionali,
                // presenti solo se il bot li ha raccolti (versione
                // aggiornata di monitor-local.ps1) - un payload vecchio,
                // senza questi campi, continua a funzionare esattamente
                // come prima (tutti null/'Dato non disponibile' qui,
                // stessa resa già in uso per gli altri dati mancanti).
                // La velocità di rete usa lo stesso formattatore già
                // condiviso con Zabbix (NetworkSpeedFormatter), così le
                // due fonti mostrano la stessa identica etichetta. Se il
                // bot non l'ha raccolta, si ripiega su quella di Zabbix
                // per lo stesso PC (unione bot<->Zabbix, vedi sopra).
                'network_speed' => $networkSpeed,
                'network_adapter_name' => data_get($metrics, 'NetworkAdapterName'),
                // MAC address (richiesto esplicitamente, 16/09/2026): il bot
                // lo raccoglie già (NetworkAdapterMac, vedi monitor-local.ps1)
                // ma non arrivava mai fin qui - serve a identificare lo
                // stesso PC tra agente WiFire e Zabbix in modo più affidabile
                // del nome (che può differire/essere rinominato tra le due
                // fonti). Stesso formato normalizzato di ZabbixApiService::
                // normalizedMacAddress(), così le due fonti si confrontano
                // alla pari.
                'mac_address' => self::normalizedMacAddress((string) data_get($metrics, 'NetworkAdapterMac', '')),
                'cpu_model' => data_get($metrics, 'CpuModel'),
                'cpu_threads' => data_get($metrics, 'CpuLogicalProcessors'),
                'cpu_frequency_mhz' => data_get($metrics, 'CpuMaxClockMhz'),
                'disk_type' => data_get($metrics, 'DiskTypeLabel'),
                // Timeout di ibernazione CONFIGURATO sul PC (richiesto
                // esplicitamente, 16/09/2026: "un modo per capire che
                // quella è un'ibernazione dettata da noi" - vedi
                // monitor-local.ps1::Set-WifireHibernateTimeout()). Usato
                // da DeviceUptimeAnalyzer::mergeIntoPcDetails() per
                // CONFERMARE un ciclo di spegnimenti regolari come
                // ibernazione GPO vera, invece di dedurlo solo dalla
                // regolarità statistica.
                'hibernate_timeout_minutes' => data_get($metrics, 'HibernateTimeoutMinutes'),
                // Iniettato da UpdateMonthlyMonitoringReport::withDeviceUptimeSignals()
                // - vedi rating(), fattore del punteggio 1-5 al posto dei
                // problemi Zabbix (rimossi dal calcolo, correzione 16/09/2026).
                'windows_events_severity' => data_get($metrics, 'WindowsEventsSeverity'),
            ],
        ];
    }

    /**
     * Password in scadenza raccolte da ADMonitorPro: dati che riguardano
     * l'INTERO dominio, non solo il PC su cui gira l'agente - a differenza
     * delle metriche CPU/RAM/disco sopra, che sono sempre e solo del PC
     * dell'agente. Sempre riga per riga (un utente): mai un conteggio
     * aggregato al posto del dettaglio - un "5 password in scadenza" da
     * solo non dice a chi appartengono né su quale account intervenire.
     *
     * I PC senza dati (Zabbix o dominio-only) sono già nella tabella
     * principale come righe grigie, vedi renderTable()/domainOnlyComputers().
     */
    private function renderPasswordExpiry(array $payload): string
    {
        $passwordExpiry = data_get($payload, 'data.password_expiry.0.value', []);
        $html = '';

        if ($passwordExpiry !== []) {
            $html .= '<h3>Password in scadenza ('.count($passwordExpiry).')</h3>';
            $rows = collect($passwordExpiry)->map(function (array $entry): string {
                $user = e((string) (data_get($entry, 'DisplayName') ?: data_get($entry, 'SamAccountName') ?: 'N/D'));
                $daysLeft = data_get($entry, 'DaysLeft');
                $status = is_numeric($daysLeft)
                    ? ((float) $daysLeft < 0 ? 'Scaduta da '.abs((int) $daysLeft).' giorni' : 'Scade tra '.(int) $daysLeft.' giorni')
                    : 'N/D';
                $expiryClass = $this->passwordExpiryClass($daysLeft);
                $classAttribute = $expiryClass === null ? '' : ' class="'.$expiryClass.'"';
                $lastSet = $this->formatDotNetDate(data_get($entry, 'PasswordLastSet'));

                return "<tr><td>{$user}</td><td{$classAttribute}>{$status}</td><td>Ultima modifica: {$lastSet}</td></tr>";
            })->implode('');
            $html .= '<table><thead><tr><th>Utente</th><th>Scadenza</th><th>Dettaglio</th></tr></thead><tbody>'.$rows.'</tbody></table>';
        }

        return $html;
    }

    private function passwordExpiryClass(mixed $daysLeft): ?string
    {
        if (! is_numeric($daysLeft)) {
            return null;
        }

        return match (true) {
            (float) $daysLeft <= 7 => 'password-expiry-critical',
            (float) $daysLeft <= 14 => 'password-expiry-warning',
            (float) $daysLeft <= 30 => 'password-expiry-caution',
            default => 'password-expiry-ok',
        };
    }

    /**
     * Le date raccolte da PowerShell/ADMonitorPro arrivano nel formato
     * ".NET JSON" (es. "/Date(1787555533561)/", millisecondi dall'epoch
     * dentro la stringa) invece di ISO 8601 - non è un formato standard
     * che Carbon riconosce da solo.
     */
    private function formatDotNetDate(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/\/Date\((\d+)\)\//', $value, $matches)) {
            return 'N/D';
        }

        return date('d/m/Y', (int) ($matches[1] / 1000));
    }

    /**
     * Correzione 16/09/2026 (richiesta esplicitamente, "le note attive
     * sono una stronzata, voglio una valutazione oggettiva"): i problemi
     * Zabbix ("Note attive") NON pesano più sul punteggio - troppo
     * dipendenti dal template/dalla configurazione Zabbix del cliente per
     * essere un segnale oggettivo, restano solo come colonna informativa.
     * Al loro posto, due segnali puramente tecnici già raccolti ma prima
     * mai usati nel voto: eventi Windows da verificare (spegnimenti
     * anomali + riavvii inattesi, vedi DeviceUptimeAnalyzer) e velocità di
     * rete sotto 1 Gbps. Nessuno dei due penalizza un PC per cui il dato
     * manca semplicemente (mai punire l'assenza di dato, stesso principio
     * già applicato a disco/RAM/CPU sotto).
     *
     * @return array{0: int|null, 1: string}
     */
    private function rating(array $host, array $problems): array
    {
        $metrics = data_get($host, 'metrics', []);
        $diskFree = data_get($metrics, 'disk_free_percent');
        // Stessa fonte mostrata nella tabella "Salute PC" (media del
        // periodo, con cross-check Zabbix per la CPU) - non il singolo
        // dato istantaneo: altrimenti lo Stato può scendere per un picco
        // di un istante mentre tutte le colonne visibili restano verdi,
        // rendendo il punteggio incomprensibile (bug reale, segnalato il
        // 16/09/2026 su un PC con RAM/CPU media sotto soglia ma Stato 4).
        $ramUsed = $this->monthlyOrInstant($metrics, 'ram_used_percent');
        $cpuUsed = $this->monthlyOrInstant($metrics, 'cpu_used_percent');

        $available = collect([$diskFree, $ramUsed, $cpuUsed])->filter(fn ($value) => $value !== null && $value !== '')->count();
        if ($available === 0) {
            return [null, 'N/D'];
        }

        $score = 5;

        if (is_numeric($diskFree)) {
            if ((float) $diskFree < 10) {
                $score -= 2;
            } elseif ((float) $diskFree < 20) {
                $score -= 1;
            }
        }

        foreach ([$ramUsed, $cpuUsed] as $value) {
            if (is_numeric($value)) {
                if ((float) $value >= 90) {
                    $score -= 2;
                } elseif ((float) $value >= 80) {
                    $score -= 1;
                }
            }
        }

        $windowsEventsSeverity = data_get($metrics, 'windows_events_severity');
        if ($windowsEventsSeverity === 'critical') {
            $score -= 2;
        } elseif ($windowsEventsSeverity === 'medium') {
            $score -= 1;
        }

        if ($this->networkSpeedTier(data_get($metrics, 'network_speed')) === 'medium') {
            $score -= 1;
        }

        $score = max(1, min($score, 5));
        $label = match (true) {
            $score >= 5 => 'REGOLARE',
            $score >= 3 => 'MEDIO',
            default => 'CRITICO',
        };

        return [$score, $label];
    }

    private function ratingClass(?int $score): string
    {
        return match (true) {
            $score === null => 'rating-unknown',
            $score >= 5 => 'rating-ok',
            $score >= 3 => 'rating-medium',
            default => 'rating-critical',
        };
    }

    /**
     * Password in scadenza dell'utente collegato su QUESTO PC (individuato
     * dall'agente via WMI - Win32_ComputerSystem.UserName), non l'elenco di
     * tutte le password in scadenza del dominio (quello resta nella sezione
     * "Password in scadenza" più sotto, per gli utenti non riconducibili a
     * un PC specifico in questa rilevazione).
     *
     * @return string|null testo pronto tipo "Mario Rossi: scade tra 3 giorni"
     *                     (uno o più utenti, separati da "; "), o null se
     *                     nessuna password in scadenza è riconducibile
     *                     all'utente collegato su questo PC.
     */
    private function passwordExpirySummary(array $host): ?string
    {
        $matches = data_get($host, 'password_matches', []);
        if ($matches === []) {
            return null;
        }

        // Testo grezzo, NON pre-escapato: finisce dentro $evaluation, che
        // renderHostRow() passa per intero a e() una sola volta - farlo
        // anche qui raddoppierebbe l'escaping delle entità.
        return collect($matches)->map(function (array $entry): string {
            $user = (string) (data_get($entry, 'DisplayName') ?: data_get($entry, 'SamAccountName') ?: 'N/D');
            $daysLeft = data_get($entry, 'DaysLeft');
            $status = is_numeric($daysLeft)
                ? ((float) $daysLeft < 0 ? 'scaduta da '.abs((int) $daysLeft).' giorni' : 'scade tra '.(int) $daysLeft.' giorni')
                : 'N/D';

            return "{$user}: {$status}";
        })->implode('; ');
    }

    /**
     * RAM/CPU visualizzate come media del periodo (richiesto
     * esplicitamente, 11/09/2026: "il Business Insight è un report
     * mensile") - preferisce ram_used_percent_avg/cpu_used_percent_avg
     * (calcolate da UpdateMonthlyMonitoringReport::withMonthlyHardwareAverages()
     * su tutte le rilevazioni della postazione nel periodo), con ripiego
     * sulla lettura istantanea SOLO se la media non è disponibile (mai
     * inventare un dato mancante). Il disco libero NON passa da qui: resta
     * sempre la lettura più recente, per scelta esplicita.
     */
    private function monthlyOrInstant(array $metrics, string $metricKey): mixed
    {
        $value = data_get($metrics, "{$metricKey}_avg") ?? data_get($metrics, $metricKey);

        return $metricKey === 'cpu_used_percent'
            ? $this->cpuUsedPercentCrossCheckedWithZabbix($value, $metrics)
            : $value;
    }

    /**
     * Controllo incrociato con Zabbix (richiesto esplicitamente,
     * 16/09/2026, dopo aver visto molti PC ancora con medie CPU basse
     * nonostante i fix del bot: il rollout dell'agente aggiornato non è
     * ancora su tutte le postazioni): se la media CPU dell'agente WiFire
     * per questo PC è sotto il 25%, la confronta con quella che Zabbix
     * rileva indipendentemente per lo stesso host (quando disponibile) e
     * mostra la PIÙ ALTA delle due - "se Zabbix segna 50 e il bot 20,
     * mostra 50". Sopra il 25% l'agente resta l'unica fonte (nessuna
     * ragione di dubitarne). Zabbix stesso legge solo un'istantanea
     * (system.cpu.util, lastvalue - vedi ZabbixApiService), non è una
     * media "migliore" in assoluto: è solo una seconda opinione
     * indipendente finché il rollout del fix CPU non è completo ovunque.
     */
    private function cpuUsedPercentCrossCheckedWithZabbix(mixed $value, array $metrics): mixed
    {
        $zabbixValue = data_get($metrics, 'zabbix_cpu_used_percent');
        if (! is_numeric($zabbixValue)) {
            return $value;
        }

        if (! is_numeric($value) || (float) $value < 25) {
            return max((float) ($value ?? 0), (float) $zabbixValue);
        }

        return $value;
    }

    /**
     * Chiamata solo da renderHostRow(), quindi solo per PC con un punteggio
     * vero (score non null): no_telemetry/collection_failed portano sempre
     * a metriche tutte null, quindi a un punteggio null (vedi rating()) - un
     * PC così finisce sempre in renderUnavailableSection(), mai qui.
     */
    private function evaluation(array $host, array $problems): string
    {
        $metrics = data_get($host, 'metrics', []);

        $messages = [];

        // Il disco libero resta l'ULTIMA rilevazione - una foto dello stato
        // attuale della postazione, non una media (richiesto esplicitamente).
        $diskFree = data_get($metrics, 'disk_free_percent');
        $messages[] = match (true) {
            ! is_numeric($diskFree) => 'Il dato sul disco principale non è disponibile.',
            (float) $diskFree < 10 => 'Lo spazio disponibile sul disco principale è quasi esaurito.',
            (float) $diskFree < 20 => 'Lo spazio disponibile sul disco principale è da monitorare.',
            default => 'Lo spazio disponibile sul disco principale è adeguato.',
        };

        $ramUsed = $this->monthlyOrInstant($metrics, 'ram_used_percent');
        $messages[] = match (true) {
            ! is_numeric($ramUsed) => 'Il dato sulla memoria RAM non è disponibile.',
            (float) $ramUsed >= 80 => 'La memoria RAM richiede attenzione.',
            default => 'Dai dati disponibili la memoria RAM appare regolare.',
        };

        // Solo se alto: un carico normale non aggiunge niente alla
        // descrizione, richiesto esplicitamente per non riempirla di
        // conferme ovvie - a differenza di disco/RAM sopra, sempre
        // menzionati anche quando vanno bene.
        $cpuUsed = $this->monthlyOrInstant($metrics, 'cpu_used_percent');
        if (is_numeric($cpuUsed) && (float) $cpuUsed >= 80) {
            $messages[] = 'Il carico del processore richiede attenzione.';
        }

        return implode(' ', $messages);
    }

    /** @return array<int, array<string, mixed>> */
    private function problemsForHost(array $problems, string $hostId): array
    {
        return array_values(array_filter($problems, function (array $problem) use ($hostId): bool {
            $hostIds = collect(data_get($problem, 'hosts', []))->map(fn ($item) => (string) data_get($item, 'hostid'));
            if (! $hostIds->contains($hostId)) {
                return false;
            }

            return ! $this->isNoiseProblem((string) data_get($problem, 'name', ''));
        }));
    }

    /**
     * "Note attive" ridefinite (15/09/2026, richiesto esplicitamente):
     * capibili da un utente non tecnico che non sa cos'è Zabbix - MAI un
     * riferimento a Zabbix, solo problemi VERI che impediscono o
     * peggiorano il funzionamento del PC. I trigger Zabbix di default
     * segnalano anche problemi del MONITORAGGIO stesso ("l'agente non
     * risponde", "i controlli attivi non arrivano", "nessun dato da 30
     * minuti") - non del PC: quel PC può funzionare perfettamente, è solo
     * il sensore che ha un problema di rete/configurazione temporaneo. Un
     * filtro per nome (non per severity Zabbix, che dipende dal template
     * usato e non è affidabile per distinguere le due cose) toglie questi
     * trigger PRIMA che arrivino a "Note attive" e al punteggio del PC -
     * un blip del monitoraggio non deve più marcare un PC come "critico".
     *
     * Estesa il 16/09/2026 (richiesto esplicitamente: "levami le
     * stupidaggini come l'aggiornamento di Google, ci devono essere solo i
     * problemi veri") a un secondo tipo di rumore: le notifiche di
     * software da aggiornare, generate da template Zabbix di inventario
     * ("outdated software") - un aggiornamento disponibile non impedisce
     * né peggiora il funzionamento del PC, è solo un'informazione.
     */
    private function isNoiseProblem(string $name): bool
    {
        $normalized = mb_strtolower($name);

        return str_contains($normalized, 'zabbix')
            || str_contains($normalized, 'active checks are not available')
            || str_contains($normalized, 'no data')
            || str_contains($normalized, 'nodata')
            || $this->isSoftwareUpdateNotice($normalized)
            || $this->isIdleInactivityNotice($normalized)
            || $this->isUpdaterServiceNotice($normalized);
    }

    /**
     * Riconosce il trigger Zabbix "Inattività prolungata"/"PC inattivo da
     * oltre X minuti" (richiesto esplicitamente, 16/09/2026: "le note
     * attive non devono avere né inattività prolungata né gli
     * aggiornamenti stupidi, ma solo problemi veri") - il PC può
     * funzionare perfettamente, è solo fermo perché nessuno lo sta usando
     * in quel momento: non è un problema del PC. Questo stesso trigger
     * alimenta anche un dato UTILE altrove (ZabbixApiService::
     * findIdleIntervalsForGroup(), vedi "Attività utenti") - qui va tolto
     * SOLO dall'elenco "Note attive", non disabilitato lato Zabbix.
     */
    private function isIdleInactivityNotice(string $normalized): bool
    {
        return str_contains($normalized, 'inattività prolungata')
            || str_contains($normalized, 'inattivo da oltre');
    }

    /**
     * Riconosce un servizio ausiliario di AGGIORNAMENTO fermo (es. "Google
     * Updater Service is not running") - richiesto esplicitamente insieme
     * al filtro sopra. Per frase ("updater"/"update" nel nome del servizio
     * + "is not running"/"non è in esecuzione"), non per un elenco di nomi
     * di programma (stesso principio di isSoftwareUpdateNotice()) - un
     * servizio ausiliario di aggiornamento fermo non impedisce al PC di
     * funzionare, a differenza di un servizio Windows core. "Windows
     * Update" stesso non contiene "updater" in inglese/italiano e resta
     * quindi segnalato se fermo - un patching di sicurezza disattivato è
     * un problema vero, diverso da un helper di terze parti (Google
     * Updater, Adobe Updater...).
     */
    private function isUpdaterServiceNotice(string $normalized): bool
    {
        $mentionsUpdater = str_contains($normalized, 'updater');
        $mentionsStopped = str_contains($normalized, 'is not running') || str_contains($normalized, 'non è in esecuzione') || str_contains($normalized, 'non e in esecuzione');

        return $mentionsUpdater && $mentionsStopped;
    }

    /**
     * Riconosce la notifica per FRASE ("aggiornamento disponibile" /
     * "update available" / software "obsoleto"/"outdated"), non per nome
     * di programma - un elenco di nomi di software (Chrome, Firefox,
     * Adobe, Java...) sarebbe sempre incompleto e andrebbe aggiornato ad
     * ogni nuovo template Zabbix, mentre la frase resta la stessa
     * indipendentemente da quale software venga segnalato.
     */
    private function isSoftwareUpdateNotice(string $normalized): bool
    {
        return str_contains($normalized, 'update available')
            || str_contains($normalized, 'new version available')
            || str_contains($normalized, 'aggiornamento disponibile')
            || str_contains($normalized, 'nuova versione disponibile')
            || str_contains($normalized, 'outdated')
            || str_contains($normalized, 'obsoleto');
    }

    /**
     * Switch/AP/firewall/router del gruppo Zabbix della sede (interfaccia
     * SNMP, non Agente - vedi ZabbixApiService::findAllHostsInGroup): non
     * sono PC, quindi buildHosts() li tiene fuori dalla tabella principale
     * (non avranno mai CPU/RAM/disco stile Windows), ma restano comunque
     * monitorati da Zabbix - qui li elenchiamo a parte, con lo stato che
     * Zabbix sa davvero dare per loro: raggiungibile o no (problemi
     * attivi, es. "Unavailable by ICMP ping"), non un voto 1-5 inventato.
     *
     * Dati puri (non HTML): per la sezione fissa "Apparati di rete" della
     * pagina di gestione (MonitoringReport::network_devices_summary), MAI
     * dentro $report->html - tolta da lì su richiesta esplicita, stessa
     * idea di "Sicurezza e rete" (security_summary): un dato tecnico utile
     * al tecnico per monitorare l'infrastruttura del cliente, non da
     * mandare nel report che il cliente riceve.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{name: string, ip: string, status_tier: string, status_label: string, firmware_current: string, firmware_tier: string, firmware_label: string, problems: string}>
     */
    public function networkDevices(array $payload): array
    {
        $devices = array_values(array_filter(
            data_get($payload, 'data.zabbix_hosts', []),
            fn (array $host): bool => ($host['is_network_device'] ?? false) === true,
        ));
        $devices = collect($devices)
            ->unique(fn (array $host): string => (string) (data_get($host, 'hostid') ?: $this->normalizeHostKey((string) (data_get($host, 'name') ?: data_get($host, 'host')))))
            ->values()
            ->all();

        if ($devices === []) {
            return [];
        }

        $problems = data_get($payload, 'data.zabbix_problems', []);

        return collect($devices)->map(function (array $device) use ($problems): array {
            $deviceProblems = $this->problemsForHost($problems, (string) data_get($device, 'hostid'));
            $disabled = (string) data_get($device, 'status') === '1';
            $firmwareLatest = data_get($device, 'metrics.firmware_latest');
            $firmwareStatus = data_get($device, 'metrics.firmware_update_status', 'unknown');

            if ($firmwareStatus === 'unknown' && collect($deviceProblems)->contains(
                fn (array $problem): bool => str_contains(strtolower((string) data_get($problem, 'name')), 'firmware')
                    && preg_match('/aggiorn|update|upgrade|obsolet|outdated/i', (string) data_get($problem, 'name')) === 1
            )) {
                $firmwareStatus = 'update_available';
            }

            [$firmwareTier, $firmwareLabel] = match ($firmwareStatus) {
                'update_available' => ['critical', 'Da aggiornare'],
                'up_to_date' => ['ok', 'Aggiornato'],
                default => ['nd', 'Verifica non configurata'],
            };
            $latestText = filled($firmwareLatest) ? ' (ultima: '.e((string) $firmwareLatest).')' : '';

            [$tier, $label] = match (true) {
                $disabled => ['nd', 'Monitoraggio disattivato'],
                $deviceProblems !== [] => ['critical', 'Problema rilevato'],
                default => ['ok', 'Regolare'],
            };

            return [
                'name' => e(data_get($device, 'name') ?: data_get($device, 'host') ?: 'Apparato'),
                'ip' => e(data_get($device, 'interfaces.0.ip') ?: data_get($device, 'interfaces.0.dns') ?: 'N/D'),
                'status_tier' => $tier,
                'status_label' => $label,
                'firmware_current' => e((string) (data_get($device, 'metrics.firmware_current') ?: 'N/D')),
                'firmware_tier' => $firmwareTier,
                'firmware_label' => $firmwareLabel.$latestText,
                'problems_tier' => $this->problemsTier($deviceProblems),
                'problems' => $this->problemsCell($deviceProblems),
            ];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    private function fallbackHostFromDisk(array $payload): array
    {
        $disk = data_get($payload, 'data.disk.0', []);
        $usedPercent = data_get($disk, 'UsedPct') ?? data_get($disk, 'used_percent');
        $freePercent = is_numeric($usedPercent) ? 100 - (float) $usedPercent : null;
        $freeBytes = data_get($disk, 'FreeBytes');
        $sizeBytes = data_get($disk, 'SizeBytes');

        return [
            'hostid' => 'local',
            'host' => data_get($payload, 'hostname') ?? data_get($payload, 'machine_id') ?? 'PC locale',
            'name' => data_get($payload, 'hostname') ?? data_get($payload, 'machine_id') ?? 'PC locale',
            'status' => '0',
            'interfaces' => [],
            'groups' => [],
            'metrics' => [
                'disk_free_gb' => is_numeric($freeBytes) ? $freeBytes / 1073741824 : null,
                'disk_total_gb' => is_numeric($sizeBytes) ? $sizeBytes / 1073741824 : null,
                'disk_free_percent' => $freePercent,
            ],
        ];
    }

    /**
     * Una riga per PC invece di una tabella dedicata a ciascuno: più
     * compatto e facile da scorrere con decine di PC. Solo PC con una
     * valutazione vera (score non null) - quelli senza dati sufficienti
     * sono in una sezione a parte, vedi renderUnavailableSection(). Colonne:
     * Nome, IP/DNS, Stato (voto + quadrato colorato), Disco libero, RAM,
     * CPU, Note attive, Descrizione stato (per ultima: è il testo più
     * lungo, meglio a fine riga). "Inattività"/"Media ore" tolte su
     * richiesta esplicita: valgono per l'intero periodo del report (fino a
     * un mese), non sono un dato "di oggi" come le altre colonne - restano
     * comunque nella descrizione stato di ogni PC e nella sezione fissa
     * "Presenze per PC" (vedi presenceByUser()), solo non più due colonne
     * dedicate qui. "Ultimo aggiornamento Windows" tolta anche lei, su
     * richiesta esplicita, per lasciare più spazio alle altre colonne -
     * resta comunque nella descrizione stato (windowsUpdateSummary()).
     *
     * @param  list<array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: int|null, 3: string}>  $withData
     */
    private function renderTable(array $withData): string
    {
        if ($withData === []) {
            return '';
        }

        // "Disco libero" = ultima rilevazione, "RAM/CPU media" = media
        // mensile del periodo - etichette distinte richieste esplicitamente
        // (11/09/2026), il cliente deve capire che sono due tipi di dato
        // diversi.
        // "Note attive" tolta (richiesta esplicitamente, 16/09/2026) - resta
        // solo nella descrizione narrativa quando rilevante (vedi
        // evaluation()), non più come colonna a sé nella tabella.
        $head = '<thead><tr><th>Nome</th><th>IP/DNS</th><th>Stato</th>'
            .'<th>Disco libero</th><th>RAM media</th><th>CPU media</th><th>Descrizione stato</th></tr></thead>';

        $rows = collect($withData)->map(
            fn (array $item) => $this->renderHostRow($item[0], $item[1], $item[2], $item[3])
        )->implode('');

        // Classe propria (non solo "table" generico): le altre colonne sono
        // corte (un numero/una data), "Descrizione stato" no - senza una
        // larghezza dedicata a testo lungo la tabella sembra "compressa"
        // (segnalato dall'utente), vedi le regole '.health-table' in
        // print.blade.php/app.css. Il testo della descrizione NON è stato
        // accorciato su richiesta esplicita - resta quello di sempre.
        //
        // Legenda "†" rimossa (richiesto esplicitamente, 16/09/2026) - il
        // marcatore stesso (MONITORING_ONLY_SOURCE_MARK, vedi
        // renderHostRow()) resta tolto di conseguenza più sotto, non ha più
        // senso mostrare un simbolo senza la sua spiegazione.
        return '<h3>Salute PC ('.count($withData).')</h3><table class="health-table">'.$head.'<tbody>'.$rows.'</tbody></table>';
    }

    /**
     * Segna un PC il cui dato viene SOLO dal sistema di monitoraggio di
     * rete, non da un agente installato sulla postazione (richiesto
     * esplicitamente, 16/09/2026: piccolo, mai una croce, e senza nessuna
     * frase di spiegazione da nessuna parte - un cliente non tecnico non
     * deve trovare un riferimento a Zabbix né un messaggio d'allarme per
     * qualcosa che non è un problema). Il puntino è neutro (nessun
     * colore/significato di allarme) e sopravvive a ReportHtmlSanitizer
     * perché è testo semplice, non un tag.
     */
    private const MONITORING_ONLY_SOURCE_MARK = ' •';

    private function renderHostRow(array $host, array $problems, int $score, string $label): string
    {
        $metrics = data_get($host, 'metrics', []);
        $interface = data_get($host, 'interfaces.0', []);
        $isMonitoringOnlySource = (bool) data_get($host, 'monitoring_only_source', false);
        $name = e((string) (data_get($host, 'name') ?: data_get($host, 'host') ?: 'PC').($isMonitoringOnlySource ? self::MONITORING_ONLY_SOURCE_MARK : ''));
        $ip = e((string) (data_get($interface, 'ip') ?? data_get($interface, 'dns') ?? 'N/D'));
        // Disco = ultima rilevazione; RAM/CPU = media del periodo
        // quando disponibile (richiesto esplicitamente, 11/09/2026).
        $diskFreePercent = data_get($metrics, 'disk_free_percent');
        $disk = $this->percentOrNd($diskFreePercent);
        $ramUsedPercent = $this->monthlyOrInstant($metrics, 'ram_used_percent');
        $ram = $this->percentOrNd($ramUsedPercent);
        $cpuUsedPercent = $this->monthlyOrInstant($metrics, 'cpu_used_percent');
        $cpu = $this->percentOrNd($cpuUsedPercent);

        $description = "{$label} (rating {$score}/5). ".$this->evaluation($host, $problems);
        $inactivitySummary = $this->zabbixInactivitySummary(data_get($metrics, 'activity'));
        if ($inactivitySummary !== null) {
            $description .= " {$inactivitySummary}";
        }
        $presenceSummary = $this->presenceTodaySummary($metrics);
        if ($presenceSummary !== null) {
            $description .= " {$presenceSummary}";
        }
        $passwordSummary = $this->passwordExpirySummary($host);
        if ($passwordSummary !== null) {
            $description .= " Password in scadenza per l'utente collegato: {$passwordSummary}.";
        }
        $updateSummary = $this->windowsUpdateSummary($metrics);
        if ($updateSummary !== null) {
            $description .= " {$updateSummary}";
        }

        return '<tr>'
            .'<td>'.$name.'</td>'
            .'<td>'.$ip.'</td>'
            .$this->statusSquareCell($score)
            .$this->metricCell($disk, $this->diskFreeTier($diskFreePercent))
            .$this->metricCell($ram, $this->ramUsedTier($ramUsedPercent))
            .$this->metricCell($cpu, $this->cpuUsedTier($cpuUsedPercent))
            .$this->descriptionCell($description)
            .'</tr>';
    }

    /** @return array<string, mixed> */
    private function healthRow(array $host, array $problems, int $score, string $label): array
    {
        $metrics = data_get($host, 'metrics', []);
        $interface = data_get($host, 'interfaces.0', []);
        $networkSpeed = data_get($metrics, 'network_speed');

        return [
            // 'name' resta SEMPRE pulito qui (mai il simbolo "†"):
            // DeviceUptimeAnalyzer::mergeIntoPcDetails() abbina questa riga
            // agli eventi avvio/spegnimento dello stesso PC per nome - un
            // nome alterato romperebbe quel match per ogni PC arrivato solo
            // dal monitoraggio di rete (bug reale, trovato in test). Il
            // simbolo va aggiunto solo alla fine, in fase di rendering
            // (v2-technical-sections.blade.php), usando questo flag.
            'name' => (string) (data_get($host, 'name') ?: data_get($host, 'host') ?: 'PC'),
            'monitoring_only_source' => (bool) data_get($host, 'monitoring_only_source', false),
            'ip' => (string) (data_get($interface, 'ip') ?? data_get($interface, 'dns') ?? 'N/D'),
            'score' => (string) $score,
            'score_tier' => 'status-square-'.$score,
            // Disco = ultima rilevazione (stato attuale della postazione);
            // RAM/CPU = media del periodo quando disponibile,
            // altrimenti l'ultima rilevazione (mai un dato inventato) -
            // richiesto esplicitamente, 11/09/2026.
            'disk' => $this->percentOrNd(data_get($metrics, 'disk_free_percent')),
            'disk_tier' => $this->diskFreeTier(data_get($metrics, 'disk_free_percent')),
            'ram' => $this->percentOrNd($this->monthlyOrInstant($metrics, 'ram_used_percent')),
            'ram_tier' => $this->ramUsedTier($this->monthlyOrInstant($metrics, 'ram_used_percent')),
            'cpu' => $this->percentOrNd($this->monthlyOrInstant($metrics, 'cpu_used_percent')),
            'cpu_tier' => $this->cpuUsedTier($this->monthlyOrInstant($metrics, 'cpu_used_percent')),
            // Fase 3 "Nuovi controlli PC" (15/09/2026): oggi disponibile
            // solo per i clienti con Zabbix configurato E col item
            // net.if.speed[...] nel template (ZabbixApiService::
            // findMetricsForHostId()) - per la pipeline nuova
            // (monitor-local.ps1) resta "Dato non disponibile" finché il
            // bot non viene esteso (vedi roadmap, Fase C punto 3).
            'network_speed' => $networkSpeed ?? 'Dato non disponibile',
            'network_speed_tier' => $this->networkSpeedTier($networkSpeed),
            // Fallback per "Ore accensione" dei PC presenti solo da
            // monitoraggio rete: quando non arrivano sessioni Windows dal
            // bot, DeviceUptimeAnalyzer può usare le ore di attività
            // stimate da Zabbix (host raggiungibile/acceso).
            'zabbix_activity' => data_get($metrics, 'activity'),
            // Solo per il confronto con il pattern di spegnimento in
            // DeviceUptimeAnalyzer::mergeIntoPcDetails() (richiesto
            // esplicitamente, 16/09/2026) - mai mostrato da solo.
            'hibernate_timeout_minutes' => data_get($metrics, 'hibernate_timeout_minutes'),
            'problems' => $problems === [] ? 'Non rilevati' : (string) count($problems),
            'problems_detail' => $this->problemsDetail($problems),
            'problems_tier' => $this->problemsTier($problems),
            // Testo riscritto (15/09/2026, richiesto esplicitamente): SOLO
            // condizione tecnica della postazione (disco/RAM/CPU/dati
            // mancanti) - MAI sospensioni/inattività/presenza, quei
            // concetti restano nella sezione "Attività PC" separata.
            // Ore accensione/spegnimenti anomali/eventi Windows/velocità
            // rete hanno le proprie colonne e i propri popup dedicati,
            // non ripetuti qui per non appesantire la descrizione.
            'description' => $this->statusDescription($score),
            'hardware' => array_filter(
                array_intersect_key($metrics, array_flip([
                    'disk_free_gb', 'disk_total_gb', 'disk_type',
                    'ram_used_gb', 'ram_total_gb', 'cpu_model', 'cpu_cores', 'cpu_threads',
                    'cpu_frequency_mhz', 'architecture', 'os', 'last_seen', 'agent_status',
                ])) + [
                    // Ripetuti qui in forma leggibile ("40,5%") per il
                    // dettaglio hardware del singolo PC (richiesto
                    // esplicitamente, sezione 7) - non ends_with('_gb'),
                    // quindi il partial li stampa così come sono, senza
                    // bisogno di formattarli lì.
                    'ram_used_percent_avg' => $this->percentOrNd($this->monthlyOrInstant($metrics, 'ram_used_percent')),
                    'cpu_used_percent_avg' => $this->percentOrNd($this->monthlyOrInstant($metrics, 'cpu_used_percent')),
                    'disk_free_percent' => $this->percentOrNd(data_get($metrics, 'disk_free_percent')),
                ],
                fn ($value) => $value !== null && $value !== ''
            ),
        ];
    }

    /**
     * Stesse soglie del carico CPU in rating(): dal 90% in su critico, dal
     * 80% medio - a differenza di ramUsedTier() (una sola soglia all'80%),
     * qui le due fasce del punteggio hanno entrambe un colore diverso,
     * cosi la cella non sembra "va bene" quando in realtà il punteggio ha
     * già tolto 2 punti per un carico altissimo.
     */
    private function cpuUsedTier(mixed $percent): string
    {
        if (! is_numeric($percent)) {
            return 'nd';
        }

        return match (true) {
            (float) $percent >= 90 => 'critical',
            (float) $percent >= 80 => 'medium',
            default => 'ok',
        };
    }

    /**
     * Presenza REALE di oggi (giorno della scansione): primo e ultimo
     * sblocco schermo rilevati sul registro di sicurezza DI QUESTO PC
     * (non del Domain Controller - verificato con dati reali: lì si
     * vedono solo autenticazioni di rete, mai un vero accesso interattivo,
     * vedi ADMonitorPro.psm1::Get-RemoteComputersMetrics). Solo la
     * giornata di oggi, non una media mensile: la scansione pesante gira
     * raramente, questo è un dato "di oggi", non del periodo. Null se il
     * PC non ha avuto nessuno sblocco oggi (o il dato non è disponibile).
     */
    private function presenceTodaySummary(array $metrics): ?string
    {
        $first = data_get($metrics, 'first_unlock_today');
        $last = data_get($metrics, 'last_unlock_today');
        if (! is_string($first) || ! is_string($last)) {
            return null;
        }

        $firstTime = Carbon::parse($first)->format('H:i');
        $lastTime = Carbon::parse($last)->format('H:i');
        $count = (int) data_get($metrics, 'unlock_count_today', 0);
        $countPart = $count > 1 ? " ({$count} sblocchi)" : '';

        return "Oggi: primo sblocco schermo alle {$firstTime}, ultimo alle {$lastTime}{$countPart}.";
    }

    /**
     * Anomalie di ACCENSIONE del PC (spegnimenti/sospensioni troppo
     * frequenti + elenco dei periodi di inattività) da Zabbix
     * (ZabbixApiService::findActivityHoursForGroup) - diverso da
     * workedHoursSummary(): qui è "il PC era spento/irraggiungibile", non
     * "l'utente non stava lavorando". Null se Zabbix non ha questo dato
     * per questo host (nessuna eccezione, solo assente).
     */
    private function zabbixInactivitySummary(mixed $activity): ?string
    {
        if (! is_array($activity)) {
            return null;
        }

        $summary = '';
        if (data_get($activity, 'anomalous') === true) {
            $cycles = (int) data_get($activity, 'cycles', 0);
            $summary .= "Numero di spegnimenti/sospensioni rilevati nel periodo ({$cycles}) piuttosto alto: potrebbe essere un po' anomalo, da verificare.";
        }

        $summary .= $this->inactivityIntervalsList($activity);
        $summary = trim($summary);

        return $summary === '' ? null : $summary;
    }

    /**
     * Ultimo aggiornamento Windows installato SU QUESTO PC (Win32_
     * QuickFixEngineering via CIM, vedi ADMonitorPro.psm1::
     * Get-RemoteComputersMetrics - non lo stesso dato di
     * Get-WindowsUpdatesInstalled, che vede solo il PC dove gira l'agente).
     * Solo la data, mai un'ora: Windows non la espone in modo affidabile
     * via WMI. Null se Zabbix ha dato questo host (nessun dato WinRM) o se
     * WinRM non ha trovato nessuna patch installata.
     */
    private function windowsUpdateSummary(array $metrics): ?string
    {
        $installedOn = data_get($metrics, 'last_update_installed_on');
        if (! is_string($installedOn) || $installedOn === '') {
            return null;
        }

        $id = data_get($metrics, 'last_update_id');
        $date = Carbon::parse($installedOn)->translatedFormat('d/m/Y');
        $idText = is_string($id) && $id !== '' ? " ({$id})" : '';

        return "Ultimo aggiornamento Windows installato il {$date}{$idText}.";
    }

    /**
     * Elenco dei singoli periodi di inattività rilevati da Zabbix
     * (ZabbixApiService::activityFromEvents) - "il giorno X alle ore Y il
     * PC è stato inattivo per Z minuti", non solo il totale aggregato.
     * Testo semplice, non HTML: la cella dove finisce passa da e() (vedi
     * renderHostRow), un tag qui apparirebbe scritto per esteso invece di
     * essere disegnato. Stringa vuota se Zabbix non ha nessun intervallo
     * per questo host (mai andato giù nel periodo, o dato assente).
     */
    private function inactivityIntervalsList(array $activity): string
    {
        $intervals = data_get($activity, 'intervals', []);
        if (! is_array($intervals) || $intervals === []) {
            return '';
        }

        $items = collect($intervals)->take(3)->map(function (array $interval): string {
            $startedAt = data_get($interval, 'started_at');
            $when = is_string($startedAt) && $startedAt !== ''
                ? $this->localTime($startedAt)->translatedFormat('d/m/Y \a\l\l\e H:i')
                : 'data non disponibile';
            $minutes = (int) data_get($interval, 'minutes', 0);

            return "il {$when} per {$minutes} minuti";
        });

        $tail = count($intervals) > 3 ? ', più altri '.(count($intervals) - 3).' periodi nel periodo' : '';

        // "Spento/irraggiungibile", MAI "Inattivo": questo dato viene dal
        // trigger Zabbix "agente non disponibile" (PC spento, scollegato
        // dalla rete, o comunque irraggiungibile) - segnalato esplicitamente
        // dall'utente come fuorviante ("mi dice che un PC è stato inattivo
        // per 72 ore" quando in realtà era solo spento per il weekend).
        // "Inattivo"/"inattività" resta il termine giusto SOLO per
        // wifire.idle.seconds (Zabbix, GetLastInputInfo - PC acceso ma
        // nessun input), un dato diverso e indipendente da questo.
        return ' Spento/irraggiungibile: '.$items->implode(', ').$tail.'.';
    }

    /**
     * Cella "Stato" PIENA (sfondo colorato a tutta cella, angoli non
     * arrotondati) col voto scritto dentro - non un quadratino piccolo con
     * un bordo bianco intorno. La classe status-square-N va sul <td> stesso
     * (stessa tecnica di rating-ok/medium/critical/unknown sulla tabella di
     * riepilogo), così colora l'intera cella invece di un elemento interno
     * più piccolo - unico modo per un vero indicatore visivo dentro i soli
     * tag che ReportHtmlSanitizer lascia passare (niente <div>/<svg>).
     */
    private function statusSquareCell(int $score): string
    {
        $score = max(1, min($score, 5));

        return '<td class="status-square-'.$score.'">'.$score.'</td>';
    }

    /**
     * Cella colorata a tutta cella per le colonne "a colpo d'occhio" della
     * tabella PC (Disco libero, RAM, Inattività, Media ore, Problemi
     * attivi) e degli apparati di rete (Stato, Aggiornamento firmware) -
     * stessi 4 colori del riepilogo in cima al report (verde/arancione/
     * rosso/grigio, MonitoringReport::pc_status_summary), richiesto
     * esplicitamente. Le 4 classi metric-ok/medium/critical/nd sono le
     * uniche ammesse da ReportHtmlSanitizer, come status-square-N e
     * password-expiry-*.
     *
     * @param  string  $innerHtml  già pronto (numero/testo, eventualmente con <br>) - non ri-escapato qui
     * @param  string  $tier  'ok'|'medium'|'critical'|'nd'
     */
    private function metricCell(string $innerHtml, string $tier): string
    {
        return '<td class="metric-'.$tier.'">'.$innerHtml.'</td>';
    }

    /**
     * Stesse soglie del testo libero in evaluation(): sotto il 10% critico
     * ("quasi esaurito"), sotto il 20% medio ("da monitorare"), altrimenti
     * ok ("adeguato").
     */
    private function diskFreeTier(mixed $percent): string
    {
        if (! is_numeric($percent)) {
            return 'nd';
        }

        return match (true) {
            (float) $percent < 10 => 'critical',
            (float) $percent < 20 => 'medium',
            default => 'ok',
        };
    }

    /**
     * Stessa soglia del testo libero in evaluation(): dall'80% in su
     * "richiede attenzione" - nessuna fascia media lì, quindi nemmeno qui,
     * per non contraddire la descrizione a fianco.
     */
    private function ramUsedTier(mixed $percent): string
    {
        if (! is_numeric($percent)) {
            return 'nd';
        }

        return (float) $percent >= 80 ? 'critical' : 'ok';
    }

    /**
     * "Regolare" solo per una scheda gigabit (1 Gbps) - qualunque valore
     * sotto (100 Mbps, 10 Mbps...) è "Da verificare": quasi sempre cavo/
     * presa/porta switch non idonei, mai un guasto certo (vedi il testo
     * del popup Assistente Wi-Fire).
     */
    private function networkSpeedTier(?string $formatted): string
    {
        if ($formatted === null) {
            return 'nd';
        }

        return str_contains($formatted, 'Gbps') ? 'ok' : 'medium';
    }

    /**
     * Testo esatto richiesto (Fase 3, correzione tabella Salute PC,
     * 15/09/2026): parla SOLO della condizione tecnica della postazione
     * (disco/RAM/CPU/dati incompleti) - MAI di sospensioni, inattività,
     * presenza o attività della persona che la usa (quei concetti restano
     * nella sezione "Attività PC", separata e disattivabile - vedi
     * Customer::presence_tracking_enabled).
     */
    private function statusDescription(int $score): string
    {
        return match (true) {
            $score === 5 => 'Le principali risorse della postazione non mostrano anomalie significative nei dati disponibili.',
            $score === 4 => 'La postazione è operativa, ma uno o più indicatori tecnici meritano monitoraggio.',
            default => 'La postazione presenta segnali tecnici da verificare, come risorse sotto soglia, eventi Windows o dati incompleti.',
        };
    }

    // inactivityTier()/dailyAverageTier() rimossi: le colonne "Inattività"/
    // "Media ore" che li usavano sono state tolte dalla tabella "Salute
    // PC" (vedi renderTable()) - il dato resta comunque disponibile in
    // descrizione stato (zabbixInactivitySummary()) e nella tabella eventi
    // (zabbixInactivityEvents()), solo non più come colonna colorata qui.

    /** @param  array<int, array<string, mixed>>  $problems */
    private function problemsTier(array $problems): string
    {
        return $problems === [] ? 'ok' : 'critical';
    }

    /**
     * Cella "Descrizione stato": carattere più piccolo (classe
     * status-description, stessa tecnica di status-square-N sopra - una
     * delle poche classi che ReportHtmlSanitizer lascia passare) così la
     * tabella occupa meno spazio verticale, richiesto esplicitamente.
     *
     * Provato prima un <details>/<summary> nativo ("Leggi di più") per
     * accorciare le descrizioni lunghe - tolto: Tiptap non ha uno schema
     * per questi tag, li appiattisce in testo semplice non appena il
     * report viene aperto nell'editor (anche senza salvare), incollando
     * "Leggi di più" al testo successivo senza nemmeno uno spazio -
     * verificato per davvero nell'editor. Meglio il testo intero sempre
     * visibile, solo più piccolo, che un pulsante rotto.
     */
    private function descriptionCell(string $description): string
    {
        return '<td class="status-description">'.e($description).'</td>';
    }

    /**
     * PC senza una valutazione vera: host con metriche insufficienti
     * (Zabbix/raccolta diretta mai raggiunto) e PC noti solo ad Active
     * Directory, mai monitorati da nessuna delle due fonti. Stessa idea
     * della sezione "Password in scadenza" - un elenco a parte, non
     * mischiato alla tabella principale. La descrizione non nomina mai
     * Zabbix, WinRM o "l'agente": solo il fatto, in un linguaggio semplice.
     *
     * @param  list<array{0: array<string, mixed>, 1: array<int, array<string, mixed>>, 2: int|null, 3: string}>  $withoutData
     * @param  list<array<string, mixed>>  $domainOnly
     */
    private function renderUnavailableSection(array $withoutData, array $domainOnly): string
    {
        $total = count($withoutData) + count($domainOnly);
        if ($total === 0) {
            return '';
        }

        $rows = collect($withoutData)->map(function (array $item): string {
            $name = e((string) (data_get($item[0], 'name') ?: data_get($item[0], 'host') ?: 'PC'));

            return '<tr><td>'.$name.'</td><td>Il PC non è raggiungibile: non arrivano dati da questa macchina.</td><td>N/D</td></tr>';
        })->implode('');

        $rows .= collect($domainOnly)->map(function (array $pc): string {
            $name = e((string) (data_get($pc, 'Name') ?: data_get($pc, 'Host') ?: 'PC'));
            $lastLogon = $this->formatDotNetDate(data_get($pc, 'LastLogonDate'));

            return '<tr><td>'.$name.'</td><td>Il PC non è mai stato raggiunto.</td><td>'.e($lastLogon).'</td></tr>';
        })->implode('');

        return '<h3>PC senza dati disponibili ('.$total.')</h3>'
            .'<table><thead><tr><th>Nome</th><th>Descrizione stato</th><th>Ultimo accesso</th></tr></thead>'
            .'<tbody>'.$rows.'</tbody></table>';
    }

    private function percentOrNd(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 1).'%' : 'N/D';
    }

    private function problemsCell(array $problems): string
    {
        if ($problems === []) {
            return 'Non rilevati';
        }

        $items = collect($problems)->take(4)->map(function (array $problem): string {
            $clock = data_get($problem, 'clock');
            $when = is_numeric($clock) ? date('d/m/Y H:i', (int) $clock) : 'data non disponibile';
            $name = e((string) (data_get($problem, 'name') ?: 'Segnalazione da verificare'));

            return "<li>{$name} (rilevato il {$when})</li>";
        });

        if (count($problems) > 4) {
            $items->push('<li>Altre '.(count($problems) - 4).' segnalazioni tecniche</li>');
        }

        return '<ul>'.$items->implode('').'</ul>';
    }

    private function problemsDetail(array $problems): string
    {
        if ($problems === []) {
            return 'Nei dati disponibili non risultano note attive.';
        }

        $items = collect($problems)->take(6)->map(function (array $problem): string {
            $clock = data_get($problem, 'clock');
            $when = is_numeric($clock) ? date('d/m/Y H:i', (int) $clock) : 'data non disponibile';
            $name = trim((string) (data_get($problem, 'name') ?: 'Segnalazione da verificare'));

            return "{$name} ({$when})";
        });

        if (count($problems) > 6) {
            $items->push('altre '.(count($problems) - 6).' segnalazioni tecniche');
        }

        return $items->implode('; ');
    }
}
