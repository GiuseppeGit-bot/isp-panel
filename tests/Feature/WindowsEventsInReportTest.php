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
 * Fase 3 "Nuovi controlli PC" (15/09/2026, correzione): "Eventi Windows da
 * verificare"/"Spegnimenti anomali"/"Ore accensione"/"Velocità rete" sono
 * ora colonne della tabella "Salute PC" dentro "Dettagli tecnici"
 * (PC-oriented, MAI nella sezione attività utenti) - non più una sezione
 * separata. Ogni cella importante è cliccabile (popup Assistente Wi-Fire).
 */
class WindowsEventsInReportTest extends TestCase
{
    use RefreshDatabase;

    private function reportHtmlFor(array $events): string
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
                    'user_activity' => ['status' => 'available', 'sessions' => [], 'events' => $events],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);

        return view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();
    }

    public function test_the_health_table_shows_the_new_columns_and_the_pc_name(): void
    {
        $html = $this->reportHtmlFor([
            ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
        ]);

        $this->assertStringContainsString('id="pc-health-table"', $html);
        $this->assertStringContainsString('>Ore accensione<', $html);
        $this->assertStringContainsString('>Spegnimenti anomali<', $html);
        $this->assertStringContainsString('>Eventi Windows<', $html);
        $this->assertStringContainsString('>Velocità rete<', $html);
        $this->assertStringContainsString('WIN-CRASH', $html);
    }

    public function test_a_pc_without_boot_shutdown_events_shows_data_not_available_on_the_new_columns(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-plain', 'hostname' => 'WIN-PLAIN', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-PLAIN', 'data' => ['zabbix_hosts' => [
                ['hostid' => '1', 'host' => 'WIN-PLAIN', 'interfaces' => [['ip' => '10.0.0.5', 'type' => '1']], 'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
            ], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $pc = collect($report->pc_status_summary['details'])->firstOrFail();
        $this->assertSame('nd', $pc['uptime_tier']);
        $this->assertNull($pc['abnormal_shutdowns']);
        $this->assertNull($pc['windows_events']);
        $this->assertStringContainsString('Dato non disponibile', $html);
    }

    /**
     * Terminologia prudente (richiesta esplicitamente): mai un giudizio
     * assoluto, anche con più spegnimenti anomali nel periodo.
     */
    public function test_wording_stays_prudent_even_with_repeated_anomalies(): void
    {
        $html = $this->reportHtmlFor([
            ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(1)->addHours(8)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(1)->addHours(9)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(2)->addHours(8)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(2)->addHours(9)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(3)->addHours(8)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(3)->addHours(9)->toIso8601String()],
        ]);

        $this->assertStringNotContainsString('PC guasto', $html);
        $this->assertStringNotContainsString('Windows rotto', $html);
        $this->assertStringNotContainsString('errore certo', $html);
    }

    /**
     * Caso reale (15/09/2026, DESKTOP-3CO4HG5): una GPO ibernava il PC ogni
     * 30 minuti - ogni ripresa veniva registrata da Windows come 6008
     * ("unexpected_shutdown"), gonfiando "Spegnimenti anomali" a decine nel
     * mese senza che il PC avesse alcun guasto. Un 6008 correlato a un vero
     * resume (Event ID 1) non deve comparire nel report come anomalia.
     */
    public function test_a_hibernation_cycle_does_not_inflate_abnormal_shutdowns_end_to_end(): void
    {
        $events = [];
        $start = now()->startOfMonth()->addHours(8);
        for ($cycle = 0; $cycle < 4; $cycle++) {
            $cycleStart = $start->copy()->addMinutes(30 * $cycle);
            $events[] = ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => $cycleStart->toIso8601String()];
            $events[] = ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => $cycleStart->copy()->addMinutes(30)->toIso8601String()];
            $events[] = ['Computer' => 'WIN-CRASH', 'Type' => 'resume', 'Time' => $cycleStart->copy()->addMinutes(30)->addSecond()->toIso8601String()];
        }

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
                    'zabbix_hosts' => [
                        ['hostid' => '1', 'host' => 'WIN-CRASH', 'interfaces' => [['ip' => '10.0.0.9', 'type' => '1']], 'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
                    ],
                    'zabbix_problems' => [],
                    'user_activity' => ['status' => 'available', 'sessions' => [], 'events' => $events],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $pc = collect($report->refresh()->pc_status_summary['details'])->firstOrFail();

        $this->assertSame(0, $pc['abnormal_shutdowns']);
        $this->assertStringContainsString('WIN-CRASH', $html);
    }

    /**
     * "Ore accensione" ridefinita (15/09/2026, richiesto esplicitamente):
     * il valore mostrato è il TOTALE di utilizzo nel periodo (sessione
     * sbloccata, non "PC fisicamente acceso"), con la media/giorno tra
     * parentesi - calcolata solo sui giorni con dati, non su tutto il range.
     */
    public function test_the_health_table_shows_total_usage_hours_with_daily_average_in_parentheses(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-usage', 'hostname' => 'WIN-USAGE', 'platform' => 'windows',
        ]);

        // 1 ora il giorno 1, 1 ora il giorno 3 del mese: 2 ore totali,
        // media 1,0 h/g (su 2 giorni CON dati, non sui 3 del range).
        $monthStart = now()->startOfMonth();
        $sessions = [
            ['Computer' => 'WIN-USAGE', 'User' => 'DEVIVO\\mario', 'Start' => $monthStart->copy()->addDays(0)->addHours(9)->toIso8601String(), 'End' => $monthStart->copy()->addDays(0)->addHours(10)->toIso8601String()],
            ['Computer' => 'WIN-USAGE', 'User' => 'DEVIVO\\mario', 'Start' => $monthStart->copy()->addDays(2)->addHours(9)->toIso8601String(), 'End' => $monthStart->copy()->addDays(2)->addHours(10)->toIso8601String()],
        ];

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-USAGE',
                'data' => [
                    'zabbix_hosts' => [
                        ['hostid' => '1', 'host' => 'WIN-USAGE', 'interfaces' => [['ip' => '10.0.0.8', 'type' => '1']], 'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => 30.0, 'cpu_used_percent' => 10.0]],
                    ],
                    'zabbix_problems' => [],
                    'user_activity' => ['status' => 'available', 'sessions' => $sessions, 'events' => []],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $pc = collect($report->refresh()->pc_status_summary['details'])->firstOrFail();

        // json_encode/decode del cast 'array' del modello non preserva la
        // ".0" di un float intero (PHP: json_encode(2.0) -> "2") - lo
        // stesso identico comportamento già accettato altrove nel progetto
        // per i valori numerici di pc_status_summary dopo il giro DB.
        $this->assertEquals(2.0, $pc['uptime_total_hours']);
        $this->assertEquals(1.0, $pc['uptime_daily_average_hours']);
        $this->assertSame(2, $pc['uptime_days_with_data']);

        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);
        $html = view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();

        $this->assertStringContainsString('2,0 h (media 1,0 h/g)', $html);
    }

    /**
     * Il dato è di DISPOSITIVO: le nuove colonne stanno dentro "Dettagli
     * tecnici", mai dentro la modal "Attività PC" (attività utenti).
     */
    public function test_the_health_table_is_inside_technical_details_not_in_the_user_activity_section(): void
    {
        $html = $this->reportHtmlFor([
            ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
            ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
        ]);

        $detailsPos = strpos($html, 'id="modal-details"');
        $activityPos = strpos($html, 'id="modal-activity"');
        $healthTablePos = strpos($html, 'id="pc-health-table"');

        $this->assertNotFalse($detailsPos);
        $this->assertNotFalse($healthTablePos);
        $this->assertGreaterThan($detailsPos, $healthTablePos);
        if ($activityPos !== false) {
            $this->assertLessThan($activityPos, $healthTablePos);
        }
    }

    public function test_the_local_preview_critical_scenario_shows_server_file_with_anomalies(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=critical')
            ->assertOk()
            ->assertSee('SERVER-FILE', false)
            ->assertSee('>Eventi Windows<', false);
    }

    public function test_the_local_preview_warning_scenario_shows_a_100_mbps_network_speed_example(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=warning')
            ->assertOk()
            ->assertSee('100 Mbps', false);
    }

    public function test_the_local_preview_regular_scenario_shows_a_regular_status(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=regular')
            ->assertOk()
            ->assertSee('Stato regolare', false);
    }
}
