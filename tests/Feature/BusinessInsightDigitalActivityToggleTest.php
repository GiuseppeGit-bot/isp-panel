<?php

namespace Tests\Feature;

use App\Models\AnalyticsSectionConfiguration;
use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Support\BusinessInsightDocumentRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 2 "Attività utenti disattivabile" (14/09/2026, richiesto
 * esplicitamente): la sezione (riquadro dashboard, modal, tabella,
 * indicatori collegati nella sintesi) deve poter sparire dal report
 * cliente - video e stampa - senza cancellare né codice né dati, e
 * tornare visibile riattivando semplicemente la configurazione.
 */
class BusinessInsightDigitalActivityToggleTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function activityData(): array
    {
        return [
            'activity_summary' => ['buckets' => ['0-2h' => 0, '2-4h' => 1, '4-6h' => 2], 'average' => 5.5],
            'presence_summary' => [[
                'user' => 'DEVIVO\\mario',
                'first' => '01/09/2026',
                'last' => '01/09/2026',
                'total_hours' => '8h 0m',
                'daily_average' => '8h 0m',
                'quality_label' => 'Regolare (1/1)',
                'quality_tier' => 'critical',
                'days' => [],
                'entries' => [],
            ]],
        ];
    }

    public function test_the_section_is_enabled_by_default_when_not_configured(): void
    {
        $report = MonitoringReport::factory()->create($this->activityData());

        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);

        $this->assertTrue($data['sectionsConfig']['digital_activity']);
        $this->assertArrayHasKey('daily_activity', $data['dashboard']['kpis']);
    }

    public function test_disabling_the_section_for_a_customer_removes_it_from_the_dashboard_kpis_and_classifications(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create($this->activityData());
        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => false,
        ]);

        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);

        $this->assertFalse($data['sectionsConfig']['digital_activity']);
        $this->assertArrayNotHasKey('daily_activity', $data['dashboard']['kpis']);
        $this->assertArrayNotHasKey('inactivity_rate', $data['dashboard']['kpis']);
        $this->assertArrayNotHasKey('users_with_anomalies', $data['dashboard']['kpis']);
        $this->assertArrayNotHasKey('operating_window', $data['dashboard']['kpis']);
        $this->assertSame(
            [],
            array_intersect(
                array_column($data['dashboard']['classifications'], 'label'),
                ['Livello di Attività Digitale', 'Anomalie operative']
            )
        );
    }

    public function test_the_print_view_hides_the_activity_tile_and_modal_when_the_section_is_disabled(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create($this->activityData());
        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => false,
        ]);

        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $this->assertStringNotContainsString('data-v2-modal-open="modal-activity"', $html);
        $this->assertStringNotContainsString('id="modal-activity"', $html);
        $this->assertStringNotContainsString('DEVIVO\\mario', $html);
    }

    public function test_the_print_view_shows_the_activity_tile_and_modal_when_the_section_is_enabled(): void
    {
        $report = MonitoringReport::factory()->create($this->activityData());

        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $this->assertStringContainsString('data-v2-modal-open="modal-activity"', $html);
        $this->assertStringContainsString('id="modal-activity"', $html);
        $this->assertStringContainsString('DEVIVO\\mario', $html);
    }

    public function test_the_email_body_does_not_mention_digital_activity_when_the_section_is_disabled(): void
    {
        $customer = Customer::factory()->create(['email' => 'cliente@example.test']);
        $report = MonitoringReport::factory()->for($customer)->create(array_merge($this->activityData(), [
            'status' => 'approved',
        ]));
        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => false,
        ]);

        $document = app(BusinessInsightDocumentRenderer::class)->render($report);
        $emailBody = view('emails.monitoring-report-sent', [
            'report' => $report,
            'branding' => $document['branding'],
            'sectionsConfig' => $document['sectionsConfig'],
        ])->render();

        $this->assertStringNotContainsString('Attività digitale rilevata', $emailBody);
        $this->assertStringNotContainsString('Anomalie e indicazioni operative', $emailBody);
    }

    /**
     * Il controllo che spegne/riaccende la sezione deve restare
     * effettivamente riservato a chi può modificare il cliente
     * ("clients.edit") - stesso principio già applicato a branding e
     * destinatari in questo stesso form.
     */
    public function test_toggling_the_section_from_the_report_settings_form_persists_the_configuration(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo(['clients.edit', 'monitoring_reports.view']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create();

        $this->actingAs($user)
            ->patch(route('monitoring-reports.customer-settings', $report), ['section' => 'sections'])
            ->assertRedirect(route('monitoring-reports.show', $report));

        $this->assertDatabaseHas('analytics_section_configurations', [
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => false,
        ]);

        $this->actingAs($user)
            ->patch(route('monitoring-reports.customer-settings', $report), ['section' => 'sections', 'digital_activity_enabled' => '1'])
            ->assertRedirect(route('monitoring-reports.show', $report));

        $this->assertDatabaseHas('analytics_section_configurations', [
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => true,
        ]);
    }
}
