<?php

namespace App\Actions;

use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\MachineReport;
use App\Models\MonitoringReport;
use App\Services\ZabbixApiService;
use App\Support\Analytics\AnalyticsSnapshotRecorder;
use App\Support\BusinessInsightArchiver;
use App\Support\BusinessInsightDocumentRenderer;
use App\Support\SecurityScanDailySummaryBuilder;
use App\Support\WindowsHostReportRenderer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

class UpdateMonthlyMonitoringReport
{
    /**
     * Cache del payload arricchito con Zabbix per la sorgente corrente:
     * enrichWithZabbix() può fare vere chiamate HTTP, e sia sourceHtml()
     * che pcStatusSummaryFor() ne hanno bisogno per la STESSA sorgente in
     * una singola chiamata a execute()/regenerate() - senza cache
     * interrogherebbero Zabbix due volte per lo stesso report.
     */
    private ?array $enrichedPayloadCache = null;

    private ?int $enrichedPayloadCacheSourceId = null;

    public function __construct(
        private readonly WindowsHostReportRenderer $hostReportRenderer,
        private readonly ZabbixApiService $zabbix,
        private readonly BusinessInsightDocumentRenderer $documentRenderer,
        private readonly BusinessInsightArchiver $archiver,
        private readonly AnalyticsSnapshotRecorder $snapshotRecorder,
    ) {}

    public function execute(Customer $customer, Model $source): MonitoringReport
    {
        $periodStart = ($source->generated_at ?? $source->created_at ?? now())->copy()->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        // Non firstOrCreate(): confronta 'period_start' come stringa esatta
        // ("2026-09-01"), ma la colonna è salvata con l'orario incluso
        // ("2026-09-01 00:00:00" - così scrive il cast 'date' di Eloquent) -
        // il confronto testuale fallisce sempre alla seconda fonte dello
        // stesso mese, creando un secondo report duplicato invece di
        // aggiornare quello già esistente. whereDate() confronta la data
        // vera, indipendentemente da come è stata scritta.
        $report = MonitoringReport::query()
            ->where('customer_id', $customer->id)
            ->whereDate('period_start', $periodStart)
            ->first();

        if ($report === null) {
            $report = MonitoringReport::query()->create([
                'customer_id' => $customer->id,
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodStart->copy()->endOfMonth()->toDateString(),
                'status' => 'draft',
                'content' => null,
                'pc_status_summary' => $this->pcStatusSummaryFor($source, $periodStart, $periodEnd),
                'security_summary' => $this->securitySummaryFor($source),
                'activity_summary' => $this->activitySummaryFor($source, $periodStart, $periodEnd),
                'presence_summary' => $this->presenceSummaryFor($source, $periodStart, $periodEnd),
                'network_devices_summary' => $this->networkDevicesSummaryFor($source, $periodStart, $periodEnd),
                'security_scan_summary' => $this->securityScanSummaryFor($customer, $periodStart, $periodEnd),
            ]);
        }

        if ($report->status !== 'sent') {
            $sources = $report->source_data['sources'] ?? [];
            $key = $source->getMorphClass().':'.$source->getKey();
            $isNewSource = ! array_key_exists($key, $sources);
            $sources[$key] = ['type' => $source->getMorphClass(), 'id' => $source->getKey()];
            $changes = ['source_data' => [...($report->source_data ?? []), 'sources' => $sources]];
            // Il Business Insight è un documento generato automaticamente
            // dal motore (separazione dall'Editor Documentale, 10/09/2026)
            // - non esiste più un "tecnico che ha modificato il report a
            // mano" da rispettare, quindi qui non c'è più bisogno di
            // controllare $report->edited_at: una nuova sorgente arrivata
            // per un report ancora in bozza aggiorna sempre il contenuto
            // tecnico.
            $generatedHtml = null;
            if ($isNewSource && $report->status === 'draft') {
                $automaticBlock = $this->sourceHtml($source, $periodStart, $periodEnd);
                $previousSources = array_diff_key($sources, [$key => true]);
                $previousHtml = $this->htmlForSources($previousSources, $periodStart, $periodEnd);
                $generatedHtml = $this->hasDetailedPayload($source)
                    ? $automaticBlock
                    : $previousHtml.$automaticBlock;
            }
            // Aggiornati SEMPRE: i grafici fissi devono restare la
            // fotografia più recente indipendentemente da cosa succede al
            // contenuto tecnico sopra.
            $summary = $this->pcStatusSummaryFor($source, $periodStart, $periodEnd);
            if ($summary !== null) {
                $changes['pc_status_summary'] = $summary;
            }
            $security = $this->securitySummaryFor($source);
            if ($security !== null) {
                $changes['security_summary'] = $security;
            }
            $activity = $this->activitySummaryFor($source, $periodStart, $periodEnd);
            if ($activity !== null) {
                $changes['activity_summary'] = $activity;
            }
            $presence = $this->presenceSummaryFor($source, $periodStart, $periodEnd);
            if ($presence !== null) {
                $changes['presence_summary'] = $presence;
            }
            $networkDevices = $this->networkDevicesSummaryFor($source, $periodStart, $periodEnd);
            if ($networkDevices !== null) {
                $changes['network_devices_summary'] = $networkDevices;
            }
            // A differenza degli altri riepiloghi (calcolati da UNA sorgente
            // alla volta), questo si ricalcola sempre sull'INTERO cliente:
            // SecurityScanDailySummaryBuilder legge già tutte le macchine,
            // non solo quella che ha innescato l'aggiornamento - stesso
            // principio del fix già fatto per presence_summary.
            $changes['security_scan_summary'] = $this->securityScanSummaryFor($customer, $periodStart, $periodEnd);
            $report->update($changes);

            $this->recordAnalyticsSnapshot($report->fresh());

            if ($generatedHtml !== null) {
                $this->archiveGeneratedDocument($report->fresh(), $generatedHtml);
            }
        }

        return $report;
    }

