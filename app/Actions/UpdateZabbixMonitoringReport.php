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
        $pcs = collect($snapshot['pcs']);
        $total = $pcs->count();
        $normal = $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) >= 5)->count();
        $good = $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) >= 3 && (int) ($pc['score'] ?? 0) < 5)->count();
        $critical = $pcs->filter(fn (array $pc): bool => (int) ($pc['score'] ?? 0) > 0 && (int) ($pc['score'] ?? 0) < 3)->count();
        $unknown = $pcs->filter(fn (array $pc): bool => ! isset($pc['score']))->count();
        $regular = $normal;
        $toMonitor = $good;
        $toVerify = $critical;
        $normalSlice = $this->slicePercent($normal, $total);
        $goodSlice = $this->slicePercent($normal + $good, $total);
        $criticalSlice = $this->slicePercent($normal + $good + $critical, $total);

        $rows = collect($snapshot['pcs'])
            ->map(function (array $pc): string {
                $hostname = (string) ($pc['technical_hostname'] ?? 'PC sconosciuto');
                $habitualUser = filled($pc['habitual_user'] ?? null) ? '<br><small>'.e((string) $pc['habitual_user']).'</small>' : '';
                $score = isset($pc['score']) ? (int) $pc['score'] : null;
                $scoreClass = match (true) {
                    $score === null => 'cell-muted',
                    $score >= 5 => 'cell-ok',
                    $score >= 3 => 'cell-warning',
                    default => 'cell-critical',
                };
                $description = match (true) {
                    $score === null => 'Dato non disponibile',
                    $score >= 5 => 'Stato regolare',
                    $score >= 3 => 'Da monitorare',
                    default => 'Da verificare',
                };
                $diskFree = $this->percent($pc, 'disk_free_percent');
                $ramUsed = $this->percent($pc, 'ram_used_percent');
                $cpuUsed = $this->percent($pc, 'cpu_used_percent');
                $hours = $this->hoursLabel($pc);
                $anomalousShutdowns = $this->anomalousShutdownsLabel($pc);
                $windowsEvents = $this->windowsEventsLabel($pc);
                $networkStatus = (string) ($pc['network']['status'] ?? 'unknown');
                $networkClass = match ($networkStatus) {
                    'green' => 'cell-ok',
                    'yellow' => 'cell-warning',
                    'red' => 'cell-critical',
                    default => 'cell-muted',
                };
                $networkDetail = filled($pc['network']['detail'] ?? null) ? '<br><small>'.e((string) $pc['network']['detail']).'</small>' : '';

                return '<tr>'
                    .'<td><strong>'.e($hostname).'</strong>'.$habitualUser.'</td>'
                    .'<td>'.e((string) ($pc['ip_dns'] ?? 'Dato non disponibile')).'</td>'
                    .'<td class="'.$scoreClass.'"><strong>'.e((string) ($score ?? '-')).'</strong></td>'
                    .'<td class="'.$this->metricClass($diskFree, false).'">'.e($diskFree).'</td>'
                    .'<td class="'.$this->metricClass($ramUsed, true).'">'.e($ramUsed).'</td>'
                    .'<td class="'.$this->metricClass($cpuUsed, true).'">'.e($cpuUsed).'</td>'
                    .'<td class="cell-ok">'.e($hours).'</td>'
                    .'<td class="'.$this->eventClass($anomalousShutdowns).'">'.e($anomalousShutdowns).'</td>'
                    .'<td class="'.$this->eventClass($windowsEvents).'">'.e($windowsEvents).'</td>'
                    .'<td class="'.$networkClass.'"><strong>'.e($pc['network']['negotiated_speed'] ?? 'Dato non disponibile').'</strong>'.$networkDetail.'</td>'
                    .'<td><a href="#">'.e($description).' · Dettaglio</a></td>'
                    .'</tr>';
            })
            ->implode('');

        return new HtmlString(
            '<style>'
            .'.wf-report{font-family:Arial,sans-serif;color:#06163a;background:#fff;padding:24px 30px}.wf-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px}.wf-eyebrow{font-size:11px;color:#25446d}.wf-title{margin:0 0 12px;color:#00509d;font-size:20px}.wf-rule{border:0;border-top:1px solid #dce5f2;margin:8px 0 18px}.summary-grid{display:grid;grid-template-columns:repeat(5,1fr);gap:6px;margin:14px 0 28px}.summary-card{border-radius:6px;padding:12px 10px;text-align:center;font-weight:700}.summary-card strong{display:block;font-size:26px;line-height:1;color:#00509d}.summary-card span{display:block;margin-top:6px;font-size:10px;text-transform:uppercase;letter-spacing:.04em}.summary-blue{background:#eaf1fb}.summary-green{background:#e7f6ed}.summary-yellow{background:#fff3d6}.summary-red{background:#fde3e0}.summary-gray{background:#ecf0f6}.status-panel{border:1px solid #d6e2f2;border-radius:8px;padding:14px 16px;margin-bottom:38px}.legend{display:flex;gap:10px;align-items:center;font-size:11px;color:#173b67}.legend i{display:inline-block;width:7px;height:7px;margin-right:3px}.pie-wrap{display:flex;justify-content:center;padding:20px 0 6px}.pie{width:170px;height:170px;border-radius:50%;background:conic-gradient(#1aa34a 0 '.$normalSlice.'%,#f2ad00 '.$normalSlice.'% '.$goodSlice.'%,#b91c1c '.$goodSlice.'% '.$criticalSlice.'%,#d8dde8 '.$criticalSlice.'% 100%);box-shadow:inset 0 0 0 2px rgba(255,255,255,.75)}.detail-head{display:flex;justify-content:space-between;align-items:center}.health-title{font-weight:700;margin:24px 0 10px}.health-summary{font-size:12px;font-weight:700;color:#4a6082}.filters{display:flex;flex-wrap:wrap;gap:7px;margin:12px 0}.filters input{border:1px solid #d6e2f2;border-radius:7px;padding:7px 10px;font-size:11px;min-width:220px}.pill{border:1px solid #d6e2f2;border-radius:999px;padding:7px 12px;font-size:11px;font-weight:700;background:#fff}.pill.active{background:#0f6fa7;color:#fff;border-color:#0f6fa7}.health-table{width:100%;border-collapse:collapse;font-size:11px}.health-table th{background:#0f6fa7;color:#fff;text-align:left;padding:8px;border:1px solid #d1dceb}.health-table td{border:1px solid #d1dceb;padding:8px;vertical-align:top;font-weight:700}.health-table tr:nth-child(even) td{background:#f4f7fb}.health-table small{font-weight:400;color:#264365}.health-table a{color:#00509d;font-weight:700;text-decoration:underline}.cell-ok{background:#e6f6ed!important;color:#006b35}.cell-warning{background:#fff2cc!important;color:#946000}.cell-critical{background:#fde2e2!important;color:#a01818}.cell-muted{background:#eceff5!important;color:#33466b}@media(max-width:900px){.summary-grid{grid-template-columns:1fr 1fr}.wf-report{padding:18px}.health-table{min-width:1200px}.table-scroll{overflow-x:auto}}'
            .'</style>'
            .'<div class="wf-report">'
            .'<div class="wf-head"><div><h2 class="wf-title">Riepilogo PC</h2><hr class="wf-rule"></div><span class="wf-eyebrow">Composizione tecnica del parco monitorato</span></div>'
            .'<div class="summary-grid">'
            .'<div class="summary-card summary-blue"><strong>'.e((string) $total).'</strong><span>PC monitorati</span></div>'
            .'<div class="summary-card summary-green"><strong>'.e((string) $normal).'</strong><span>Normale</span></div>'
            .'<div class="summary-card summary-yellow"><strong>'.e((string) $good).'</strong><span>Buono</span></div>'
            .'<div class="summary-card summary-red"><strong>'.e((string) $critical).'</strong><span>Critico</span></div>'
            .'<div class="summary-card summary-gray"><strong>'.e((string) $unknown).'</strong><span>N/D</span></div>'
            .'</div>'
            .'<section class="status-panel"><h2 class="wf-title">Stato dei PC</h2><hr class="wf-rule"><div class="legend"><span><i style="background:#1aa34a"></i>Normale ('.e((string) $normal).')</span><span><i style="background:#f2ad00"></i>Buono ('.e((string) $good).')</span><span><i style="background:#b91c1c"></i>Critico ('.e((string) $critical).')</span><span><i style="background:#d8dde8"></i>N/D ('.e((string) $unknown).')</span><span>Totale: '.e((string) $total).' PC</span></div><div class="pie-wrap"><div class="pie"></div></div></section>'
            .'<div class="detail-head"><h2 class="wf-title">Dettagli tecnici</h2><span class="wf-eyebrow">Approfondimento operativo</span></div><hr class="wf-rule">'
            .'<p class="health-title">• Salute PC ('.e((string) $total).')</p>'
            .'<p class="health-summary">'.e((string) $total).' PC totali · '.e((string) $toVerify).' da verificare · '.e((string) $toMonitor).' da monitorare · '.e((string) $regular).' regolari</p>'
            .'<div class="filters"><input type="text" placeholder="Cerca per nome, IP, stato, note..."><span class="pill active">Tutti</span><span class="pill">Da verificare</span><span class="pill">Da monitorare</span><span class="pill">Regolari</span><span class="pill">Dati non disponibili</span><span class="pill">Con note attive</span><span class="pill">Spegnimenti anomali</span><span class="pill">Eventi Windows</span><span class="pill">Rete sotto 1 Gbps</span><span class="pill">Disco basso</span><span class="pill">RAM alta</span><span class="pill">CPU alta</span></div>'
            .'<div class="table-scroll"><table class="health-table"><thead><tr><th>Nome</th><th>IP/DNS</th><th>Stato</th><th>Disco libero</th><th>RAM media</th><th>CPU media</th><th>Ore accensione</th><th>Spegnimenti anomali</th><th>Eventi Windows</th><th>Velocita rete</th><th>DESCRIZIONE STATO</th></tr></thead><tbody>'
            .$rows
            .'</tbody></table></div></div>',
        );
    }

    private function slicePercent(int $value, int $total): string
    {
        if ($total === 0) {
            return '0';
        }

        return number_format(($value / $total) * 100, 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function percent(array $pc, string $metric): string
    {
        $value = data_get($pc, 'raw.metrics.'.$metric);

        if (! is_numeric($value)) {
            return 'Dato non disponibile';
        }

        return number_format((float) $value, 1, ',', '').'%';
    }

    private function metricClass(string $value, bool $higherIsWorse): string
    {
        if (! preg_match('/([0-9]+(?:[,.][0-9]+)?)/', $value, $matches)) {
            return 'cell-muted';
        }

        $number = (float) str_replace(',', '.', $matches[1]);

        if ($higherIsWorse) {
            return $number >= 80 ? 'cell-critical' : 'cell-ok';
        }

        return $number < 20 ? 'cell-warning' : 'cell-ok';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function hoursLabel(array $pc): string
    {
        $hours = $pc['active_unlocked_hours'] ?? null;

        if (! is_numeric($hours)) {
            return 'Dato non disponibile';
        }

        $dailyAverage = data_get($pc, 'raw.activity.daily_average');

        if (is_numeric($dailyAverage)) {
            return number_format((float) $hours, 1, ',', '').' h (media '.number_format((float) $dailyAverage, 1, ',', '').' h/g)';
        }

        return number_format((float) $hours, 1, ',', '').' h';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function anomalousShutdownsLabel(array $pc): string
    {
        $cycles = data_get($pc, 'raw.activity.cycles');

        if (is_numeric($cycles) && (int) $cycles > 0) {
            return (string) (int) $cycles;
        }

        return 'Non rilevato al momento della scansione';
    }

    /**
     * @param  array<string, mixed>  $pc
     */
    private function windowsEventsLabel(array $pc): string
    {
        $forced = (int) data_get($pc, 'logouts.forced_count', 0);
        $voluntary = (int) data_get($pc, 'logouts.voluntary_count', 0);

        if ($forced === 0 && $voluntary === 0) {
            return 'Non rilevato al momento della scansione';
        }

        return "{$forced} logout forzati / {$voluntary} volontari";
    }

    private function eventClass(string $value): string
    {
        return $value === 'Non rilevato al momento della scansione' ? 'cell-ok' : 'cell-warning';
    }
}
