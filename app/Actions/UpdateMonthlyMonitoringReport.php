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
use App\Support\DeviceUptimeAnalyzer;
use App\Support\SecurityScanDailySummaryBuilder;
use App\Support\WindowsHostReportRenderer;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;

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

    /**
     * Cache di deviceUptimeSummaryFor()/mergedDeviceEventsPayload() per
     * (cliente, periodo) - non per singola sorgente come sopra, perché il
     * dato è già di per sé un'aggregazione di TUTTE le macchine del
     * cliente nel periodo (mergedDeviceEventsPayload() interroga per
     * customer_id, non per machine_id). Senza questa cache, la stessa
     * query customer-wide con cursor()/JSON_EXTRACT su ogni MachineReport
     * del periodo girava fino a 3 volte per la stessa chiamata a
     * execute()/regenerate() sulla stessa sorgente (creazione del report,
     * arricchimento del punteggio PC, merge nella tabella Salute PC) -
     * trovato in code review il 15/09/2026, corretto qui invece di
     * lasciarlo com'era.
     */
    private ?array $deviceUptimeCache = null;

    private ?string $deviceUptimeCacheKey = null;

    /**
     * Cache delle sessioni sbloccate per (cliente, periodo) durante un
     * singolo execute()/regenerate(): withMonthlyHardwareAverages() viene
     * chiamato per più sorgenti dello stesso report mensile, ma le sessioni
     * customer-wide sono identiche. Ricalcolarle ogni volta ha causato
     * timeout del worker mentre riparsava migliaia di Start/End con Carbon.
     *
     * @var array<string, array<string, list<array{start: Carbon, end: Carbon}>>>
     */
    private array $unlockedSessionsCache = [];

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
                'security_scan_summary' => $this->securityScanSummaryFor($customer, $periodStart, $periodEnd),
                'device_uptime_summary' => $this->deviceUptimeSummaryFor($source, $periodStart, $periodEnd),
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
            // Calcolato PRIMA di pc_status_summary: correzione Fase 3
            // (15/09/2026, richiesto esplicitamente, "non voglio mille
            // sezioni nuove separate") - ore accensione/spegnimenti
            // anomali/eventi Windows finiscono DENTRO ogni riga della
            // tabella Salute PC (vedi DeviceUptimeAnalyzer::mergeIntoPcDetails()),
            // non in una sezione a sé. device_uptime_summary resta comunque
            // salvato per conto suo (usato anche da mergeIntoPcDetails).
            $deviceUptime = $this->deviceUptimeSummaryFor($source, $periodStart, $periodEnd);
            if ($deviceUptime !== null) {
                $changes['device_uptime_summary'] = $deviceUptime;
            }
            $deviceUsage = $this->deviceUsageSummaryFor($source, $periodStart, $periodEnd);
            $summary = $this->pcStatusSummaryFor($source, $periodStart, $periodEnd);
            if ($summary !== null) {
                $payload = $this->enrichedPayloadFor($source, $periodStart, $periodEnd);
                $details = $payload === null ? [] : $this->hostReportRenderer->healthDetails($payload);
                $details = app(DeviceUptimeAnalyzer::class)->mergeIntoPcDetails($details, $deviceUptime['details'] ?? [], $deviceUsage['details'] ?? []);
                $unavailable = $payload === null ? [] : $this->hostReportRenderer->unavailableDetails($payload);
                [$pcStatusDetails, $pcStatusUnavailable] = $this->pcStatusRowsFromExistingSummary($report->pc_status_summary ?? []);
                $this->mergePcStatusRows($pcStatusDetails, $pcStatusUnavailable, $details, $unavailable, $source);
                $changes['pc_status_summary'] = $this->mergedPcStatusSummary($pcStatusDetails, $pcStatusUnavailable);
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

        $latestMachineReports = $this->latestMachineReportsForPeriod($customer, $report->period_start, $report->period_end);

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
        $deviceUptimeSummary = null;
        $pcStatusDetails = [];
        $pcStatusUnavailable = [];

        if ($latestAudit) {
            $html .= $this->sourceHtml($latestAudit, $report->period_start, $report->period_end);
            $sources[$latestAudit->getMorphClass().':'.$latestAudit->getKey()] = ['type' => $latestAudit->getMorphClass(), 'id' => $latestAudit->getKey()];
            $securitySummary = $this->securitySummaryFor($latestAudit);
        }

        $latestDetailedReport = $latestMachineReports->first(fn (MachineReport $machineReport): bool => $this->hasDetailedPayload($machineReport));

        foreach ($latestMachineReports as $machineReport) {
            $sources[$machineReport->getMorphClass().':'.$machineReport->getKey()] = ['type' => $machineReport->getMorphClass(), 'id' => $machineReport->getKey()];

            // Il corpo HTML resta compatto e continua a usare una sola
            // sorgente dettagliata principale, ma il riepilogo fisso
            // "Salute PC" deve fondere l'ultimo report valido di OGNI
            // macchina: con la pipeline per-PC ogni agente invia il suo
            // dettaglio, quindi saltarlo qui significherebbe salvarlo in
            // sources senza mostrarlo nella tabella finale.
            $deviceUptime = $this->deviceUptimeSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($deviceUptime !== null) {
                $deviceUptimeSummary = $deviceUptime;
            }
            $deviceUsage = $this->deviceUsageSummaryFor($machineReport, $report->period_start, $report->period_end);
            $summary = $this->pcStatusSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($summary !== null) {
                $payload = $this->enrichedPayloadFor($machineReport, $report->period_start, $report->period_end);
                $details = $payload === null ? [] : $this->hostReportRenderer->healthDetails($payload);
                $details = app(DeviceUptimeAnalyzer::class)->mergeIntoPcDetails($details, $deviceUptime['details'] ?? [], $deviceUsage['details'] ?? []);
                $unavailable = $payload === null ? [] : $this->hostReportRenderer->unavailableDetails($payload);
                $this->mergePcStatusRows($pcStatusDetails, $pcStatusUnavailable, $details, $unavailable, $machineReport);
                $pcStatusSummary = $this->mergedPcStatusSummary($pcStatusDetails, $pcStatusUnavailable);
            }

            if ($this->hasDetailedPayload($machineReport) && ! $machineReport->is($latestDetailedReport)) {
                continue;
            }

            $html .= $this->sourceHtml($machineReport, $report->period_start, $report->period_end);
            // Calcolato PRIMA di pc_status_summary, stesso motivo di execute():
            // ore accensione/spegnimenti anomali/eventi Windows finiscono
            // dentro ogni riga della tabella Salute PC, non in una sezione
            // a sé (DeviceUptimeAnalyzer::mergeIntoPcDetails()).
            $activity = $this->activitySummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($activity !== null) {
                $activitySummary = $activity;
            }
            $presence = $this->presenceSummaryFor($machineReport, $report->period_start, $report->period_end);
            if ($presence !== null) {
                $presenceSummary = $presence;
            }
        }

        $report->update([
            'content' => null,
            'pc_status_summary' => $pcStatusSummary,
            'security_summary' => $securitySummary,
            'activity_summary' => $activitySummary,
            'presence_summary' => $presenceSummary,
            'device_uptime_summary' => $deviceUptimeSummary,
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

    /**
     * @return Collection<int, MachineReport>
     */
    private function latestMachineReportsForPeriod(Customer $customer, Carbon $periodStart, Carbon $periodEnd): Collection
    {
        $latestIds = $this->latestMachineReportIdsForPeriod($customer->id, $periodStart, $periodEnd->copy()->endOfDay());

        return MachineReport::query()
            ->whereIn('id', $latestIds)
            ->with(['customer', 'machine'])
            ->orderBy('machine_id')
            ->get();
    }

    /**
     * ID dell'ultimo MachineReport per macchina nel periodo - condiviso da
     * chi ha bisogno solo dell'ultima rilevazione per PC (bug reale,
     * 16/09/2026: un cliente con 31 PC e 3147 report nel mese mandava in
     * OOM il worker perché unlockedSessionsByHost()/mergedDeviceEventsPayload()/
     * mergedUserActivityPayload() scansionavano TUTTI i 3147 report invece
     * di limitarsi all'ultimo per PC. Sicuro perché il bot manda sessioni
     * ed eventi in forma CUMULATIVA fin dall'inizio del mese ad ogni giro
     * (verificato con dati reali: "period_from" è sempre il primo del
     * mese) - l'ultimo report di un PC contiene già tutto quello che i
     * report più vecchi dello stesso PC avrebbero aggiunto, leggerli tutti
     * è ridondante al 100%. NON usare questo helper per dati che sono
     * un'istantanea del solo momento della rilevazione (RAM/CPU/disco):
     * quelli richiedono davvero ogni singolo campione per fare una media
     * vera (vedi withMonthlyHardwareAverages()).
     *
     * @return list<int>
     */
    private function latestMachineReportIdsForPeriod(int $customerId, Carbon $periodStart, Carbon $periodEnd): array
    {
        return MachineReport::query()
            ->select(['id', 'machine_id', 'generated_at'])
            ->where('customer_id', $customerId)
            ->whereBetween('generated_at', [$periodStart, $periodEnd])
            ->orderByDesc('generated_at')
            ->orderByDesc('id')
            ->get()
            ->unique('machine_id')
            ->pluck('id')
            ->all();
    }

    /**
     * @param  array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>  $detailsByKey
     * @param  array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>  $unavailableByKey
     * @param  list<array<string, mixed>>  $details
     * @param  list<array<string, mixed>>  $unavailable
     */
    private function mergePcStatusRows(array &$detailsByKey, array &$unavailableByKey, array $details, array $unavailable, MachineReport $source): void
    {
        $sourceTime = (int) ($source->generated_at ?? $source->created_at ?? now())->getTimestamp();

        foreach ($details as $row) {
            $key = $this->pcStatusRowKey($row);
            if ($key === '') {
                continue;
            }

            $existing = $detailsByKey[$key] ?? null;
            if ($existing === null || $this->pcStatusSourceIsNewer($sourceTime, $source->id, $existing)) {
                $detailsByKey[$key] = ['row' => $row, 'generated_at' => $sourceTime, 'source_id' => $source->id];
            }

            unset($unavailableByKey[$key]);
        }

        foreach ($unavailable as $row) {
            $key = $this->pcStatusRowKey($row);
            if ($key === '') {
                continue;
            }

            $existingDetail = $detailsByKey[$key] ?? null;
            if ($existingDetail !== null) {
                // Regola OR tra fonti (bot/Zabbix/AD): se almeno una fonte
                // ha dati tecnici validi per il PC, la postazione deve
                // restare nella tabella Salute PC. Una fonte più recente che
                // vede solo "senza dati" non deve cancellare dati validi già
                // trovati da un'altra fonte nello stesso periodo.
                continue;
            }

            $existing = $unavailableByKey[$key] ?? null;
            if ($existing === null || $this->pcStatusSourceIsNewer($sourceTime, $source->id, $existing)) {
                $unavailableByKey[$key] = ['row' => $row, 'generated_at' => $sourceTime, 'source_id' => $source->id];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{0: array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>, 1: array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>}
     */
    private function pcStatusRowsFromExistingSummary(array $summary): array
    {
        $detailsByKey = [];
        $unavailableByKey = [];

        foreach (data_get($summary, 'details', []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = $this->pcStatusRowKey($row);
            if ($key !== '') {
                $detailsByKey[$key] = ['row' => $row, 'generated_at' => 0, 'source_id' => 0];
            }
        }

        foreach (data_get($summary, 'unavailable', []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = $this->pcStatusRowKey($row);
            if ($key !== '' && ! array_key_exists($key, $detailsByKey)) {
                $unavailableByKey[$key] = ['row' => $row, 'generated_at' => 0, 'source_id' => 0];
            }
        }

        return [$detailsByKey, $unavailableByKey];
    }

    /**
     * @param  array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>  $detailsByKey
     * @param  array<string, array{row: array<string, mixed>, generated_at: int, source_id: int}>  $unavailableByKey
     * @return array{total: int, ok: int, medium: int, critical: int, nd: int, details: list<array<string, mixed>>, unavailable: list<array<string, mixed>>}
     */
    private function mergedPcStatusSummary(array $detailsByKey, array $unavailableByKey): array
    {
        $details = collect($detailsByKey)->pluck('row')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $unavailable = collect($unavailableByKey)->pluck('row')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $scores = $details->pluck('score')->map(fn (mixed $score): ?int => is_numeric($score) ? (int) $score : null);

        return [
            'total' => $details->count() + $unavailable->count(),
            'ok' => $scores->filter(fn (?int $score): bool => $score === 5)->count(),
            'medium' => $scores->filter(fn (?int $score): bool => $score !== null && $score >= 3 && $score <= 4)->count(),
            'critical' => $scores->filter(fn (?int $score): bool => $score !== null && $score <= 2)->count(),
            'nd' => $scores->filter(fn (?int $score): bool => $score === null)->count() + $unavailable->count(),
            'details' => $details->all(),
            'unavailable' => $unavailable->all(),
        ];
    }

    /** @param  array<string, mixed>  $row */
    private function pcStatusRowKey(array $row): string
    {
        $value = (string) (data_get($row, 'machine_id')
            ?: data_get($row, 'hostname')
            ?: data_get($row, 'name')
            ?: data_get($row, 'host')
            ?: data_get($row, 'ip')
            ?: '');
        $value = trim($value);

        return strtolower(explode('.', $value)[0] ?? $value);
    }

    /** @param  array{generated_at: int, source_id: int}  $existing */
    private function pcStatusSourceIsNewer(int $sourceTime, int $sourceId, array $existing): bool
    {
        return $sourceTime > $existing['generated_at']
            || ($sourceTime === $existing['generated_at'] && $sourceId > $existing['source_id']);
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
        $enriched = $this->withMonthlyHardwareAverages($enriched, $source, $periodStart, $periodEnd);
        $enriched = $this->withDeviceUptimeSignals($enriched, $source, $periodStart, $periodEnd);
        $this->enrichedPayloadCache = $enriched;
        $this->enrichedPayloadCacheSourceId = $source->id;

        return $enriched;
    }

    /**
     * Chiarimento calcolo dati hardware (richiesto esplicitamente,
     * 11/09/2026): il Business Insight è un report MENSILE - RAM e CPU
     * devono rappresentare la media del periodo, non l'ultima lettura
     * istantanea (quella resta corretta per il disco libero e per lo stato
     * generale della postazione, invariati qui). Inietta
     * ram_used_percent_avg/cpu_used_percent_avg per ogni host del payload,
     * media delle rilevazioni della STESSA postazione nel periodo,
     * abbinate per NOME host (non per riga MachineReport: un vecchio
     * agente "a giro WMI" può riportare più PC nella stessa riga,
     * condividendo lo stesso machine_id del collector - il nome del
     * singolo host resta l'unico modo corretto di seguirlo nel tempo).
     *
     * Il punteggio 1-5 della postazione (rating(), quindi anche "Stato
     * PC"/Digital Health Score) e la descrizione dei problemi restano
     * legati alla lettura più recente - deciso così perché segnalano
     * criticità ORA, non un andamento medio che ne attenuerebbe i picchi;
     * la richiesta riguardava solo il DATO mostrato come "RAM"/"CPU", non
     * la logica di criticità già esistente.
     */
    private function withMonthlyHardwareAverages(array $payload, MachineReport $source, Carbon $periodStart, Carbon $periodEnd): array
    {
        $zabbixHosts = data_get($payload, 'data.zabbix_hosts');
        $remoteHosts = data_get($payload, 'data.remote_metrics.0.value');
        $hasZabbixHosts = is_array($zabbixHosts) && $zabbixHosts !== [];
        $hasRemoteHosts = is_array($remoteHosts) && $remoteHosts !== [];
        if (! $hasZabbixHosts && ! $hasRemoteHosts) {
            return $payload;
        }

        // Sessioni sbloccate per PC (richiesto esplicitamente, 16/09/2026:
        // "la CPU media deve riflettere solo le ore di uso reale") - un PC
        // acceso 24/7 ma usato solo 8 ore al giorno mostrava una media CPU
        // bassa perché includeva anche notti/weekend a riposo, non solo le
        // ore effettive di lavoro. Stessa fonte/stesso concetto già usato
        // per "Ore accensione" (DeviceUptimeAnalyzer::summarizeUsage()),
        // qui usato per FILTRARE quali campioni CPU contano nella media,
        // non per calcolare ore. Un campione CPU raccolto quando NESSUNA
        // sessione risulta sbloccata su quel PC in quel momento viene
        // escluso dalla media.
        $sessionsByHost = $this->unlockedSessionsByHost($source->customer_id, $periodStart, $periodEnd);

        // Se il report viene generato prima della fine del mese, la media
        // arriva fino ad ADESSO, non fino alla fine del mese (che non è
        // ancora successa) - richiesto esplicitamente, 11/09/2026: "se il
        // report viene generato prima della fine del mese, la media deve
        // arrivare fino al giorno/ora di generazione del report". Stesso
        // principio già usato per activity_period_to sopra in
        // enrichWithZabbix().
        $periodEndClamped = $periodEnd->copy()->endOfDay()->min(now());

        if ($hasZabbixHosts) {
            // BUG REALE trovato il 14/09/2026: questa query selezionava
            // l'intera colonna `payload` (JSON, casta automaticamente da
            // Eloquent) per OGNI report storico della macchina nel periodo,
            // solo per leggere due numeri (ram/cpu) per host - inclusi i
            // report con il log attività Windows da migliaia di eventi
            // (vedi Causa #9/#11 in docs/DEBUG_GESTIONALE_TOTALE.md), pesanti
            // anche centinaia di KB l'uno. Con decine/centinaia di report
            // accumulati per macchina (backlog del 14/09/2026), la
            // rigenerazione di un solo Business Insight ha superato il
            // timeout di nginx (504) - non un limite arbitrario, un vero
            // trasferimento/decodifica di megabyte di dati mai usati.
            // JSON_EXTRACT lato MySQL prende solo `data.zabbix_hosts`
            // (piccolo) invece di tutto il payload: niente più giro a vuoto.
            $historyHosts = MachineReport::query()
                ->where('customer_id', $source->customer_id)
                ->where('machine_id', $source->machine_id)
                ->whereBetween('generated_at', [$periodStart, $periodEndClamped])
                ->selectRaw("JSON_EXTRACT(payload, '$.data.zabbix_hosts') as zabbix_hosts_json, generated_at")
                ->cursor()
                ->flatMap(function (MachineReport $row): array {
                    $hosts = json_decode((string) $row->zabbix_hosts_json, true) ?? [];

                    return collect($hosts)->map(function (array $host) use ($row): array {
                        $host['_generated_at'] = $row->generated_at;

                        return $host;
                    })->all();
                });

            foreach ($zabbixHosts as $index => $host) {
                $hostName = (string) (data_get($host, 'name') ?: data_get($host, 'host'));
                $sameHost = $historyHosts->filter(
                    fn (array $historyHost): bool => (string) (data_get($historyHost, 'name') ?: data_get($historyHost, 'host')) === $hostName
                );
                $cpuSamples = $this->filterToUnlockedSessions($sameHost, $hostName, $sessionsByHost);

                $payload['data']['zabbix_hosts'][$index]['metrics']['ram_used_percent_avg'] = $this->averageMetric($sameHost, fn (array $h) => data_get($h, 'metrics.ram_used_percent'));
                $payload['data']['zabbix_hosts'][$index]['metrics']['cpu_used_percent_avg'] = $this->averageMetric($cpuSamples, fn (array $h) => data_get($h, 'metrics.cpu_used_percent'));
            }
        }

        if ($hasRemoteHosts) {
            // Stessa media mensile di sopra, ma per i PC raccolti
            // dall'agente diretto (WifireAgent.exe via monitor-local.ps1),
            // non da Zabbix - BUG REALE trovato il 15/09/2026 (verificato
            // leggendo il codice, non solo a occhio): questa funzione
            // esisteva SOLO per `data.zabbix_hosts`, quindi per un PC senza
            // Zabbix (la maggior parte dei PC in modalità diretta) le
            // colonne "RAM media"/"CPU media" mostravano sempre e solo
            // l'ultima lettura istantanea, mai una vera media del mese,
            // anche con decine di report accumulati. Il formato qui è
            // diverso da zabbix_hosts (PascalCase, nessun sotto-oggetto
            // "metrics" - viene da un oggetto PowerShell serializzato
            // direttamente, non da un array associativo scritto a mano),
            // quindi le chiavi History/estrazione sono diverse ma il
            // principio e' identico.
            $historyRemoteHosts = MachineReport::query()
                ->where('customer_id', $source->customer_id)
                ->where('machine_id', $source->machine_id)
                ->whereBetween('generated_at', [$periodStart, $periodEndClamped])
                ->selectRaw("JSON_EXTRACT(payload, '$.data.remote_metrics') as remote_metrics_json, generated_at")
                ->cursor()
                ->flatMap(function (MachineReport $row): array {
                    $pages = json_decode((string) $row->remote_metrics_json, true) ?? [];
                    $hosts = collect($pages)->flatMap(fn (array $page): array => $page['value'] ?? []);

                    return $hosts->map(function (array $host) use ($row): array {
                        $host['_generated_at'] = $row->generated_at;

                        return $host;
                    })->all();
                });

            foreach ($remoteHosts as $index => $host) {
                $hostName = (string) (data_get($host, 'Name') ?: data_get($host, 'Host'));
                $sameHost = $historyRemoteHosts->filter(
                    fn (array $historyHost): bool => (string) (data_get($historyHost, 'Name') ?: data_get($historyHost, 'Host')) === $hostName
                );
                $cpuSamples = $this->filterToUnlockedSessions($sameHost, $hostName, $sessionsByHost);

                $payload['data']['remote_metrics'][0]['value'][$index]['RamUsedPercentAvg'] = $this->averageMetric($sameHost, fn (array $h) => data_get($h, 'RamUsedPercent'));
                $payload['data']['remote_metrics'][0]['value'][$index]['CpuUsedPercentAvg'] = $this->averageMetric($cpuSamples, fn (array $h) => data_get($h, 'CpuUsedPercent'));
            }
        }

        return $payload;
    }

    /**
     * Sessioni Windows sbloccate di TUTTE le macchine del cliente nel
     * periodo, raggruppate per PC (nome minuscolo) - usate SOLO per capire
     * "in quale finestra di tempo il PC era davvero in uso", non per
     * calcolare ore (quello resta DeviceUptimeAnalyzer::summarizeUsage()).
     * Nessuna deduplicazione: qui serve solo sapere SE un istante ricade
     * dentro una sessione, una sessione ripetuta identica in più report non
     * cambia la risposta.
     *
     * @return array<string, list<array{start: Carbon, end: Carbon}>>
     */
    private function unlockedSessionsByHost(int $customerId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $cacheKey = implode('|', [
            $customerId,
            $periodStart->copy()->startOfSecond()->toIso8601String(),
            $periodEnd->copy()->endOfDay()->toIso8601String(),
        ]);
        if (array_key_exists($cacheKey, $this->unlockedSessionsCache)) {
            return $this->unlockedSessionsCache[$cacheKey];
        }

        $reports = MachineReport::query()
            ->whereIn('id', $this->latestMachineReportIdsForPeriod($customerId, $periodStart, $periodEnd))
            ->selectRaw("JSON_EXTRACT(payload, '$.data.user_activity.sessions') as user_activity_sessions_json")
            ->cursor();

        $byHost = [];
        foreach ($reports as $report) {
            $sessions = json_decode((string) $report->user_activity_sessions_json, true) ?? [];
            if (! is_array($sessions)) {
                continue;
            }
            foreach ($sessions as $session) {
                if (! is_array($session) || blank($session['Computer'] ?? null) || blank($session['Start'] ?? null) || blank($session['End'] ?? null)) {
                    continue;
                }
                $key = strtolower((string) $session['Computer']);
                $byHost[$key][] = ['start' => Carbon::parse($session['Start']), 'end' => Carbon::parse($session['End'])];
            }
        }

        return $this->unlockedSessionsCache[$cacheKey] = $byHost;
    }

    /**
     * Filtra i campioni storici (CPU) a quelli raccolti mentre il PC aveva
     * DAVVERO una sessione sbloccata in corso - vedi unlockedSessionsByHost()
     * e il commento in withMonthlyHardwareAverages(). Se il filtro non
     * lascia NESSUN campione (es. nessun dato di sessione disponibile per
     * questo PC, o i pochi campioni raccolti non cadono mai dentro una
     * sessione nota), si ripiega sull'intero storico invece di mostrare
     * "Dato non disponibile" - un dato meno preciso resta sempre meglio di
     * nessun dato (stesso principio già seguito ovunque in questo file).
     *
     * @param  Enumerable<int, array<string, mixed>>  $samples  con '_generated_at' impostato da chi chiama - Collection o LazyCollection a seconda di chi chiama (::cursor() produce LazyCollection)
     * @param  array<string, list<array{start: Carbon, end: Carbon}>>  $sessionsByHost
     * @return Enumerable<int, array<string, mixed>>
     */
    private function filterToUnlockedSessions(Enumerable $samples, string $hostName, array $sessionsByHost): Enumerable
    {
        $sessions = $sessionsByHost[strtolower($hostName)] ?? [];
        if ($sessions === []) {
            return $samples;
        }

        $filtered = $samples->filter(function (array $sample) use ($sessions): bool {
            $generatedAt = $sample['_generated_at'] ?? null;
            if (blank($generatedAt)) {
                return false;
            }
            $time = Carbon::parse($generatedAt);

            foreach ($sessions as $session) {
                if ($session['start']->lte($time) && $session['end']->gte($time)) {
                    return true;
                }
            }

            return false;
        });

        return $filtered->isEmpty() ? $samples : $filtered;
    }

    /**
     * Punteggio 1-5 della postazione (correzione 16/09/2026, richiesta
     * esplicitamente: "le note attive sono una stronzata, voglio una
     * valutazione oggettiva" - vedi anche WindowsHostReportRenderer::rating()):
     * inietta `windows_events_severity` ('ok'/'medium'/'critical') per ogni
     * host del payload, così `rating()` può farne un fattore del punteggio
     * al posto dei problemi Zabbix (rimossi dal calcolo, restano solo come
     * colonna informativa "Note attive").
     *
     * Iniettato PRIMA che WindowsHostReportRenderer costruisca sia l'HTML
     * narrativo (sourceHtml() -> render(), con "REGOLARE/MEDIO/CRITICO"
     * scritto nel testo) sia la tabella strutturata (healthDetails(), per
     * la dashboard V2) - un'unica fonte per il punteggio, non due calcoli
     * separati che potrebbero disallinearsi mostrando un voto diverso nei
     * due punti dello stesso report.
     *
     * Abbinamento per NOME host, stesso principio di
     * withMonthlyHardwareAverages() sopra - mai per riga MachineReport.
     */
    private function withDeviceUptimeSignals(array $payload, MachineReport $source, Carbon $periodStart, Carbon $periodEnd): array
    {
        $deviceUptime = $this->deviceUptimeSummaryFor($source, $periodStart, $periodEnd);
        $severityByComputer = collect($deviceUptime['details'] ?? [])
            ->keyBy(fn (array $device): string => strtolower((string) $device['computer']))
            ->map(fn (array $device) => data_get($device, 'windows_events.severity'));

        if ($severityByComputer->isEmpty()) {
            return $payload;
        }

        $zabbixHosts = data_get($payload, 'data.zabbix_hosts', []);
        foreach ($zabbixHosts as $index => $host) {
            $hostName = strtolower((string) (data_get($host, 'name') ?: data_get($host, 'host')));
            $severity = $severityByComputer->get($hostName);
            if ($severity !== null) {
                $payload['data']['zabbix_hosts'][$index]['metrics']['windows_events_severity'] = $severity;
            }
        }

        $remoteHosts = data_get($payload, 'data.remote_metrics.0.value', []);
        foreach ($remoteHosts as $index => $host) {
            $hostName = strtolower((string) (data_get($host, 'Name') ?: data_get($host, 'Host')));
            $severity = $severityByComputer->get($hostName);
            if ($severity !== null) {
                $payload['data']['remote_metrics'][0]['value'][$index]['WindowsEventsSeverity'] = $severity;
            }
        }

        return $payload;
    }

    /**
     * @param  Enumerable<int, array<string, mixed>>  $hosts
     */
    private function averageMetric(Enumerable $hosts, Closure $extractor): ?float
    {
        $values = $hosts
            ->map($extractor)
            ->filter(fn ($value): bool => is_numeric($value))
            ->map(fn ($value): float => (float) $value);

        return $values->isEmpty() ? null : round((float) $values->avg(), 1);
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
     * Fase 3 "Nuovi controlli PC" (15/09/2026): ore medie di accensione +
     * spegnimenti anomali per PC - dato orientato al DISPOSITIVO, quindi
     * MAI dietro `presence_tracking_enabled` (quello è "controllo ore"
     * delle PERSONE, un concetto diverso: un cliente può voler sapere se
     * i suoi PC si spengono in modo anomalo anche senza voler tracciare
     * chi li usa). Nessuna chiamata Zabbix qui: gli Event ID 6005/6006/
     * 6008 arrivano dal registro Security locale letto da
     * windows_activity.ps1, già dentro ogni MachineReport - vedi
     * DeviceUptimeAnalyzer.
     *
     * @return array{details: list<array<string, mixed>>}|null
     */
    private function deviceUptimeSummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        $cacheKey = $source->customer_id.'|'.$periodStart->toDateString().'|'.$periodEnd->toDateString();
        if ($this->deviceUptimeCacheKey === $cacheKey) {
            return $this->deviceUptimeCache;
        }

        $events = $this->mergedDeviceEventsPayload($source->customer_id, $periodStart, $periodEnd);
        $details = $events === [] ? [] : app(DeviceUptimeAnalyzer::class)->summarize($events, $periodStart, $periodEnd);
        $result = $details === [] ? null : ['details' => $details];

        $this->deviceUptimeCacheKey = $cacheKey;
        $this->deviceUptimeCache = $result;

        return $result;
    }

    /**
     * "Ore accensione" ridefinita (15/09/2026, richiesto esplicitamente): non
     * più "PC fisicamente acceso" (boot->shutdown, sopra) ma "postazione
     * davvero in uso" - sessione utente sbloccata, non in sospensione/
     * blocco. Riusa le stesse sessioni già assemblate dal bot per
     * "Attività PC" (mergedUserActivityPayload(), login/unlock->lock/
     * logout/session_end) - qui aggregate per COMPUTER invece che per
     * utente, così più utenti sullo stesso PC (raro, ma possibile con
     * account condivisi) non vengono persi né sommati due volte se le
     * sessioni si sovrappongono (DeviceUptimeAnalyzer::summarizeUsage()
     * unisce gli intervalli sovrapposti prima di sommare).
     *
     * @return array{details: list<array<string, mixed>>}|null
     */
    private function deviceUsageSummaryFor(Model $source, Carbon $periodStart, Carbon $periodEnd): ?array
    {
        if (! $source instanceof MachineReport) {
            return null;
        }

        $payload = $this->mergedUserActivityPayload($source->customer_id, $periodStart, $periodEnd);
        $sessions = data_get($payload, 'data.user_activity.sessions', []);
        if (! is_array($sessions) || $sessions === []) {
            return null;
        }

        $details = app(DeviceUptimeAnalyzer::class)->summarizeUsage($sessions, $periodStart, $periodEnd);

        return $details === [] ? null : ['details' => $details];
    }

    /**
     * Unisce gli eventi avvio/spegnimento/sospensione (Type boot/shutdown/
     * unexpected_shutdown/sleep/resume - Event ID 6005/6006/6008/42/1) di
     * TUTTE le macchine del cliente nel periodo, stesso identico principio
     * già usato da mergedUserActivityPayload() per le sessioni utente (un
     * report arriva da UN SOLO PC, va unito con gli altri per avere il
     * quadro del cliente): dedup per (PC, tipo, orario), tenendo la
     * versione più recente in caso di conflitto. Stessa ottimizzazione
     * query (JSON_EXTRACT + cursor() invece di caricare l'intero payload)
     * già applicata a mergedUserActivityPayload() dopo il problema di
     * memoria risolto sulla stessa colonna.
     *
     * sleep/resume servono a DeviceUptimeAnalyzer solo per riconoscere un
     * 6008 dovuto a un ciclo di sospensione/ibernazione pianificato (GPO)
     * invece di un vero guasto - richiesto esplicitamente dopo il caso
     * reale DESKTOP-3CO4HG5 (55 "spegnimenti anomali" ogni 30 minuti,
     * spiegati da una policy di ibernazione, non da un problema hardware).
     *
     * @return list<array<string, mixed>>
     */
    private function mergedDeviceEventsPayload(int $customerId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $reports = MachineReport::query()
            ->whereIn('id', $this->latestMachineReportIdsForPeriod($customerId, $periodStart, $periodEnd))
            ->orderBy('generated_at')
            ->selectRaw("JSON_EXTRACT(payload, '$.data.user_activity.events') as user_activity_events_json")
            ->cursor();

        $wantedTypes = ['boot', 'shutdown', 'unexpected_shutdown', 'sleep', 'resume', 'bsod_crash'];
        $eventsByKey = [];
        foreach ($reports as $report) {
            $events = json_decode((string) $report->user_activity_events_json, true) ?? [];
            if (! is_array($events)) {
                continue;
            }
            foreach ($events as $event) {
                if (! is_array($event) || ! in_array($event['Type'] ?? null, $wantedTypes, true)) {
                    continue;
                }
                $key = ($event['Computer'] ?? '').'|'.$event['Type'].'|'.($event['Time'] ?? '');
                $eventsByKey[$key] = $event;
            }
        }

        $customer = Customer::query()
            ->with(['sites' => fn ($query) => $query->whereNotNull('zabbix_url')->whereNotNull('zabbix_host_group')])
            ->find($customerId);

        foreach ($customer?->sites ?? [] as $site) {
            foreach ($this->zabbix->findWindowsSystemEventsForGroup($site, $periodStart, $periodEnd) as $event) {
                $key = ($event['Computer'] ?? '').'|'.$event['Type'].'|'.($event['Time'] ?? '');
                $eventsByKey[$key] = $event;
            }
        }

        return array_values($eventsByKey);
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
            ->whereIn('id', $this->latestMachineReportIdsForPeriod($customerId, $periodStart, $periodEnd))
            ->orderBy('generated_at')
            ->selectRaw("JSON_EXTRACT(payload, '$.data.user_activity.sessions') as user_activity_sessions_json")
            ->cursor();

        $sessionsByKey = [];
        foreach ($reports as $report) {
            $sessions = json_decode((string) $report->user_activity_sessions_json, true) ?? [];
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
