<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\MonitoringReport;
use App\Support\BusinessInsightDocumentRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 3, aggiunta "Tabelle filtrabili, ordinabili e leggibili per
 * priorità" (15/09/2026, richiesto esplicitamente): toolbar, attributi
 * data-* e ordinamento predefinito della tabella Salute PC nel report
 * reale.
 */
class PcHealthTableFilteringTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_toolbar_filters_search_and_sortable_headers_are_present(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-a', 'hostname' => 'WIN-A', 'platform' => 'windows',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-A', 'data' => ['zabbix_hosts' => [
                ['hostid' => '1', 'host' => 'WIN-A', 'interfaces' => [['ip' => '10.0.0.5', 'type' => '1']], 'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
            ], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $this->assertStringContainsString('v2-pc-table-toolbar', $html);
        $this->assertStringContainsString('data-pc-search', $html);
        $this->assertStringContainsString('data-pc-filter="critical"', $html);
        $this->assertStringContainsString('data-pc-filter="notes"', $html);
        $this->assertStringContainsString('data-pc-filter="network"', $html);
        $this->assertStringContainsString('data-pc-sort="score"', $html);
        $this->assertStringContainsString('data-pc-sort="disk"', $html);
        $this->assertStringContainsString('data-pc-status=', $html);
        $this->assertStringContainsString('data-search-text=', $html);
    }

    /**
     * Un PC critico deve comparire PRIMA di uno regolare nell'HTML
     * generato (ordinamento predefinito per priorità, non alfabetico).
     */
    public function test_a_critical_pc_is_ordered_before_a_regular_one_by_default(): void
    {
        $customer = Customer::factory()->create();
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'win-z', 'hostname' => 'WIN-Z', 'platform' => 'windows'])->id,
            'payload' => ['hostname' => 'WIN-Z', 'data' => ['zabbix_hosts' => [
                ['hostid' => '1', 'host' => 'ZZZ-REGOLARE', 'interfaces' => [['ip' => '10.0.0.1', 'type' => '1']], 'metrics' => ['disk_free_percent' => 80.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
                ['hostid' => '2', 'host' => 'AAA-CRITICO', 'interfaces' => [['ip' => '10.0.0.2', 'type' => '1']], 'metrics' => ['disk_free_percent' => 3.0, 'ram_used_percent' => 95.0, 'cpu_used_percent' => 95.0]],
            ], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        // "AAA-CRITICO" viene alfabeticamente prima di "ZZZ-REGOLARE" - se
        // l'ordine fosse alfabetico il test passerebbe comunque, quindi
        // verifichiamo la priorità con il caso opposto qui sotto.
        $this->assertLessThan(strpos($html, 'ZZZ-REGOLARE'), strpos($html, 'AAA-CRITICO'));
    }

    public function test_a_regular_pc_named_alphabetically_first_still_comes_after_a_critical_one(): void
    {
        $customer = Customer::factory()->create();
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'win-z', 'hostname' => 'WIN-Z', 'platform' => 'windows'])->id,
            'payload' => ['hostname' => 'WIN-Z', 'data' => ['zabbix_hosts' => [
                ['hostid' => '1', 'host' => 'AAA-REGOLARE', 'interfaces' => [['ip' => '10.0.0.1', 'type' => '1']], 'metrics' => ['disk_free_percent' => 80.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
                ['hostid' => '2', 'host' => 'ZZZ-CRITICO', 'interfaces' => [['ip' => '10.0.0.2', 'type' => '1']], 'metrics' => ['disk_free_percent' => 3.0, 'ram_used_percent' => 95.0, 'cpu_used_percent' => 95.0]],
            ], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        // Alfabeticamente AAA-REGOLARE verrebbe prima - la priorità
        // tecnica deve comunque mettere ZZZ-CRITICO davanti.
        $this->assertLessThan(strpos($html, 'AAA-REGOLARE'), strpos($html, 'ZZZ-CRITICO'));
    }

    public function test_the_local_preview_shows_the_filter_toolbar(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=mixed')
            ->assertOk()
            ->assertSee('v2-pc-table-toolbar', false)
            ->assertSee('data-pc-filter="shutdowns"', false);
    }
}