    /**
     * Riscrive il report da zero con l'ULTIMO dato disponibile per macchina
     * e per audit, invece di continuare ad accumulare ogni rilevazione mai
     * arrivata nel mese (quello che fa execute()). Utile quando il periodo
     * ha accumulato rumore (macchine di test cancellate, rilevazioni
     * superate) e si vuole ripartire da una fotografia pulita e aggiornata,
     * senza aspettare il prossimo dato in arrivo.
     */
    public function regenerate(MonitoringReport $report): MonitoringReport
    {
        $customer = $report->customer;

        $latestAudit = AuditReport::query()
            ->where('customer_id', $customer->id)
            ->whereBetween('generated_at', [$report->period_start, $report->period_end->copy()->endOfDay()])
            ->latest('generated_at')
            ->first();

        $latestMachineReports = MachineReport::query()
            ->where('customer_id', $customer->id)
            ->whereBetween('generated_at', [$report->period_start, $report->period_end->copy()->endOfDay()])
            ->orderByDesc('generated_at')
            ->get()
            ->unique('machine_id')
            ->sortBy('machine_id');

        // Il Business Insight è un documento generato automaticamente dal
        // motore (separazione dall'Editor Documentale, 10/09/2026): niente
        // più prefisso da un CustomerReportTemplate personalizzato, solo
        // il contenuto tecnico automatico sorgente per sorgente.
        $html = '';
        $sources = [];
        // L'ultima macchina Windows con dati validi vince, come per l'html
        // sopra (regenerate() già prende solo l'ultima rilevazione per
        // macchina) - se un cliente ha più agenti/domini nello stesso mese
        // resta comunque una fotografia coerente, solo dell'ultimo esaminato.
        $pcStatusSummary = null;
        $securitySummary = null;
        $activitySummary = null;
        $presenceSummary = null;
        $networkDevicesSummary = null;

        if ($latestAudit) {
            $html .= $this->sourceHtml($latestAudit, $report->period_start, $report->period_end);
            $sources[$latestAudit->getMorphClass().':'.$latestAudit->getKey()] = ['type' => $latestAudit->getMorphClass(), 'id' => $latestAudit->getKey()];
            $securitySummary = $this->securitySummaryFor($latestAudit);
        }

        $latestDetailedReport = $latestMachineReports->first(fn (MachineReport $machineReport): bool => $this->hasDetailedPayload($machineReport));

        foreach ($latestMachineReports as $machineReport) {
            $sources[$machineReport->getMorphClass().':'.$machineReport->getKey()] = ['type' => $machineReport->getMorphClass(), 'id' => $machineReport->getKey()];
            if ($this->hasDetailedPayload($machineReport) && ! $machineReport->is($latestDetailedReport)) {
                continue;
            }

            $html .= $this->sourceHtml($machineReport, $report->period_start, $report->period_end);
            $summary = $this->pcStatusSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($summary !== null) {
                $pcStatusSummary = $summary;
            }
            $activity = $this->activitySummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($activity !== null) {
                $activitySummary = $activity;
            }
            $presence = $this->presenceSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($presence !== null) {
                $presenceSummary = $presence;
            }
            $networkDevices = $this->networkDevicesSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($networkDevices !== null) {
                $networkDevicesSummary = $networkDevices;
            }
        }

        $report->update([
            'content' => null,
            'pc_status_summary' => $pcStatusSummary,
            'security_summary' => $securitySummary,
            'activity_summary' => $activitySummary,
            'presence_summary' => $presenceSummary,
            'network_devices_summary' => $networkDevicesSummary,
            'security_scan_summary' => $this->securityScanSummaryFor($customer, $report->period_start, $report->period_end),
            'source_data' => ['sources' => $sources],
            'status' => 'draft',
            'edited_at' => null,
            'prepared_by' => null,
            'prepared_at' => null,
            'approved_by' => null,
            'approved_at' => null,
            'sent_by' => null,
            'sent_at' => null,
            'scheduled_send_at' => null,
            'scheduled_send_format' => null,
            'auto_send_authorized_by' => null,
            'auto_send_authorized_at' => null,
            'last_send_error' => null,
            'archive_error' => null,
            'locked_by' => null,
            'locked_until' => null,
        ]);

        $this->recordAnalyticsSnapshot($report->fresh());

        $this->archiveGeneratedDocument($report->fresh(), $html);

        return $report;
    }

