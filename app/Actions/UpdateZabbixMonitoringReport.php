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
                $user = filled($pc['habitual_user'] ?? null) ? (string) $pc['habitual_user'] : (string) $pc['technical_hostname'];
                $hostname = filled($pc['habitual_user'] ?? null) ? '<br><small>'.e($pc['technical_hostname']).'</small>' : '';
                $updates = ($pc['updates']['status'] ?? 'unknown') === 'unknown' ? 'Dato non configurato' : (string) $pc['updates']['status'];
                $hours = $pc['active_unlocked_hours'] !== null ? ((string) $pc['active_unlocked_hours']).' h stimate' : 'Dato non disponibile';
                $networkStatus = (string) ($pc['network']['status'] ?? 'unknown');
                $networkClass = match ($networkStatus) {
                    'green' => 'status-ok',
                    'yellow' => 'status-warning',
                    'red' => 'status-critical',
                    default => 'status-muted',
                };
                $forced = (int) ($pc['logouts']['forced_count'] ?? 0);
                $voluntary = (int) ($pc['logouts']['voluntary_count'] ?? 0);

                return '<tr>'
                    .'<td><strong>'.e($user).'</strong>'.$hostname.'</td>'
                    .'<td><span class="score">'.e((string) $pc['score']).'</span></td>'
                    .'<td>'.e($updates).'</td>'
                    .'<td><span class="'.$networkClass.'">'.e($pc['network']['negotiated_speed'] ?? 'Dato non disponibile').'</span></td>'
                    .'<td>'.e($hours).'</td>'
                    .'<td><span class="'.($forced > 0 ? 'status-critical' : 'status-ok').'">'.e("{$forced} forzati").'</span> <small>'.e("{$voluntary} volontari").'</small></td>'
                    .'</tr>';
            })
            ->implode('');

        return new HtmlString(
            '<style>'
            .'table{width:100%;border-collapse:collapse;font-family:Arial,sans-serif;font-size:13px;color:#07122f}th{background:#1746a2;color:#fff;text-transform:uppercase;font-size:11px;letter-spacing:.02em}th,td{border:1px solid #b8c4dc;padding:10px;vertical-align:top}tbody tr:nth-child(even){background:#f4f6fb}small{color:#4f5f7a}.score{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:999px;background:#e8f1ff;color:#1746a2;font-weight:700}.status-ok,.status-warning,.status-critical,.status-muted{display:inline-block;border-radius:999px;padding:3px 8px;font-weight:700}.status-ok{background:#e7f7ec;color:#176b32}.status-warning{background:#fff5d9;color:#8a5a00}.status-critical{background:#fde8e8;color:#a32020}.status-muted{background:#eef1f6;color:#536178}'
            .'</style>'
            .'<h1>Report PC Zabbix</h1>'
            .'<p>Periodo: '.e($snapshot['period']['from']).' - '.e($snapshot['period']['to']).'</p>'
            .'<table><thead><tr><th>Utente / PC</th><th>Punteggio</th><th>Aggiornamenti</th><th>Rete</th><th>Ore attive</th><th>Logout</th></tr></thead><tbody>'
            .$rows
            .'</tbody></table>',
        );
    }
}
