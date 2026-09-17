<?php

namespace Tests\Feature;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Services\ZabbixNativePcReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class UpdateZabbixMonitoringReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_the_existing_monthly_report_without_resetting_approval_fields(): void
    {
        $customer = Customer::factory()->create();
        $preparedBy = User::factory()->create();
        $approvedBy = User::factory()->create();

        $existing = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'approved',
            'approved_by' => $approvedBy->id,
            'approved_at' => Carbon::parse('2026-09-10 10:00:00'),
            'content' => ['old' => true],
        ]);

        $builder = Mockery::mock(ZabbixNativePcReportBuilder::class);
        $builder->shouldReceive('build')->once()->andReturn([
            'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
            'totals' => ['pcs' => 1, 'forced_logouts' => 1, 'voluntary_logouts' => 0],
            'pcs' => [[
                'technical_hostname' => 'PC-01',
                'ip_dns' => '192.168.1.10',
                'habitual_user' => 'mario',
                'score' => 4,
                'updates' => ['status' => 'unknown'],
                'network' => ['status' => 'yellow', 'negotiated_speed' => '100 Mbps', 'detail' => 'Il link e coerente con il limite della scheda di rete installata.'],
                'active_unlocked_hours' => 40.0,
                'logouts' => [
                    'forced_count' => 1,
                    'voluntary_count' => 0,
                    'items' => [['time' => '2026-09-17T17:00:00+00:00', 'type' => 'forced', 'event_id' => 4647]],
                ],
                'raw' => [
                    'metrics' => ['disk_free_percent' => 83.5, 'ram_used_percent' => 23.8, 'cpu_used_percent' => 19.0],
                    'activity' => ['daily_average' => 1.9, 'cycles' => 1],
                ],
            ]],
        ]);

        $report = (new UpdateZabbixMonitoringReport($builder))->execute(
            $customer,
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
            $preparedBy,
        )->fresh();

        $this->assertTrue($report->is($existing));
        $this->assertSame('approved', $report->status);
        $this->assertSame($approvedBy->id, $report->approved_by);
        $this->assertSame($preparedBy->id, $report->prepared_by);
        $this->assertSame('zabbix_native_pc_report', $report->content['type']);
        $this->assertStringContainsString('Riepilogo PC', $report->html);
        $this->assertStringContainsString('Salute PC', $report->html);
        $this->assertStringContainsString('Ore acceso e sbloccato', $report->html);
        $this->assertStringContainsString('Logout', $report->html);
        $this->assertStringContainsString('PC-01', $report->html);
        $this->assertStringContainsString('Dati non disponibili al momento della scansione', $report->html);
        $this->assertStringContainsString('1 forzati', $report->html);
        $this->assertStringContainsString('class="v2-insight-popover"', $report->html);
        $this->assertStringContainsString('data-wf-popup-id="wf-score-0"', $report->html);
        $this->assertStringContainsString('CPU media', $report->html);
        $this->assertStringContainsString('RAM media', $report->html);
        $this->assertStringContainsString('Disco libero', $report->html);
        $this->assertStringContainsString('Giorno', $report->html);
        $this->assertStringContainsString('17/09/2026', $report->html);
        $this->assertStringContainsString('17:00', $report->html);
        $this->assertStringContainsString('Forzato da WiFire', $report->html);
        $this->assertStringNotContainsString('Assistente Wi-Fire', $report->html);
        $this->assertStringNotContainsString('IP/DNS', $report->html);
        $this->assertStringNotContainsString('DESCRIZIONE STATO', $report->html);
        $this->assertSame('zabbix_native', $report->source_data['source']);
    }
}