    /** @param array<string, array{type: string, id: int|string}> $sources */
    private function htmlForSources(array $sources, Carbon $periodStart, Carbon $periodEnd): string
    {
        $html = '';

        foreach ($sources as $sourceReference) {
            $modelClass = Relation::getMorphedModel($sourceReference['type']) ?? $sourceReference['type'];
            if (! is_a($modelClass, Model::class, true)) {
                continue;
            }

            $source = $modelClass::query()->find($sourceReference['id']);
            if ($source !== null) {
                $html .= $this->sourceHtml($source, $periodStart, $periodEnd);
            }
        }

        return $html;
    }

    private function archiveGeneratedDocument(MonitoringReport $report, string $generatedHtml): void
    {
        $document = $this->documentRenderer->render($report, $generatedHtml);
        $this->archiver->archive($report, $document['html']);
    }

    private function recordAnalyticsSnapshot(MonitoringReport $report): void
    {
        $this->snapshotRecorder->record(
            customer: $report->customer,
            periodStart: $report->period_start,
            metrics: [
                'pc_status' => $report->pc_status_summary,
                'security' => $report->security_summary,
                'activity' => $report->activity_summary,
                'presence' => $report->presence_summary,
                'network' => $report->network_devices_summary,
            ],
            source: 'business-insight-generation',
            engineVersion: 'analytics-v1',
        );
    }

    private function sourceHtml(Model $source, Carbon $periodStart, Carbon $periodEnd): string
    {
        if ($source instanceof MachineReport) {
            // Stesso template dettagliato (rating, IP, dischi, RAM, CPU,
            // problemi attivi, valutazione) del PDF allegato al pacchetto
            // relay - vedi WindowsHostReportRenderer. Se il payload non ha
            // il formato atteso (report_type diverso da quello Windows, o
            // dati grezzi mancanti), ripiega sulla riga riassuntiva.
            $payload = $this->enrichedPayloadFor($source, $periodStart, $periodEnd);
            if ($payload !== null) {
                return $this->hostReportRenderer->render($payload);
            }

            $machine = e($source->machine?->hostname ?: $source->machine?->machine_id ?: 'Macchina');
            $status = e($source->severity ?: $source->status ?: 'informativo');

            return "<h3>Controllo macchina: {$machine}</h3><p>Stato nel periodo: <strong>{$status}</strong>.</p>";
        }

        // Un AuditReport non aggiunge più testo al report: i suoi numeri
        // (problemi attivi, avvisi/errori SSL) li mostra il grafico fisso
        // "security_summary" (vedi securitySummaryFor()), non un paragrafo
        // che si accumulava ad ogni rilevazione dello stesso mese.
        return '';
    }

    private function hasDetailedPayload(Model $source): bool
    {
        return $source instanceof MachineReport
            && is_array($source->payload)
            && array_key_exists('data', $source->payload);
    }

