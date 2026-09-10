<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use App\Models\MonitoringReport;
use Carbon\Carbon;

/**
 * Dati strutturati condivisi dai Provider Analytics.
 *
 * Il contesto non contiene HTML, percorsi filesystem o documenti archiviati.
 */
final class AnalyticsContext
{
    /**
     * @param  array<string, mixed>  $currentKpis
     * @param  list<array{period_start?: string, metrics: array<string, mixed>}>  $historicalSnapshots
     * @param  array<string, bool>  $configuration
     * @param  array<string, mixed>  $providerData
     */
    public function __construct(
        public readonly Customer $customer,
        public readonly Carbon $periodStart,
        public readonly Carbon $periodEnd,
        public readonly array $currentKpis = [],
        public readonly array $historicalSnapshots = [],
        public readonly array $configuration = [],
        public readonly array $providerData = [],
    ) {}

    public static function fromReport(MonitoringReport $report): self
    {
        $configuration = app(AnalyticsConfigurationResolver::class)->resolve($report->customer);
        $snapshots = AnalyticsSnapshot::query()
            ->where('customer_id', $report->customer_id)
            ->whereDate('period_start', '<=', $report->period_start->toDateString())
            ->orderBy('period_start')
            ->get();

        return new self(
            customer: $report->customer,
            periodStart: $report->period_start->copy(),
            periodEnd: $report->period_end->copy(),
            currentKpis: [
                'pc_status' => $report->pc_status_summary,
                'security' => $report->security_summary,
                'activity' => $report->activity_summary,
                'presence' => $report->presence_summary,
                'network' => $report->network_devices_summary,
            ],
            historicalSnapshots: $snapshots->map(fn (AnalyticsSnapshot $snapshot): array => [
                'period_start' => $snapshot->period_start->toDateString(),
                'metrics' => $snapshot->metrics,
            ])->all(),
            configuration: $configuration,
        );
    }

    public function isEnabled(string $section): bool
    {
        return $this->configuration[$section] ?? true;
    }
}
