<?php

namespace App\Support\Demo;

use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Support\DeviceUptimeAnalyzer;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Preview locale del Business Insight V2 (richiesto esplicitamente,
 * 14/09/2026: "poter modificare e perfezionare il layout del report in
 * locale, con dati fittizi realistici, senza dover fare ogni volta deploy
 * sul server e senza dover usare dati veri del cliente").
 *
 * Riusa AL MASSIMO la pipeline reale: costruisce un Customer e una serie
 * di MonitoringReport/AnalyticsSnapshot demo con INSERT veri (non oggetti
 * Eloquent "finti" in memoria), così tutta la logica esistente che legge
 * dal database per suo conto - previousReportFor() in
 * ExecutiveDashboardBuilder, AnalyticsContext::fromReport() per confronto
 * mensile e trend storico - funziona esattamente come in produzione,
 * senza bisogno di duplicare quella logica qui dentro.
 *
 * Il costo di usare INSERT veri è annullato dal fatto che l'intera
 * operazione (creazione dati demo + rendering della vista, dentro
 * withDemoReport()) gira in UNA transazione che viene SEMPRE annullata
 * (DB::rollBack() in un blocco finally, mai un commit) - alla fine non
 * resta traccia nel database, in locale come altrove.
 */
class BusinessInsightDemoDataBuilder
{
    public const SCENARIOS = ['regular', 'warning', 'critical', 'mixed'];

    /**
     * Costruisce lo scenario demo richiesto ed esegue $callback con il
     * MonitoringReport demo pronto (relazione 'customer' già caricata) -
     * qualunque cosa $callback faccia con o legga dal database resta
     * dentro la stessa transazione, annullata subito dopo di corsa.
     *
     * @template TReturn
     *
     * @param  Closure(MonitoringReport): TReturn  $callback
     * @return TReturn
     */
    public function withDemoReport(string $scenario, Closure $callback): mixed
    {
        if (! in_array($scenario, self::SCENARIOS, true)) {
            $scenario = 'mixed';
        }

        DB::beginTransaction();
        try {
            $report = $this->build($scenario);

            return $callback($report);
        } finally {
            DB::rollBack();
        }
    }

    private function build(string $scenario): MonitoringReport
    {
        $customer = Customer::query()->create([
            'name' => 'Cliente Demo Srl (ANTEPRIMA)',
            'email' => 'anteprima@example.test',
            'status' => 'active',
            'agent_monitoring_enabled' => true,
            'presence_tracking_enabled' => true,
            'security_scan_enabled' => true,
            'brand_display_name' => 'Cliente Demo Srl (ANTEPRIMA)',
            'brand_primary_color' => '#113ea8',
            'brand_secondary_color' => '#eef5ff',
            'brand_footer_text' => 'Documento di ANTEPRIMA - dati interamente fittizi, generati per verificare il layout.',
        ]);

        $now = CarbonImmutable::now();
        $currentPeriodStart = $now->startOfMonth();

        // Storico (3 mesi) per rendere popolati sia "Confronto mensile"
        // sia "Trend storico" - stesso identico shape che
        // AnalyticsSnapshotRecorder::record() scrive in produzione
        // (currentKpis di AnalyticsContext::fromReport()).
        foreach (range(3, 1) as $monthsAgo) {
            $periodStart = $currentPeriodStart->subMonthsNoOverflow($monthsAgo);
            $progress = (3 - $monthsAgo) / 2; // 0 -> 0.5 -> 1, per un trend leggibile
            AnalyticsSnapshot::query()->create([
                'customer_id' => $customer->id,
                'period_start' => $periodStart->toDateString(),
                'metrics' => [
                    'pc_status' => [
                        'total' => 10,
                        'ok' => (int) round(6 + 2 * $progress),
                        'medium' => 2,
                        'critical' => (int) round(2 - 2 * $progress),
                        'nd' => 0,
                    ],
                    'security' => ['problems' => (int) round(3 - 3 * $progress), 'ssl_warnings' => 1, 'ssl_errors' => 0],
                    'activity' => ['average' => 4.2 + 1.3 * $progress],
                    'presence' => ['days' => []],
                ],
                'source' => 'demo-preview',
                'engine_version' => 'preview',
            ]);
        }

        // Report del mese precedente - serve alle frecce di trend
        // dell'Executive Dashboard (confronta sempre col mese prima).
        MonitoringReport::query()->create([
            'customer_id' => $customer->id,
            'period_start' => $currentPeriodStart->subMonthNoOverflow()->toDateString(),
            'period_end' => $currentPeriodStart->subMonthNoOverflow()->endOfMonth()->toDateString(),
            'status' => 'sent',
            'pc_status_summary' => ['total' => 10, 'ok' => 6, 'medium' => 3, 'critical' => 1, 'nd' => 0],
            'activity_summary' => ['buckets' => ['0-2h' => 1, '2-4h' => 2, '4-6h' => 4, '6-8h' => 2, '8h+' => 1, 'N/D' => 0], 'average' => 4.6],
            'security_scan_summary' => [],
        ]);

        $data = (new BusinessInsightDemoScenarios)->for($scenario);

        // "Eventi Windows da verificare"/ore di accensione (Fase 3, "Nuovi
        // controlli PC", 15/09/2026): la preview non costruisce a mano lo
        // shape già calcolato da DeviceUptimeAnalyzer (rischio di
        // disallineamento dal reale) - passa solo gli eventi grezzi
        // (device_events, stesso formato di data.user_activity.events) e
        // li fa elaborare dalla STESSA classe usata in produzione.
        // DeviceUptimeAnalyzer vuole Illuminate\Support\Carbon (mutabile),
        // non CarbonImmutable - stesso tipo che UpdateMonthlyMonitoringReport
        // gli passa davvero in produzione.
        $deviceUptimeDetails = app(DeviceUptimeAnalyzer::class)->summarize(
            $data['device_events'] ?? [],
            Carbon::parse($currentPeriodStart),
            Carbon::parse($currentPeriodStart->endOfMonth()),
        );

        // Correzione Fase 3 (15/09/2026, richiesto esplicitamente, "non
        // voglio mille sezioni nuove separate"): stesso merge di
        // UpdateMonthlyMonitoringReport - ore accensione/spegnimenti
        // anomali/eventi Windows finiscono DENTRO ogni riga di
        // pc_status_summary['details'], non in una sezione a sé, anche
        // nella preview.
        $pcStatusSummary = $data['pc_status_summary'];
        $pcStatusSummary['details'] = app(DeviceUptimeAnalyzer::class)->mergeIntoPcDetails(
            $pcStatusSummary['details'] ?? [],
            $deviceUptimeDetails,
        );

        $report = MonitoringReport::query()->create([
            'customer_id' => $customer->id,
            'period_start' => $currentPeriodStart->toDateString(),
            'period_end' => $currentPeriodStart->endOfMonth()->toDateString(),
            'status' => 'draft',
            'pc_status_summary' => $pcStatusSummary,
            'activity_summary' => $data['activity_summary'],
            'presence_summary' => $data['presence_summary'],
            'security_scan_summary' => $data['security_scan_summary'],
            'device_uptime_summary' => $deviceUptimeDetails === [] ? null : ['details' => $deviceUptimeDetails],
        ]);

        $report->setRelation('customer', $customer);

        return $report;
    }
}
