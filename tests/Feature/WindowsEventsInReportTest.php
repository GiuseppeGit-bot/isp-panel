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
 * Fase 3 "Nuovi controlli PC" (15/09/2026, aggiunta): "Eventi Windows da
 * verificare" deve comparire dentro "Dettagli tecnici" (PC-oriented, MAI
 * nella sezione attività utenti), con terminologia prudente.
 */
class WindowsEventsInReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_windows_events_table_appears_in_the_print_view_when_anomalies_are_present(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-crash', 'hostname' => 'WIN-CRASH', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-CRASH',
                'data' => [
                    'zabbix_hosts' => [], 'zabbix_problems' => [],
                    'user_activity' => ['status' => 'available', 'sessions' => [], 'events' => [
                        ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                        ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
                    ]],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $this->assertStringContainsString('Eventi Windows da verificare', $html);
        $this->assertStringContainsString('WIN-CRASH', $html);
        $this->assertStringContainsString('Spegnimento anomalo', $html);
        // Terminologia prudente: mai un giudizio assoluto.
        $this->assertStringNotContainsString('PC guasto', $html);
        $this->assertStringNotContainsString('errore certo', $html);
    }

    public function test_windows_events_table_is_absent_when_there_are_no_boot_shutdown_events(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-plain', 'hostname' => 'WIN-PLAIN', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-PLAIN', 'data' => ['zabbix_hosts' => [], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        // Non il testo "Eventi Windows da verificare" in generale (compare
        // comunque come etichetta nella regola JS del Tutorial, sempre
        // presente nel markup) - la TABELLA vera e propria non deve
        // esistere quando non c'è nulla da mostrare.
        $this->assertStringNotContainsString('id="windows-events-table"', $html);
    }

    /**
     * Il dato è di DISPOSITIVO: deve comparire dentro "Dettagli tecnici",
     * non dentro la tabella/modal "Attività PC" (attività utenti).
     */
    public function test_windows_events_appear_in_technical_details_not_in_the_user_activity_section(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-crash', 'hostname' => 'WIN-CRASH', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-CRASH',
                'data' => [
                    'zabbix_hosts' => [], 'zabbix_problems' => [],
                    'user_activity' => ['status' => 'available', 'sessions' => [], 'events' => [
                        ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                        ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
                    ]],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $detailsPos = strpos($html, 'id="modal-details"');
        $activityPos = strpos($html, 'id="modal-activity"');
        $windowsEventsPos = strpos($html, 'id="windows-events-table"');

        $this->assertNotFalse($detailsPos);
        $this->assertNotFalse($windowsEventsPos);
        $this->assertGreaterThan($detailsPos, $windowsEventsPos);
        // Se la modal Attività PC esiste, la tabella eventi Windows non
        // deve trovarsi al suo interno (deve stare prima, dentro Dettagli
        // tecnici, che nel markup precede la modal Attività PC).
        if ($activityPos !== false) {
            $this->assertLessThan($activityPos, $windowsEventsPos);
        }
    }

    public function test_the_local_preview_shows_windows_events_for_the_critical_scenario(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=critical')
            ->assertOk()
            ->assertSee('Eventi Windows da verificare', false)
            ->assertSee('SERVER-FILE', false);
    }

    /**
     * Lo scenario "regular" ha comunque un avvio/spegnimento pulito per
     * RECEPTION-PC (nessuna modifica al bot: anche "zero anomalie" è un
     * dato interessante da confermare) - la tabella compare, ma con stato
     * "Regolare", MAI un'assenza silenziosa di dati.
     */
    public function test_the_local_preview_regular_scenario_shows_a_regular_status_with_no_anomalies(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=regular')
            ->assertOk()
            ->assertSee('id="windows-events-table"', false)
            ->assertSee('Regolare', false);
    }
}