    /**
     * Payload arricchito con Zabbix per una sorgente Windows valida, o null
     * se questa sorgente non ha il formato atteso (report_type diverso,
     * dati grezzi mancanti) - usato sia da sourceHtml() che da
     * pcStatusSummaryFor(), con cache per non chiamare Zabbix due volte
     * per la stessa sorgente nella stessa esecuzione.
     *
     * @return array<string, mixed>|null
     */
    private function enrichedPayloadFor(MachineReport $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        $payload = $source->payload ?? [];
        if ($payload === [] || ! array_key_exists('data', $payload)) {
            return null;
        }

        if ($this->enrichedPayloadCacheSourceId === $source->id) {
            return $this->enrichedPayloadCache;
        }

        $enriched = $this->enrichWithZabbix($payload, $source, $periodStart, $periodEnd);
        $this->enrichedPayloadCache = $enriched;
        $this->enrichedPayloadCacheSourceId = $source->id;

        return $enriched;
    }

    /**
     * Conteggi PC per stato per il grafico a torta fisso della pagina/stampa
     * (MonitoringReport::pc_status_summary) - null se la sorgente non porta
     * dati Windows utilizzabili (es. un AuditReport, o un MachineReport con
     * un payload diverso).
     *
     * @return array{total: int, ok: int, medium: int, critical: int, nd: int}|null
     */
    private function pcStatusSummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        $payload = $this->enrichedPayloadFor($source, $periodStart, $periodEnd);

