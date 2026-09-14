<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\ReportMessageTemplate;
use App\Support\ExecutiveDashboardBuilder;
use App\Support\ExecutiveSummaryBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExecutiveDashboardBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function builder(): ExecutiveDashboardBuilder
    {
        return app(ExecutiveDashboardBuilder::class);
    }

    public function test_computes_coverage_and_classification_from_pc_status_summary(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 28, 'ok' => 21, 'medium' => 1, 'critical' => 0, 'nd' => 6],
        ]);

        $result = $this->builder()->build($report);

        $this->assertSame('28', $result['kpis']['total_pcs']['value']);
        // 22 comunicanti (28 - 6 senza dati) su 28 = 78,6%.
        $this->assertSame('22', $result['kpis']['communicating_pcs']['value']);
        $this->assertSame('78,6%', $result['kpis']['coverage']['value']);
        $coverage = collect($result['classifications'])->firstWhere('label', 'Copertura monitoraggio');
        $this->assertSame('DA MIGLIORARE', $coverage['value']);
    }

    public function test_trend_compares_with_the_previous_period_report(): void
    {
        $customer = Customer::factory()->create();
        MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-08-01',
            'pc_status_summary' => ['total' => 20, 'ok' => 11, 'medium' => 0, 'critical' => 0, 'nd' => 9],
        ]);
        $current = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
            'pc_status_summary' => ['total' => 20, 'ok' => 17, 'medium' => 0, 'critical' => 0, 'nd' => 3],
        ]);

        $result = $this->builder()->build($current);

        // PC senza dati: 9 -> 3, un calo reale, non "invariato".
        $trend = $result['kpis']['no_data_pcs']['trend'];
        $this->assertSame('↓', $trend['arrow']);
        $this->assertStringContainsString('-6', $trend['label']);

        $changed = collect($result['whats_changed'])->pluck('label');
        $this->assertContains('PC senza dati', $changed);
    }

    public function test_needs_attention_lists_only_structured_counts_that_are_not_zero(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 10, 'ok' => 8, 'medium' => 0, 'critical' => 1, 'nd' => 1],
        ]);

        $result = $this->builder()->build($report);

        $this->assertContains('1 postazione non sta inviando dati', $result['needs_attention']);
        $this->assertContains('1 PC presenta una criticità tecnica', $result['needs_attention']);
    }

    public function test_health_score_is_a_transparent_weighted_average(): void
    {
        $customer = Customer::factory()->create();
        // Copertura piena, nessun critico, Safety Scanner pulito, nessuna
        // anomalia -> tutti i componenti a 100 -> punteggio 100.
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 10, 'ok' => 10, 'medium' => 0, 'critical' => 0, 'nd' => 0],
            'security_scan_summary' => [['date' => '2026-09-01', 'scanned_at' => '2026-09-01 08:00:00', 'all_clean' => true, 'findings' => []]],
        ]);

        $result = $this->builder()->build($report);

        $this->assertSame(100, $result['health_score']['score']);
        $this->assertSame('ok', $result['health_score']['tier']);
    }

    public function test_health_score_trend_compares_with_the_previous_period(): void
    {
        $customer = Customer::factory()->create();
        MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-08-01',
            'pc_status_summary' => ['total' => 10, 'ok' => 4, 'medium' => 0, 'critical' => 6, 'nd' => 0],
        ]);
        $current = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
            'pc_status_summary' => ['total' => 10, 'ok' => 10, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);

        $result = $this->builder()->build($current);

        $this->assertSame('↑', $result['health_score']['trend']['arrow']);
        $this->assertStringContainsString('migliorata', $result['health_score']['trend']['sentence']);
    }

    public function test_scorecard_cards_carry_an_icon_and_a_description(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 5, 'ok' => 5, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);

        $health = collect($this->builder()->build($report)['classifications'])->firstWhere('label', 'Salute infrastruttura PC');

        $this->assertSame('✓', $health['icon']);
        $this->assertNotEmpty($health['description']);
    }

    public function test_recommended_actions_suggest_what_to_do_not_just_the_problem(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 10, 'ok' => 8, 'medium' => 0, 'critical' => 1, 'nd' => 1],
        ]);

        $actions = $this->builder()->build($report)['recommended_actions'];

        // Testo allineato al commit b78ef38 ("Use cautious wording in
        // business insight reports", 14/09/2026) - ReportMessageDefaults
        // è stato aggiornato, questo test era rimasto con la frase vecchia.
        $this->assertContains('Verificare le postazioni che non stanno inviando dati (alimentazione e connettività).', $actions);
        $this->assertContains('Controllare la postazione segnalata come critica.', $actions);
    }

    /**
     * Sezione 8 della revisione (10/09/2026): un root personalizza un
     * testo dal gestionale senza toccare il codice - qui verifichiamo che
     * la Dashboard lo usi davvero, non solo il resolver isolatamente (già
     * coperto da ReportTextResolverTest).
     */
    public function test_a_customized_scorecard_text_from_the_gestionale_is_used_in_the_dashboard(): void
    {
        ReportMessageTemplate::query()->create([
            'key' => 'scorecard.health.ok.value',
            'locale' => 'it',
            'content' => 'TUTTO A POSTO',
        ]);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 5, 'ok' => 5, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);

        $health = collect($this->builder()->build($report)['classifications'])->firstWhere('label', 'Salute infrastruttura PC');

        $this->assertSame('TUTTO A POSTO', $health['value']);
    }

    public function test_executive_summary_only_writes_sentences_backed_by_real_data(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'pc_status_summary' => ['total' => 5, 'ok' => 5, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);

        $kpis = $this->builder()->build($report)['kpis'];
        $paragraphs = app(ExecutiveSummaryBuilder::class)->build($report, $kpis);

        $this->assertNotEmpty($paragraphs);
        $this->assertStringContainsString('5 postazioni', $paragraphs[0]);
        // Nessuna criticità -> deve dirlo esplicitamente, non inventare
        // altro. Testo allineato al commit b78ef38 ("Use cautious wording
        // in business insight reports", 14/09/2026).
        $this->assertStringContainsString('Dai dati disponibili non emergono criticità', implode(' ', $paragraphs));
    }
}
