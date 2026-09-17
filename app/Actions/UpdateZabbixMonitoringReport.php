<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Services\ZabbixNativePcReportBuilder;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class UpdateZabbixMonitoringReport
{
    public function __construct(private readonly ZabbixNativePcReportBuilder $builder) {}

    public function execute(Customer $customer, CarbonInterface $from, CarbonInterface $to, ?User $preparedBy = null): MonitoringReport
    {
        return DB::transaction(function () use ($customer, $from, $to, $preparedBy): MonitoringReport {
            $report = MonitoringReport::query()
                ->where('customer_id', $customer->id)
                ->whereDate('period_start', $from->toDateString())
                ->first() ?? new MonitoringReport([
                    'customer_id' => $customer->id,
                    'period_start' => $from->toDateString(),
                ]);

            if ($report->exists && $report->sent_at !== null) {
                return $report;
            }

            $snapshot = $this->builder->build($customer->fresh('sites'), $from, $to);

            $report->fill([
                'period_end' => $to->toDateString(),
                'status' => $report->status ?: 'draft',
                'content' => [
                    'type' => 'zabbix_native_pc_report',
                    'title' => 'Report PC Zabbix',
                    'period' => $snapshot['period'],
                    'totals' => $snapshot['totals'],
                    'pcs' => $snapshot['pcs'],
                ],
                'source_data' => [
                    'source' => 'zabbix_native',
                    'generated_at' => now()->toIso8601String(),
                    'snapshot' => $snapshot,
                ],
                'html' => $this->html($snapshot)->toHtml(),
                'prepared_by' => $preparedBy?->id ?? $report->prepared_by,
                'prepared_at' => now(),
            ]);

            $report->save();

            return $report;
        });
    }

    /**
     * @param  array{period: array{from: string, to: string}, pcs: list<array<string, mixed>>, totals: array<string, int>}  $snapshot
     */
    private function html(array $snapshot): HtmlString
    {
        $rows = collect($snapshot['pcs'])
            ->map(function (array $pc): string {
                $logout = "{$pc['logouts']['forced_count']} forzati / {$pc['logouts']['voluntary_count']} volontari";

                return '<tr>'
                    .'<td>'.e($pc['habitual_user'] ?? 'N/D').'<br><small>'.e($pc['technical_hostname']).'</small></td>'
                    .'<td>'.e((string) $pc['score']).'</td>'
                    .'<td>'.e($pc['updates']['status']).'</td>'
                    .'<td>'.e($pc['network']['negotiated_speed'] ?? 'N/D').'</td>'
                    .'<td>'.e($pc['active_unlocked_hours'] !== null ? (string) $pc['active_unlocked_hours'] : 'N/D').'</td>'
                    .'<td>'.e($logout).'</td>'
                    .'</tr>';
            })
            ->implode('');

        return new HtmlString(
            '<h1>Report PC Zabbix</h1>'
            .'<p>Periodo: '.e($snapshot['period']['from']).' - '.e($snapshot['period']['to']).'</p>'
            .'<table><thead><tr><th>Nome PC</th><th>Punteggio</th><th>Aggiornamenti</th><th>Velocita rete</th><th>Ore acceso e sbloccato</th><th>Logout</th></tr></thead><tbody>'
            .$rows
            .'</tbody></table>',
        );
    }
}
