<?php

namespace Tests\Feature;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MonitoringReportsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_monitoring_reports_view_can_open_the_report_index(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create(['name' => 'Cliente Zabbix']);
        MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 2, 'forced_logouts' => 1]],
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.index', $customer))
            ->assertOk()
            ->assertSee('Report Zabbix')
            ->assertSee('09/2026')
            ->assertSee('Cliente Zabbix');
    }

    public function test_a_user_with_monitoring_reports_edit_can_generate_a_monthly_report(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['monitoring_reports.view', 'monitoring_reports.edit']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 1, 'forced_logouts' => 0, 'voluntary_logouts' => 0], 'pcs' => []],
            'html' => '<h1>Report PC Zabbix</h1>',
        ]);

        $action = Mockery::mock(UpdateZabbixMonitoringReport::class);
        $action->shouldReceive('execute')
            ->once()
            ->with(
                Mockery::on(fn (Customer $argument): bool => $argument->is($customer)),
                Mockery::on(fn ($date): bool => $date instanceof CarbonInterface && $date->isSameDay('2026-09-01')),
                Mockery::on(fn ($date): bool => $date instanceof CarbonInterface && $date->isSameDay('2026-09-30')),
                Mockery::on(fn (User $argument): bool => $argument->is($user)),
            )
            ->andReturn($report);
        $this->app->instance(UpdateZabbixMonitoringReport::class, $action);

        $this->actingAs($user)
            ->post(route('monitoring-reports.store', $customer), ['month' => '2026-09'])
            ->assertRedirect(route('monitoring-reports.show', [$customer, $report]))
            ->assertSessionHas('status', 'Report Zabbix rigenerato.');
    }

    public function test_report_detail_shows_the_polished_pc_table(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => [
                'totals' => ['pcs' => 1, 'forced_logouts' => 1, 'voluntary_logouts' => 0],
                'pcs' => [[
                    'technical_hostname' => 'PC-01',
                    'habitual_user' => null,
                    'score' => 4,
                    'data_quality' => ['status' => 'complete', 'label' => 'Dati completi', 'reasons' => []],
                    'updates' => ['status' => 'unknown'],
                    'network' => ['status' => 'yellow', 'negotiated_speed' => '100 Mbps', 'detail' => 'Verificare cavo.'],
                    'active_unlocked_hours' => 744,
                    'logouts' => ['forced_count' => 1, 'voluntary_count' => 0, 'items' => []],
                ], [
                    'technical_hostname' => 'PC-PARZIALE',
                    'habitual_user' => null,
                    'score' => null,
                    'data_quality' => ['status' => 'partial', 'label' => 'Dati parziali', 'reasons' => ['Ore attive non disponibili.']],
                    'updates' => ['status' => 'green'],
                    'network' => ['status' => 'unknown', 'negotiated_speed' => null, 'detail' => null],
                    'active_unlocked_hours' => null,
                    'logouts' => ['forced_count' => 0, 'voluntary_count' => 0, 'items' => []],
                ]],
            ],
            'html' => '<div class="wf-report"><h2>Riepilogo PC</h2><p>PC-01</p></div>',
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.show', [$customer, $report]))
            ->assertOk()
            ->assertSee('Anteprima report')
            ->assertSee('PC-01')
            ->assertSee('Dati non disponibili al momento della scansione')
            ->assertSee('Dato parziale')
            ->assertSee('PC con dati parziali o mancanti')
            ->assertSee('PC-PARZIALE')
            ->assertSee('Ore attive non disponibili.')
            ->assertSee('1 forzati')
            ->assertDontSee('Anteprima HTML');
    }

    public function test_report_preview_renders_the_sendable_html(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::create([
            'customer_id' => $customer->id,
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'status' => 'draft',
            'content' => ['totals' => ['pcs' => 1], 'pcs' => []],
            'html' => '<div class="wf-report"><h2>Riepilogo PC</h2><table><tr><td>PC-01</td></tr></table></div>',
        ]);

        $this->actingAs($user)
            ->get(route('monitoring-reports.preview', [$customer, $report]))
            ->assertOk()
            ->assertSee('Chiudi anteprima')
            ->assertSee('Riepilogo PC')
            ->assertSee('PC-01');
    }

    public function test_client_page_links_to_zabbix_reports_for_authorized_users(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['clients.view', 'monitoring_reports.view']);
        $customer = Customer::factory()->create();

        $this->actingAs($user)
            ->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Report Zabbix');
    }
}