        return $payload === null ? null : $this->hostReportRenderer->summaryCounts($payload);
    }

    /**
     * Problemi attivi/avvisi SSL/errori SSL per il grafico fisso di
     * sicurezza/rete - null se la sorgente non è un AuditReport.
     *
     * @return array{problems: int, ssl_warnings: int, ssl_errors: int}|null
     */
    private function securitySummaryFor(Model $source): ?array
    {
        if (! $source instanceof AuditReport) {
            return null;
        }

        return [
            'problems' => (int) $source->active_problems_count,
            'ssl_warnings' => (int) $source->ssl_warning_count,
            'ssl_errors' => (int) $source->ssl_error_count,
        ];
    }

    /**
     * Distribuzione dei PC per fascia di media oraria giornaliera stimata,
     * per il grafico a barre fisso della pagina/stampa (MonitoringReport::
     * activity_summary) - null se la sorgente non porta dati Windows
     * utilizzabili.
     *
     * @return array{buckets: array<string, int>, average: float|null}|null
     */
    private function activitySummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        // Stesso bug già risolto per presence_summary: il campo "totals"
        // del payload arriva da UNA SOLA macchina (quella che ha innescato
        // l'aggiornamento) - con l'agente per-PC la media finiva quasi
        // sempre vicina a zero. Uniamo le sessioni di TUTTE le macchine del
        // cliente nel periodo, stesso dato già usato da presenceSummaryFor()
        // - stesso interruttore "controllo ore" per cliente.
        if ($source->customer && $source->customer->presence_tracking_enabled) {
            $merged = $this->mergedUserActivityPayload($source->customer_id, $periodStart, $periodEnd);
            if ($merged !== null) {
                return $this->hostReportRenderer->activityHistogramFromSessions($merged);
            }
        }

        $payload = $this->enrichedPayloadFor($source, $periodStart, $periodEnd);

        return $payload === null ? null : $this->hostReportRenderer->activityHistogram($payload);
    }

    /**
     * Riepilogo + dettaglio completo di sessioni/inattività per PC, per la
     * sezione fissa "Presenze per PC" della pagina/stampa (MonitoringReport::
     * presence_summary) - null se la sorgente non porta dati Windows
     * utilizzabili. Stessa idea di pcStatusSummaryFor()/activitySummaryFor():
     * mai dentro l'html che il tecnico modifica.
     *
     * @return list<array<string, mixed>>|null
     */
    private function presenceSummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        // Sotto-opzione del bot, spuntabile per cliente: "controllo ore" -
        // se disattivata, niente presenze/ore in questo report, anche se il
        // resto del bot (salute PC, sicurezza) resta attivo.
        if ($source->customer && ! $source->customer->presence_tracking_enabled) {
            return null;
        }

        // A differenza di pc_status_summary (che Zabbix arricchisce già
        // con TUTTI i PC del gruppo, indipendentemente da quale sorgente
        // ha innescato l'aggiornamento - vedi enrichWithZabbix()), le
        // sessioni utente non hanno nessun "ripescaggio" simile: vengono
        // SOLO dal registro Security locale del PC che ha mandato QUESTO
        // report. Con l'agente per-PC (ognuno raccoglie solo se stesso),
        // usare enrichedPayloadFor($source, ...) - una sola sorgente -
        // faceva sparire tutti gli utenti già visti da altri PC ad ogni
        // nuovo report: bug reale, segnalato dall'utente ("perché c'è
        // solo mario.guerra?"). Va unito tra TUTTE le macchine del
        // cliente nel periodo, non preso da una sola sorgente.
        $payload = $this->mergedUserActivityPayload($source->customer_id, $periodStart, $periodEnd);
        if ($payload === null) {
            return null;
        }

        $idleIntervals = $this->zabbixIdleIntervalsFor($source->customer, $periodStart, $periodEnd);
        if ($idleIntervals !== []) {
            $payload['data']['zabbix_idle_intervals'] = $idleIntervals;
        }

        return $this->hostReportRenderer->presenceByUser($payload);
    }

    /**
     * Intervalli REALI di inattività (mouse/tastiera fermi) per ogni PC del
     * cliente, dal trigger Zabbix "Inattività prolungata" - vedi
     * ZabbixApiService::findIdleIntervalsForGroup(). Il sensore
     * (wifire.idle.seconds) veniva raccolto ma non letto da nessuna parte,
     * segnalato esplicitamente ("così non è fatto bene"): ora sostituisce
     * la stima dai buchi tra sessioni ovunque Zabbix ce l'ha configurato -
     * vedi WindowsHostReportRenderer::presenceSummaryForUser(). Prova ogni
     * sede del cliente con diagnostica di rete attiva, come
     * enrichWithZabbix() - un cliente con più sedi Zabbix separate avrà
     * intervalli solo per i PC della sede che risponde per prima con
     * qualcosa (raro: di solito un cliente ha un solo gruppo host Zabbix).
     *
     * @return array<string, list<array{started_at: string, minutes: int}>>
     */
    private function zabbixIdleIntervalsFor(?Customer $customer, Carbon $periodStart, Carbon $periodEnd): array
    {
        foreach ($customer?->sites ?? [] as $site) {
            if (! $site->hasNetworkDiagnostics()) {
                continue;
            }

            $intervals = $this->zabbix->findIdleIntervalsForGroup($site, $periodStart, $periodEnd);
            if ($intervals !== []) {
                return $intervals;
            }
        }

        return [];
    }

    /**
     * Unisce le sessioni Windows di TUTTE le macchine del cliente nel
     * periodo (non solo quella dell'ultimo report arrivato) - una sessione
     * puo' comparire identica in più report della stessa macchina (ogni
     * scansione completa riparte dal primo del mese, non solo da dove si
     * era fermata l'ultima volta): deduplicata per (PC, utente, inizio),
     * tenendo la versione del report più recente in caso di conflitto
     * (es. una sessione "incompleta" diventata "completa" in un report
     * successivo).
     *
     * @return array<string, mixed>|null
     */
    private function mergedUserActivityPayload(int $customerId, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        $reports = MachineReport::query()
            ->where('customer_id', $customerId)
            ->whereBetween('generated_at', [$periodStart, $periodEnd])
            ->orderBy('generated_at')
            ->get(['payload', 'generated_at']);

        if ($reports->isEmpty()) {
            return null;
        }

        $sessionsByKey = [];
        foreach ($reports as $report) {
            $sessions = data_get($report->payload, 'data.user_activity.sessions', []);
            if (! is_array($sessions)) {
                continue;
            }
            foreach ($sessions as $session) {
                if (! is_array($session)) {
                    continue;
                }
                $key = ($session['Computer'] ?? '').'|'.($session['User'] ?? '').'|'.($session['Start'] ?? '');
                $sessionsByKey[$key] = $session;
            }
        }

        if ($sessionsByKey === []) {
            return null;
        }

        return ['data' => ['user_activity' => ['status' => 'available', 'sessions' => array_values($sessionsByKey)]]];
    }

    /**
     * Calendario giorno-per-giorno del Safety Scanner (msert.exe) per il
     * periodo del report - stesso calcolo già usato per la scheda cliente
     * interna (SecurityScanDailySummaryBuilder), qui limitato al periodo del
     * report e serializzato in scalari (il cast 'array' del modello passa
     * per json_encode, che non sa gestire un oggetto Carbon). Null se il
     * cliente non ha ancora ricevuto nessuna scansione in questo periodo -
     * niente tabella vuota nel report.
     *
     * @return list<array{date: string, scanned_at: string, all_clean: bool, findings: array<int, array{hostname: string, message: string, resolved: bool}>}>|null
     */
    private function securityScanSummaryFor(Customer $customer, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        $days = SecurityScanDailySummaryBuilder::build($customer)
            ->filter(fn (array $day) => $day['date']->betweenIncluded($periodStart, $periodEnd))
            ->map(fn (array $day) => [
                'date' => $day['date']->toDateString(),
                'scanned_at' => $day['scanned_at']->toDateTimeString(),
                'all_clean' => $day['all_clean'],
                'findings' => $day['findings'],
            ])
            ->values()
            ->all();

        return $days === [] ? null : $days;
    }

    /**
     * Elenco degli apparati di rete (switch/AP/firewall/router) per la
     * sezione fissa "Apparati di rete" della pagina di gestione
     * (MonitoringReport::network_devices_summary) - stessa idea di
     * presenceSummaryFor(): mai dentro l'html che il tecnico modifica, e
     * mai nel report che il cliente riceve (tolta da lì su richiesta
     * esplicita, stessa idea di securitySummaryFor()).
     *
     * @return list<array<string, mixed>>|null
     */
    private function networkDevicesSummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        $payload = $this->enrichedPayloadFor($source, $periodStart, $periodEnd);

        return $payload === null ? null : $this->hostReportRenderer->networkDevices($payload);
    }

    /**
     * L'agente locale raccoglie da solo l'inventario di dominio (tutti i PC,
     * password in scadenza) e il disco DEL SOLO PC su cui gira - CPU/RAM/
     * rete/IP arrivano invece da Zabbix, che il gestionale interroga in
     * locale (mai il proxy nella rete del cliente, per decisione
     * architetturale). Qui prendiamo TUTTO il gruppo host Zabbix della
     * sede, non solo il PC dell'agente: WindowsHostReportRenderer disegna
     * una tabella con rating per ciascuno, così un cliente con 30 PC su
     * Zabbix vede 30 valutazioni, non solo quella del PC con l'agente.
     * Aggiunge anche i periodi di INATTIVITÀ del periodo per ciascun host
     * (il PC era spento/irraggiungibile, non "l'utente non lavorava" - le
     * ore lavorate vere arrivano dal bot, login/logout reali, non da
     * qui), quando Zabbix ha il trigger giusto per calcolarle (vedi
     * ZabbixApiService::findActivityHoursForGroup()). Se il pacchetto
     * arriva già con zabbix_hosts popolato (nessun caso oggi, ma non è
     * escluso in futuro) non lo tocca. Se Zabbix non è configurato per
     * nessuna sede del cliente, o è irraggiungibile - resta solo
     * l'inventario locale (ZabbixApiService non lancia mai eccezioni, per
     * progetto).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichWithZabbix(array $payload, MachineReport $source, Carbon $periodStart, Carbon $periodEnd): array
    {
        // Per il testo "Dal 1/09 al 3/09: media X h/giorno" in
        // WindowsHostReportRenderer - lo stesso periodo che
        // ZabbixApiService::findActivityHoursForGroup() usa già per
        // calcolare hours/daily_average (dal primo del mese al momento
        // della scansione, mai oltre "adesso").
        $payload['activity_period_from'] = $periodStart->toDateString();
        $payload['activity_period_to'] = $periodEnd->copy()->min(now())->toDateString();

        if (! empty($payload['data']['zabbix_hosts'] ?? [])) {
            return $payload;
        }

        foreach ($source->customer?->sites ?? [] as $site) {
            if (! $site->hasNetworkDiagnostics()) {
                continue;
            }

            $hosts = $this->zabbix->findAllHostsInGroup($site);
            if ($hosts === []) {
                continue;
            }

            $activityByHost = $this->zabbix->findActivityHoursForGroup($site, $periodStart, $periodEnd);
            foreach ($hosts as &$host) {
                $activity = $activityByHost[$host['hostid']] ?? null;
                if ($activity !== null) {
                    $host['metrics']['activity'] = $activity;
                }
            }
            unset($host);

            $payload['data']['zabbix_hosts'] = $hosts;
            $payload['data']['zabbix_problems'] = $this->zabbix->findActiveProblemsForGroup($site);

            return $payload;
        }

        return $payload;
    }
}
