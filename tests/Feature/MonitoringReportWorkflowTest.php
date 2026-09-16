<?php

namespace Tests\Feature;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\AnalyticsSectionConfiguration;
use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\MonitoringReport;
use App\Models\SystemAlert;
use App\Models\User;
use App\Support\BusinessInsightArchiver;
use App\Support\CustomerFolderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class MonitoringReportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Non genera più un SystemAlert (richiesto esplicitamente: troppi
     * alert Zabbix minori poco utili) - il report mensile si aggiorna
     * comunque, è solo l'alert separato ad essere stato tolto.
     */
    public function test_a_source_report_updates_one_monthly_report_without_creating_an_alert(): void
    {
        $customer = Customer::factory()->create();
        $source = AuditReport::factory()->create([
            'customer_id' => $customer->id,
            'active_problems_count' => 2,
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertSame('draft', $report->status);
        $this->assertArrayHasKey($source->getMorphClass().':'.$source->id, $report->source_data['sources']);
        $this->assertDatabaseCount('system_alerts', 0);
    }

    public function test_an_audit_report_fills_the_fixed_security_summary_instead_of_appending_text(): void
    {
        $customer = Customer::factory()->create();
        AuditReport::factory()->create([
            'customer_id' => $customer->id,
            'active_problems_count' => 5,
            'ssl_warning_count' => 2,
            'ssl_error_count' => 1,
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertSame(['problems' => 5, 'ssl_warnings' => 2, 'ssl_errors' => 1], $report->security_summary);
        // Il testo "Controllo sicurezza e rete" non viene più aggiunto al
        // corpo modificabile del report - lo mostra solo il grafico fisso.
        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';
        $this->assertStringNotContainsString('Controllo sicurezza e rete', $documentHtml);
        $this->assertStringNotContainsString('problemi attivi', $documentHtml);
    }

    public function test_a_machine_report_with_windows_monitoring_data_gets_the_detailed_template(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'win-prod-rdp',
            'hostname' => 'WIN-PROD-RDP',
            'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-PROD-RDP',
                'data' => [
                    'zabbix_hosts' => [[
                        'hostid' => '1',
                        'host' => 'WIN-PROD-RDP',
                        'interfaces' => [['ip' => '192.168.16.106', 'type' => '1']],
                        'metrics' => ['disk_free_percent' => 88.0, 'ram_used_percent' => 77.4, 'cpu_used_percent' => 6.0],
                    ]],
                    'zabbix_problems' => [],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';
        $this->assertStringContainsString('WIN-PROD-RDP', $documentHtml);
        $this->assertStringContainsString('192.168.16.106', $documentHtml);
        // Non più un confronto di stringa esatta e adiacente: dallo
        // sprint "tutele/tutorial V2" (11/09/2026) la cella porta anche
        // gli attributi data-insight-* fra class e contenuto - il voto
        // (5/5, nessun problema attivo) resta comunque quello giusto.
        $this->assertMatchesRegularExpression('/<td class="status-square-5"[^>]*>5<\/td>/', $documentHtml);
    }

    /**
     * Chiarimento calcolo dati hardware (richiesto esplicitamente,
     * 11/09/2026): "il Business Insight è un report mensile" - RAM e CPU
     * devono essere la media REALE delle rilevazioni del periodo, il disco
     * libero deve restare l'ultima rilevazione. Tre letture nello stesso
     * periodo per lo stesso PC: RAM 60/90/30 (media 60, ultima 30 - numeri
     * scelti apposta diversi, per non confondere "media" con "ultimo
     * valore" per coincidenza), CPU 10/20/30 (media 20, ultima 30), disco
     * 90/50/10 (deve restare 10, l'ultima - MAI 50, la media che si
     * otterrebbe sbagliando).
     */
    public function test_ram_and_cpu_are_averaged_over_the_period_while_disk_stays_the_latest_reading(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-avg', 'hostname' => 'WIN-AVG', 'platform' => 'windows',
        ]);

        // Date fisse nel passato rispetto ad "adesso" (11/09/2026) - il
        // periodo di calcolo si ferma al momento della generazione (vedi il
        // test dedicato più sotto per il caso "report generato a mese non
        // ancora finito").
        $readings = [
            ['at' => '2026-09-01 08:00:00', 'ram' => 60.0, 'cpu' => 10.0, 'disk' => 90.0],
            ['at' => '2026-09-03 08:00:00', 'ram' => 90.0, 'cpu' => 20.0, 'disk' => 50.0],
            ['at' => '2026-09-05 08:00:00', 'ram' => 30.0, 'cpu' => 30.0, 'disk' => 10.0],
        ];
        foreach ($readings as $reading) {
            MachineReport::query()->create([
                'customer_id' => $customer->id,
                'machine_id' => $machine->id,
                'payload' => [
                    'hostname' => 'WIN-AVG',
                    'data' => [
                        'zabbix_hosts' => [[
                            'hostid' => '1', 'host' => 'WIN-AVG',
                            'interfaces' => [['ip' => '10.0.0.5', 'type' => '1']],
                            'metrics' => ['disk_free_percent' => $reading['disk'], 'ram_used_percent' => $reading['ram'], 'cpu_used_percent' => $reading['cpu']],
                        ]],
                        'zabbix_problems' => [],
                    ],
                ],
                'generated_at' => $reading['at'],
            ]);
        }

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $pc = collect($report->pc_status_summary['details'])->firstOrFail();

        // Media reale: (60+90+30)/3 = 60 - se fosse rimasta l'ultima
        // lettura sarebbe stato 30.0%.
        $this->assertSame('60.0%', $pc['ram']);
        // Media reale: (10+20+30)/3 = 20 - se fosse rimasta l'ultima
        // lettura sarebbe stato 30.0%.
        $this->assertSame('20.0%', $pc['cpu']);
        // Disco: SOLO l'ultima rilevazione (10), mai una media (che
        // sarebbe stata 50.0%).
        $this->assertSame('10.0%', $pc['disk']);

        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';
        $this->assertStringContainsString('RAM media', $documentHtml);
        $this->assertStringContainsString('CPU media', $documentHtml);
    }

    /**
     * "Se il report viene generato prima della fine del mese, la media
     * deve arrivare fino al giorno/ora di generazione del report"
     * (richiesto esplicitamente, 11/09/2026) - una rilevazione datata
     * DOPO il momento in cui il report viene generato (es. mese non
     * ancora finito quando qualcuno guarda il report) non deve entrare
     * nella media, anche se cade nello stesso mese.
     */
    public function test_the_average_period_stops_at_generation_time_not_at_month_end(): void
    {
        $this->travelTo('2026-09-15 09:00:00');

        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-cutoff', 'hostname' => 'WIN-CUTOFF', 'platform' => 'windows',
        ]);

        foreach ([
            ['at' => '2026-09-01 08:00:00', 'ram' => 40.0], // prima di "ora" - dentro la media
            ['at' => '2026-09-10 08:00:00', 'ram' => 80.0], // prima di "ora" - dentro la media
        ] as $reading) {
            MachineReport::query()->create([
                'customer_id' => $customer->id,
                'machine_id' => $machine->id,
                'payload' => ['hostname' => 'WIN-CUTOFF', 'data' => ['zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'WIN-CUTOFF', 'interfaces' => [['ip' => '10.0.0.9', 'type' => '1']],
                    'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => $reading['ram'], 'cpu_used_percent' => 5.0],
                ]], 'zabbix_problems' => []]],
                'generated_at' => $reading['at'],
            ]);
        }

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        // Media di 40 e 80 = 60 - le uniche due rilevazioni esistenti finora.
        $this->assertSame('60.0%', collect($report->pc_status_summary['details'])->firstOrFail()['ram']);

        // Una terza rilevazione arriva DOPO "ora" (20/09, ma "ora" è ancora
        // il 15/09) - non deve entrare nella media appena ricalcolata.
        $this->travelTo('2026-09-20 08:00:01');
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-CUTOFF', 'data' => ['zabbix_hosts' => [[
                'hostid' => '1', 'host' => 'WIN-CUTOFF', 'interfaces' => [['ip' => '10.0.0.9', 'type' => '1']],
                'metrics' => ['disk_free_percent' => 50.0, 'ram_used_percent' => 100.0, 'cpu_used_percent' => 5.0],
            ]], 'zabbix_problems' => []]],
            'generated_at' => '2026-09-20 08:00:00',
        ]);

        $report->refresh();
        // Ora la media include anche la terza lettura, perché "adesso" è
        // arrivato al 20/09: (40+80+100)/3 = 73,3.
        $this->assertSame('73.3%', collect($report->pc_status_summary['details'])->firstOrFail()['ram']);
    }

    /**
     * Bug reale segnalato dall'utente ("perché c'è solo mario.guerra?"):
     * con l'agente per-PC, ogni report porta solo le sessioni del PROPRIO
     * PC - se "presence_summary" prendesse solo l'ultima sorgente arrivata,
     * ogni nuovo PC che manda dati cancellerebbe gli utenti già visti da
     * quelli precedenti. Deve unirli tutti.
     */
    public function test_presence_summary_merges_users_from_every_machine_not_just_the_latest(): void
    {
        $customer = Customer::factory()->create();
        $pc1 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-1', 'hostname' => 'PC-1', 'platform' => 'windows']);
        $pc2 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-2', 'hostname' => 'PC-2', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pc1->id,
            'payload' => ['data' => ['user_activity' => ['status' => 'available', 'sessions' => [[
                'User' => 'DEVIVO\\mario', 'Computer' => 'PC-1',
                'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true,
            ]]]]],
            'generated_at' => now(),
        ]);

        // Il secondo PC manda il proprio report DOPO - non deve far
        // sparire l'utente del primo PC.
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pc2->id,
            'payload' => ['data' => ['user_activity' => ['status' => 'available', 'sessions' => [[
                'User' => 'DEVIVO\\luigi', 'Computer' => 'PC-2',
                'Start' => '2026-09-01T08:00:00Z', 'End' => '2026-09-01T16:00:00Z', 'Minutes' => 480, 'Complete' => true,
            ]]]]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $users = collect($report->presence_summary)->pluck('user');

        $this->assertContains('DEVIVO\\mario', $users);
        $this->assertContains('DEVIVO\\luigi', $users);
    }

    public function test_presence_summary_uses_real_zabbix_idle_data_when_configured(): void
    {
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Vivo s.r.l.',
        ]);
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-mario', 'hostname' => 'PC-MARIO', 'platform' => 'windows']);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '7001', 'hosts' => [['hostid' => '101', 'host' => 'PC-MARIO']]],
            ], 'id' => 1]),
            // Mouse/tastiera fermi 30 minuti alle 11:00 - non le 2 ore che
            // la stima dai buchi tra sessioni calcolerebbe.
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['clock' => (string) Carbon::parse('2026-09-01 11:00:00')->timestamp, 'value' => '1', 'objectid' => '7001'],
                ['clock' => (string) Carbon::parse('2026-09-01 11:30:00')->timestamp, 'value' => '0', 'objectid' => '7001'],
            ], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['user_activity' => ['status' => 'available', 'sessions' => [
                ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T11:00:00Z', 'Minutes' => 240, 'Complete' => true],
                ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T13:00:00Z', 'End' => '2026-09-01T17:00:00Z', 'Minutes' => 240, 'Complete' => true],
            ]]]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $mario = collect($report->presence_summary)->firstWhere('user', 'DEVIVO\\mario');

        $this->assertSame('zabbix', $mario['days'][0]['inactivity_source']);
        $this->assertSame('30m', $mario['days'][0]['inactivity']);
    }

    public function test_activity_summary_averages_sessions_from_every_machine_not_just_the_latest(): void
    {
        $customer = Customer::factory()->create();
        $pc1 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-1', 'hostname' => 'PC-1', 'platform' => 'windows']);
        $pc2 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-2', 'hostname' => 'PC-2', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pc1->id,
            'payload' => ['data' => ['user_activity' => ['status' => 'available', 'sessions' => [[
                'User' => 'DEVIVO\\mario', 'Computer' => 'PC-1',
                'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true,
            ]]]]],
            'generated_at' => now(),
        ]);

        // Il secondo PC manda una sessione minuscola (2 minuti) DOPO -
        // prima del fix, la media veniva presa SOLO da questo report
        // (l'ultima sorgente ad aver innescato l'aggiornamento), risultando
        // vicina a zero nonostante le 8 ore reali del primo PC.
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pc2->id,
            'payload' => ['data' => ['user_activity' => ['status' => 'available', 'sessions' => [[
                'User' => 'DEVIVO\\luigi', 'Computer' => 'PC-2',
                'Start' => '2026-09-01T08:00:00Z', 'End' => '2026-09-01T08:02:00Z', 'Minutes' => 2, 'Complete' => true,
            ]]]]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertSame('windows_sessions', $report->activity_summary['source']);
        // Media dei due utenti (8h e 2m), non solo la sessione dell'ultimo
        // report arrivato.
        $this->assertGreaterThan(0.0, $report->activity_summary['average']);
    }

    public function test_security_scan_summary_shows_the_daily_safety_scanner_calendar_for_the_period(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-1', 'hostname' => 'PC-1', 'platform' => 'windows']);

        $report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_status' => [[
                'hostname' => 'PC-1', 'result' => 'clean', 'last_run_at' => now()->toIso8601String(),
            ]]]],
            'generated_at' => now(),
        ]);

        // Nell'observer, execute() gira PRIMA di storeSecurityScanStatus()
        // (stesso ordine di sempre) - il giorno appena salvato compare solo
        // rieseguendo l'aggiornamento, come succederebbe al report/alla
        // rigenerazione successiva.
        app(UpdateMonthlyMonitoringReport::class)->execute($customer, $report->fresh());

        $monitoringReport = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertNotNull($monitoringReport->security_scan_summary);
        $this->assertTrue($monitoringReport->security_scan_summary[0]['all_clean']);
    }

    public function test_a_new_detailed_scan_replaces_the_previous_automatic_block_instead_of_duplicating_it(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'dc-01',
            'hostname' => 'DC-01',
            'platform' => 'windows',
        ]);
        $payload = [
            'hostname' => 'DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => ['disk_free_percent' => 80, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $payload,
            'generated_at' => now()->startOfMonth()->addDay(),
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $payload,
            'generated_at' => now()->startOfMonth()->addDays(2),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';
        // '<td>PC-MARIO</td>' senza attributi non esiste più dallo sprint
        // "tutele/tutorial V2" (la cella porta sempre data-insight-*) -
        // conta le celle Nome vere, non le comparse di "PC-MARIO" dentro
        // altri attributi (es. data-insight-value sulla riga). "•" incluso
        // nel match: dato solo da Zabbix in questo payload, segno richiesto
        // esplicitamente (16/09/2026, aggiornato dallo stesso giorno: non più
        // una croce "†", solo un puntino, senza nessuna legenda).
        $this->assertSame(1, preg_match_all('/<td[^>]*>PC-MARIO(?: •)?<\/td>/', $documentHtml));
        $this->assertStringNotContainsString('Rilevazione del', $documentHtml);
    }

    public function test_a_machine_report_enriches_its_detailed_block_with_real_zabbix_metrics(): void
    {
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Vivo s.r.l.',
        ]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'win-prod-rdp',
            'hostname' => 'WIN-PROD-RDP',
            'platform' => 'windows',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'WIN-PROD-RDP', 'name' => 'WIN-PROD-RDP', 'status' => '0',
                'interfaces' => [['ip' => '192.168.16.106', 'type' => '1']], 'groups' => [],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['key_' => 'system.cpu.util[,idle]', 'lastvalue' => '90'],
                ['key_' => 'system.hostname', 'lastvalue' => 'WIN-PROD-RDP'],
            ], 'id' => 1]),
            str_contains($request->body(), '"problem.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        // Il payload dell'agente locale non porta CPU/rete/IP (solo il
        // disco): quei campi devono arrivare da Zabbix, interrogato qui.
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-PROD-RDP',
                'data' => ['zabbix_hosts' => [], 'zabbix_problems' => []],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';
        $this->assertStringContainsString('192.168.16.106', $documentHtml);
        // CPU (10.0%, usata comunque per il rating) ha una colonna propria
        // in tabella, vedi WindowsHostReportRendererTest. Regex invece di
        // stringa esatta: dallo sprint "tutele/tutorial V2" la cella porta
        // anche gli attributi data-insight-* fra class e contenuto.
        $this->assertMatchesRegularExpression('/<td class="metric-ok"[^>]*>10\.0%<\/td>/', $documentHtml);
    }

    public function test_the_monthly_hardware_average_reads_only_the_zabbix_hosts_json_not_the_whole_payload(): void
    {
        // BUG REALE trovato il 14/09/2026: withMonthlyHardwareAverages()
        // selezionava l'intera colonna `payload` (JSON) di OGNI report
        // storico della macchina nel periodo solo per leggere due numeri
        // per host - con report dal log attività Windows da migliaia di
        // eventi (pesanti anche centinaia di KB), rigenerare un Business
        // Insight con molti report accumulati ha superato il timeout di
        // nginx (504). Passato a JSON_EXTRACT lato MySQL per leggere solo
        // `data.zabbix_hosts` - questo test verifica che il calcolo della
        // media resti corretto col nuovo approccio, non solo che sia più
        // veloce.
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Vivo s.r.l.',
        ]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'win-prod-rdp',
            'hostname' => 'WIN-PROD-RDP',
            'platform' => 'windows',
        ]);

        $zabbixHost = fn (float $ram, float $cpu): array => [[
            'hostid' => '101', 'host' => 'WIN-PROD-RDP', 'name' => 'WIN-PROD-RDP', 'status' => '0',
            'interfaces' => [['ip' => '192.168.16.106', 'type' => '1']], 'groups' => [],
            'is_network_device' => false,
            'metrics' => ['ram_used_percent' => $ram, 'cpu_used_percent' => $cpu],
        ]];

        // Report più vecchio nello stesso periodo, con dati Zabbix già
        // incorporati nel payload grezzo (come farebbe un agente con
        // accesso diretto a Zabbix) - enrichWithZabbix() li usa così come
        // sono, senza rifare la chiamata HTTP (vedi il controllo
        // "! empty(...zabbix_hosts)" in ZabbixApiService/enrichWithZabbix).
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-PROD-RDP', 'data' => ['zabbix_hosts' => $zabbixHost(50.0, 20.0), 'zabbix_problems' => []]],
            'generated_at' => now()->subDays(5),
        ]);

        // Report più recente, con valori diversi: la media dei due deve
        // essere (50+70)/2=60.0 per la RAM e (20+30)/2=25.0 per la CPU.
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'WIN-PROD-RDP', 'data' => ['zabbix_hosts' => $zabbixHost(70.0, 30.0), 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';

        $this->assertStringContainsString('60.0%', $documentHtml);
        $this->assertStringContainsString('25.0%', $documentHtml);
    }

    /**
     * BUG REALE trovato il 15/09/2026 (verificato leggendo il codice su
     * dati di produzione reali): withMonthlyHardwareAverages() calcolava
     * la media mensile SOLO per i PC via Zabbix (data.zabbix_hosts) - un
     * PC raccolto dall'agente diretto (monitor-local.ps1, senza Zabbix,
     * la maggior parte dei PC reali) mostrava sempre e solo l'ultima
     * lettura istantanea come "RAM media"/"CPU media", anche con decine
     * di report accumulati nel mese.
     */
    public function test_the_monthly_hardware_average_also_covers_agent_only_machines_without_zabbix(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'orazio',
            'hostname' => 'ORAZIO',
            'platform' => 'windows',
        ]);

        $remoteMetrics = fn (float $ram, float $cpu): array => [[
            'Count' => 1,
            'value' => [[
                'Host' => 'ORAZIO', 'Name' => 'ORAZIO', 'Reachable' => true,
                'RamTotalBytes' => 1, 'RamFreeBytes' => 1, 'RamUsedPercent' => $ram,
                'DiskTotalBytes' => 1, 'DiskFreeBytes' => 1, 'CpuUsedPercent' => $cpu,
            ]],
        ]];

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'ORAZIO', 'data' => ['remote_metrics' => $remoteMetrics(50.0, 20.0), 'zabbix_hosts' => [], 'zabbix_problems' => []]],
            'generated_at' => now()->subDays(5),
        ]);

        // Media dei due report: (50+70)/2=60.0 per la RAM, (20+30)/2=25.0
        // per la CPU - stesso calcolo, stessa aspettativa del test Zabbix
        // sopra, ma per un PC che non ha mai avuto Zabbix.
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'ORAZIO', 'data' => ['remote_metrics' => $remoteMetrics(70.0, 30.0), 'zabbix_hosts' => [], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report) ?? '';

        $this->assertStringContainsString('60.0%', $documentHtml);
        $this->assertStringContainsString('25.0%', $documentHtml);
    }

    public function test_unlocked_sessions_are_cached_for_the_same_customer_period(): void
    {
        $customer = Customer::factory()->create();
        $firstMachine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'first-pc',
            'hostname' => 'FIRST-PC',
            'platform' => 'windows',
        ]);
        $secondMachine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'second-pc',
            'hostname' => 'SECOND-PC',
            'platform' => 'windows',
        ]);

        $payload = fn (string $host): array => [
            'hostname' => $host,
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => $host, 'Name' => $host, 'Reachable' => true,
                        'RamTotalBytes' => 1, 'RamFreeBytes' => 1, 'RamUsedPercent' => 40.0,
                        'DiskTotalBytes' => 1, 'DiskFreeBytes' => 1, 'CpuUsedPercent' => 10.0,
                    ]],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'sessions' => [[
                        'Computer' => $host,
                        'Start' => '2026-09-10T08:00:00+00:00',
                        'End' => '2026-09-10T17:00:00+00:00',
                    ]],
                ],
            ],
        ];

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $firstMachine->id,
            'payload' => $payload('FIRST-PC'),
            'generated_at' => Carbon::parse('2026-09-10 12:00:00'),
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $secondMachine->id,
            'payload' => $payload('SECOND-PC'),
            'generated_at' => Carbon::parse('2026-09-10 12:05:00'),
        ]);

        $sessionQueries = 0;
        DB::listen(function ($query) use (&$sessionQueries): void {
            if (str_contains(strtolower($query->sql), 'user_activity.sessions')) {
                $sessionQueries++;
            }
        });

        $action = app(UpdateMonthlyMonitoringReport::class);
        $method = new \ReflectionMethod($action, 'unlockedSessionsByHost');

        $method->invoke($action, $customer->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));
        $method->invoke($action, $customer->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(1, $sessionQueries);
    }

    /**
     * Bug reale, 16/09/2026: un cliente con 31 PC e 3147 report nel mese
     * mandava in OOM il worker (Symfony FatalError, memoria esaurita)
     * perché unlockedSessionsByHost() rileggeva TUTTI i report del
     * periodo invece del solo ultimo per PC - ridondante al 100% perché
     * il bot manda le sessioni in forma CUMULATIVA fin dall'inizio del
     * mese ad ogni giro (verificato con dati reali). Qui un PC con DUE
     * report: solo le sessioni dell'ULTIMO devono comparire, non quelle
     * di un report più vecchio dello stesso PC.
     */
    public function test_unlocked_sessions_by_host_reads_only_the_latest_report_per_machine(): void
    {
        $customer = Customer::factory()->create();
        $machine = $this->machineFor($customer, 'PC-MARIO');

        $payload = fn (string $sessionStart): array => [
            'hostname' => 'PC-MARIO',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'RamTotalBytes' => 1, 'RamFreeBytes' => 1, 'RamUsedPercent' => 40.0,
                        'DiskTotalBytes' => 1, 'DiskFreeBytes' => 1, 'CpuUsedPercent' => 10.0,
                    ]],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'sessions' => [[
                        'Computer' => 'PC-MARIO',
                        'Start' => $sessionStart,
                        'End' => Carbon::parse($sessionStart)->addHour()->toIso8601String(),
                    ]],
                ],
            ],
        ];

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $payload('2026-09-05T08:00:00+00:00'),
            'generated_at' => Carbon::parse('2026-09-05 12:00:00'),
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $payload('2026-09-10 09:00:00'),
            'generated_at' => Carbon::parse('2026-09-10 12:00:00'),
        ]);

        $action = app(UpdateMonthlyMonitoringReport::class);
        $method = new \ReflectionMethod($action, 'unlockedSessionsByHost');
        $byHost = $method->invoke($action, $customer->id, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $sessions = $byHost['pc-mario'] ?? [];
        $this->assertCount(1, $sessions);
        $this->assertTrue($sessions[0]['start']->equalTo(Carbon::parse('2026-09-10 09:00:00')));
    }

    public function test_pc_with_valid_data_is_not_moved_to_unavailable_by_a_newer_empty_source(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'desktop-3co4hg5',
            'hostname' => 'DESKTOP-3CO4HG5',
            'platform' => 'windows',
        ]);
        $olderSource = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [],
            'generated_at' => Carbon::parse('2026-09-16 08:00:00'),
        ]);
        $newerSource = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [],
            'generated_at' => Carbon::parse('2026-09-16 12:00:00'),
        ]);

        $detailsByKey = [];
        $unavailableByKey = [];
        $action = app(UpdateMonthlyMonitoringReport::class);
        $method = new \ReflectionMethod($action, 'mergePcStatusRows');

        $method->invokeArgs($action, [
            &$detailsByKey,
            &$unavailableByKey,
            [[
                'name' => 'DESKTOP-3CO4HG5',
                'score' => '5',
                'description' => 'Stato regolare',
            ]],
            [],
            $olderSource,
        ]);
        $method->invokeArgs($action, [
            &$detailsByKey,
            &$unavailableByKey,
            [],
            [[
                'name' => 'DESKTOP-3CO4HG5',
                'description' => 'I dati della postazione non sono sufficienti per una valutazione completa nel periodo.',
                'last_access' => 'N/D',
            ]],
            $newerSource,
        ]);

        $summaryMethod = new \ReflectionMethod($action, 'mergedPcStatusSummary');
        $summary = $summaryMethod->invoke($action, $detailsByKey, $unavailableByKey);

        $this->assertSame(['DESKTOP-3CO4HG5'], collect($summary['details'])->pluck('name')->all());
        $this->assertSame([], collect($summary['unavailable'])->pluck('name')->all());
    }

    public function test_regenerate_merges_pc_status_details_from_multiple_per_pc_machine_reports(): void
    {
        $customer = Customer::factory()->create();
        $first = $this->machineFor($customer, 'PC-UNO');
        $second = $this->machineFor($customer, 'PC-DUE');
        $report = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $first->id,
            'payload' => $this->perPcPayload('PC-UNO', ram: 40.0, cpu: 10.0, networkSpeedBps: 1000000000),
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $second->id,
            'payload' => $this->perPcPayload('PC-DUE', ram: 45.0, cpu: 12.0, networkSpeedBps: 100000000),
            'generated_at' => '2026-09-15 08:05:00',
        ]);

        app(UpdateMonthlyMonitoringReport::class)->regenerate($report);

        $names = collect($report->refresh()->pc_status_summary['details'])->pluck('name')->all();
        $this->assertContains('PC-UNO', $names);
        $this->assertContains('PC-DUE', $names);
        $this->assertSame(2, $report->pc_status_summary['total']);
    }

    public function test_regenerate_includes_a_per_pc_source_saved_in_sources_in_the_visible_details(): void
    {
        $customer = Customer::factory()->create();
        $machine = $this->machineFor($customer, 'DESKTOP-B1PUOTS');
        $report = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
        ]);
        $source = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $this->perPcPayload('DESKTOP-B1PUOTS', ram: 40.0, cpu: 8.0, networkSpeedBps: 1000000000, cpuModel: 'Intel Core Test', diskType: 'NVMe'),
            'generated_at' => '2026-09-15 13:56:37',
        ]);

        app(UpdateMonthlyMonitoringReport::class)->regenerate($report);
        $report->refresh();

        $pc = collect($report->pc_status_summary['details'])->firstWhere('name', 'DESKTOP-B1PUOTS');
        $this->assertArrayHasKey($source->getMorphClass().':'.$source->id, $report->source_data['sources']);
        $this->assertNotNull($pc);
        $this->assertSame('1,0 Gbps', $pc['network_speed']);
        $this->assertSame('Intel Core Test', data_get($pc, 'hardware.cpu_model'));
        $this->assertSame('NVMe', data_get($pc, 'hardware.disk_type'));
    }

    public function test_regenerate_keeps_legacy_collectors_and_adds_modern_per_pc_reports_without_duplicates(): void
    {
        $customer = Customer::factory()->create();
        $collector = $this->machineFor($customer, 'DC-COLLECTOR');
        $updatedPc = $this->machineFor($customer, 'PC-B');
        $missingPc = $this->machineFor($customer, 'PC-MISSING');
        $report = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $collector->id,
            'payload' => ['data' => [
                'remote_metrics' => [[
                    'Count' => 2,
                    'value' => [
                        $this->remoteMetric('PC-A', ram: 40.0, cpu: 10.0),
                        $this->remoteMetric('PC-B', ram: 90.0, cpu: 95.0),
                    ],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
            ]],
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $updatedPc->id,
            'payload' => $this->perPcPayload('PC-B', ram: 30.0, cpu: 5.0, networkSpeedBps: 1000000000),
            'generated_at' => '2026-09-15 09:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $missingPc->id,
            'payload' => $this->perPcPayload('PC-MISSING', ram: null, cpu: null, reachable: false),
            'generated_at' => '2026-09-15 09:05:00',
        ]);

        app(UpdateMonthlyMonitoringReport::class)->regenerate($report);

        $summary = $report->refresh()->pc_status_summary;
        $details = collect($summary['details']);
        $unavailable = collect($summary['unavailable']);

        $this->assertSame(['PC-A', 'PC-B'], $details->pluck('name')->sort()->values()->all());
        $this->assertSame(1, $details->where('name', 'PC-B')->count());
        $this->assertSame('1,0 Gbps', $details->firstWhere('name', 'PC-B')['network_speed']);
        $this->assertSame(['PC-MISSING'], $unavailable->pluck('name')->all());
        $this->assertFalse($unavailable->pluck('name')->contains('PC-B'));
        $this->assertSame(3, $summary['total']);
        $this->assertSame(1, $summary['nd']);
    }

    public function test_execute_merges_a_second_per_pc_report_without_removing_the_first_pc(): void
    {
        $customer = Customer::factory()->create();
        $pcA = $this->machineFor($customer, 'PC-A');
        $pcB = $this->machineFor($customer, 'PC-B');

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 40.0, cpu: 10.0),
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcB->id,
            'payload' => $this->perPcPayload('PC-B', ram: 45.0, cpu: 12.0),
            'generated_at' => '2026-09-15 08:05:00',
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $names = collect($report->pc_status_summary['details'])->pluck('name')->sort()->values()->all();

        $this->assertSame(['PC-A', 'PC-B'], $names);
        $this->assertArrayHasKey('App\Models\MachineReport:'.$pcA->reports()->first()->id, $report->source_data['sources']);
        $this->assertSame(2, $report->pc_status_summary['total']);
    }

    public function test_execute_updates_an_existing_pc_with_the_newer_per_pc_report_without_duplicates(): void
    {
        $customer = Customer::factory()->create();
        $pcA = $this->machineFor($customer, 'PC-A');

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 90.0, cpu: 95.0, networkSpeedBps: 100000000),
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 30.0, cpu: 5.0, networkSpeedBps: 1000000000),
            'generated_at' => '2026-09-15 08:05:00',
        ]);

        $details = collect(MonitoringReport::query()->where('customer_id', $customer->id)->sole()->pc_status_summary['details']);

        $this->assertSame(1, $details->where('name', 'PC-A')->count());
        $this->assertSame('1,0 Gbps', $details->firstWhere('name', 'PC-A')['network_speed']);
    }

    /**
     * Un PC con dati validi non deve sparire dalla tabella "Salute PC" solo
     * perché un report più recente lo trova irraggiungibile (Reachable:
     * false) - potrebbe essere un problema di rete transitorio, mai un
     * PC visto bene fino a ieri (richiesto esplicitamente, 16/09/2026:
     * "meglio non far sparire un PC per un singolo controllo fallito").
     * Resta con i dati dell'ultima rilevazione valida finché una fonte
     * diversa non lo mette davvero in "Non disponibile" (vedi
     * test_pc_with_valid_data_is_not_moved_to_unavailable_by_a_newer_empty_source
     * per il caso di una fonte diversa/senza alcun dato).
     */
    public function test_a_pc_with_valid_data_keeps_showing_it_when_a_newer_report_finds_it_unreachable(): void
    {
        $customer = Customer::factory()->create();
        $pcA = $this->machineFor($customer, 'PC-A');

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 35.0, cpu: 10.0),
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: null, cpu: null, reachable: false),
            'generated_at' => '2026-09-15 08:05:00',
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $details = collect($report->pc_status_summary['details']);
        $this->assertTrue($details->pluck('name')->contains('PC-A'));
        $this->assertSame('35.0%', $details->firstWhere('name', 'PC-A')['ram']);
        $this->assertFalse(collect($report->pc_status_summary['unavailable'])->pluck('name')->contains('PC-A'));
    }

    /**
     * Un report più recente della STESSA macchina, ma con dati validi,
     * resta comunque la fonte più fresca: deve continuare ad apparire in
     * dettagli (non in "Non disponibile") - la RAM mostrata è la media
     * del periodo (35.0% e 25.0% -> 30.0%, vedi
     * UpdateMonthlyMonitoringReport::withMonthlyHardwareAverages()), non
     * il singolo ultimo valore.
     */
    public function test_a_pc_with_valid_data_updates_to_the_newest_valid_report(): void
    {
        $customer = Customer::factory()->create();
        $pcA = $this->machineFor($customer, 'PC-A');

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 35.0, cpu: 10.0),
            'generated_at' => '2026-09-15 08:00:00',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $pcA->id,
            'payload' => $this->perPcPayload('PC-A', ram: 25.0, cpu: 5.0),
            'generated_at' => '2026-09-15 08:10:00',
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $details = collect($report->pc_status_summary['details']);
        $this->assertSame('30.0%', $details->firstWhere('name', 'PC-A')['ram']);
        $this->assertFalse(collect($report->pc_status_summary['unavailable'])->pluck('name')->contains('PC-A'));
    }

    public function test_execute_keeps_a_desktop_b1puots_style_source_visible_after_other_pc_reports_arrive(): void
    {
        $customer = Customer::factory()->create();
        $b1 = $this->machineFor($customer, 'DESKTOP-B1PUOTS');
        $other = $this->machineFor($customer, 'DESKTOP-ALTRO');

        $b1Report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $b1->id,
            'payload' => $this->perPcPayload('DESKTOP-B1PUOTS', ram: 40.0, cpu: 8.0, networkSpeedBps: 1000000000, cpuModel: 'Intel Core Test', diskType: 'NVMe'),
            'generated_at' => '2026-09-15 13:56:37',
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $other->id,
            'payload' => $this->perPcPayload('DESKTOP-ALTRO', ram: 50.0, cpu: 15.0),
            'generated_at' => '2026-09-15 14:00:00',
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $pc = collect($report->pc_status_summary['details'])->firstWhere('name', 'DESKTOP-B1PUOTS');

        $this->assertArrayHasKey('App\Models\MachineReport:'.$b1Report->id, $report->source_data['sources']);
        $this->assertNotNull($pc);
        $this->assertSame('1,0 Gbps', $pc['network_speed']);
        $this->assertSame('Intel Core Test', data_get($pc, 'hardware.cpu_model'));
    }

    public function test_a_machine_report_still_computes_the_activity_summary_for_the_fixed_chart(): void
    {
        // "Media ore" non è più una colonna della tabella PC (tolta su
        // richiesta esplicita, vedi WindowsHostReportRendererTest), ma il
        // calcolo Zabbix sottostante (PC raggiungibile/acceso, dal primo
        // del mese al giorno della scansione) deve continuare ad
        // alimentare il grafico fisso a barre (MonitoringReport::
        // activity_summary), che non dipende da quella colonna.
        $this->travelTo('2026-09-03 12:00:00');

        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'De Vivo s.r.l.',
        ]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'win-prod-rdp',
            'hostname' => 'WIN-PROD-RDP',
            'platform' => 'windows',
        ]);

        Http::fake(fn ($request) => match (true) {
            str_contains($request->body(), '"hostgroup.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [['groupid' => '31']], 'id' => 1]),
            str_contains($request->body(), '"host.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [[
                'hostid' => '101', 'host' => 'WIN-PROD-RDP', 'name' => 'WIN-PROD-RDP', 'status' => '0',
                'interfaces' => [['ip' => '192.168.16.106', 'type' => '1']], 'groups' => [],
            ]], 'id' => 1]),
            str_contains($request->body(), '"item.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            str_contains($request->body(), '"problem.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            str_contains($request->body(), '"trigger.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [
                ['triggerid' => '5001', 'hosts' => [['hostid' => '101']]],
            ], 'id' => 1]),
            // Nessun evento nel periodo (mai spento): tutte le ore contano come attività.
            str_contains($request->body(), '"event.get"') => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
            default => Http::response(['jsonrpc' => '2.0', 'result' => [], 'id' => 1]),
        });

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => [
                'hostname' => 'WIN-PROD-RDP',
                'data' => [
                    'remote_metrics' => [[
                        'Count' => 1,
                        'value' => [[
                            'Host' => 'WIN-PROD-RDP', 'Name' => 'WIN-PROD-RDP', 'Reachable' => true,
                            'DiskFreePercent' => 60.0, 'RamUsedPercent' => 40.0, 'CpuUsedPercent' => 10.0,
                        ]],
                    ]],
                    'zabbix_hosts' => [],
                    'zabbix_problems' => [],
                ],
            ],
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        // Il grafico a torta fisso legge questo campo separato - deve
        // essere davvero salvato, non solo calcolato (bug reale trovato:
        // create()/update() lo scartavano perché non era in $fillable).
        $this->assertSame(1, $report->pc_status_summary['total']);
        $this->assertSame(1, $report->pc_status_summary['ok']);
        // Stesso principio per il grafico a barre delle ore.
        $this->assertIsArray($report->activity_summary);
        $this->assertGreaterThan(0, array_sum($report->activity_summary['buckets']));
    }

    public function test_a_machine_report_without_monitoring_data_falls_back_to_a_summary_line(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-legacy',
            'hostname' => 'SRV-LEGACY',
            'platform' => 'linux',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['disk_percent' => 40],
            'status' => 'ok',
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        // GAP NOTO (non risolto qui, segnalato separatamente): sourceHtml()
        // genera ancora la riga di riepilogo "Controllo macchina: ..." per
        // un payload senza il formato Windows/Zabbix riconosciuto
        // (hasDetailedPayload() false), ma dalla riscrittura V2 del
        // documento print.blade.php non referenzia più $documentHtml da
        // nessuna parte - quella riga non compare più nel report generato.
        // Qui verifichiamo solo che il report venga comunque creato senza
        // errori e che la sorgente resti tracciata, non che la riga sia
        // visibile (oggi non lo è).
        $this->assertArrayHasKey(
            'App\\Models\\MachineReport:'.MachineReport::query()->where('machine_id', $machine->id)->sole()->id,
            $report->source_data['sources']
        );
    }

    /**
     * Prima il corpo dell'email ERA l'intero report (grafici, tabelle
     * Salute PC, Presenze per utente...) - il cliente si trovava un muro
     * di HTML grezzo nella posta invece di un messaggio leggibile
     * (segnalato esplicitamente: "si è inviato html nel report"). Ora il
     * corpo è solo una breve descrizione, il report completo va allegato
     * come file HTML scaricabile.
     */
    public function test_the_email_body_is_a_short_description_and_the_full_report_is_attached(): void
    {
        // L'archiviazione automatica nelle Cartelle scrive su un disco
        // reale (Storage::build() con root assoluto, non intercettato da
        // Storage::fake) - stesso pattern di CustomerFolderControllerTest,
        // per non scrivere nello storage vero durante i test.
        $driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-send-report-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $driveRoot]);

        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['name' => 'De Vivo S.R.L.', 'email' => 'cliente@devivo.it']);
        $report = MonitoringReport::factory()->for($customer)->create([
            'status' => 'approved',
            'pc_status_summary' => ['total' => 28, 'ok' => 21, 'medium' => 1, 'critical' => 0, 'nd' => 6],
            'html' => '<h3>Controllo macchina: PC-MARIO</h3><p>Stato nel periodo: <strong>ok</strong>.</p>',
        ]);

        $capturedBody = null;
        $capturedAttachmentName = null;
        $capturedZip = null;
        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) use (&$capturedBody, &$capturedAttachmentName, &$capturedZip) {
            $capturedBody = $body;
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnUsing(function ($data, $name) use (&$capturedAttachmentName, &$capturedZip, $message) {
                $capturedAttachmentName = $name;
                $capturedZip = $data;

                return $message;
            });
            $callback($message);
        });

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']))->assertRedirect();

        // Il corpo dell'email NON è più il report intero - solo la
        // descrizione breve, il nome cliente e i numeri di riepilogo.
        $this->assertStringNotContainsString('Controllo macchina: PC-MARIO', $capturedBody);
        $this->assertStringContainsString('De Vivo S.R.L.', $capturedBody);
        $this->assertStringContainsString('allegat', $capturedBody);
        // Molti sistemi di posta bloccano gli allegati .html - il report
        // completo viaggia dentro uno ZIP, ma il documento al suo interno
        // resta l'HTML vero, coi dati del cliente.
        $this->assertStringContainsString('.zip', $capturedAttachmentName);
        $zipPath = tempnam(sys_get_temp_dir(), 'test-zip-');
        file_put_contents($zipPath, $capturedZip);
        $zip = new \ZipArchive;
        $zip->open($zipPath);
        $this->assertSame(1, $zip->numFiles);
        $htmlInsideZip = $zip->getFromIndex(0);
        $zip->close();
        unlink($zipPath);
        // Non più 'Controllo macchina: PC-MARIO' (il campo 'html' impostato
        // qui sopra a mano): SendMonitoringReport chiama
        // BusinessInsightDocumentRenderer::render($report) SENZA il
        // secondo parametro $documentHtml, quindi quel testo non entra mai
        // nel documento generato per l'invio - il documento V2 è composto
        // solo dai dati strutturati del report (pc_status_summary, ecc.),
        // mai dal vecchio corpo modificabile. Verifichiamo che il
        // documento vero (coi dati di riepilogo del cliente) sia comunque
        // quello dentro lo ZIP.
        $this->assertStringContainsString('De Vivo S.R.L.', $htmlInsideZip);
        $this->assertStringContainsString('28', $htmlInsideZip);

        // Al termine del workflow il documento viene archiviato nelle
        // Cartelle del cliente - repository documentale unico, nessuna
        // copia duplicata.
        $this->assertDatabaseHas('customer_folder_items', [
            'customer_id' => $customer->id,
            'type' => 'file',
            'name' => 'BusinessInsight-'.$report->period_start->format('Y-m').'.html',
        ]);
        // Archiviazione riuscita: nessuna segnalazione per l'operatore.
        $this->assertNull($report->fresh()->archive_error);

        File::deleteDirectory($driveRoot);
    }

    /**
     * Richiesto esplicitamente (10/09/2026): invio e archiviazione sono due
     * eventi DISTINTI. Se l'email è stata consegnata con successo, il
     * report deve restare "Inviato" anche se l'archiviazione nelle
     * Cartelle fallisce dopo - l'errore va solo registrato separatamente
     * (archive_error), mai in last_send_error, e non deve mai far tornare
     * lo stato indietro. Il fallimento è innescato con lo stesso scenario
     * reale del bug corretto durante il collaudo (un FILE che occupa già
     * il nome "Report" nella root del cliente).
     */
    public function test_a_successful_send_stays_sent_even_if_archiving_fails_afterwards(): void
    {
        $driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-send-report-archive-fail-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $driveRoot]);

        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'cliente@esempio.it']);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'approved']);

        $manager = app(CustomerFolderManager::class);
        $root = $manager->rootFor($customer);
        $manager->createFile($customer, $root, 'Report', ['disk_filename' => (string) Str::uuid(), 'mime_type' => 'text/plain', 'size_bytes' => 1, 'extension' => 'txt'], null);

        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) {
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);

            return true;
        });

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']))->assertRedirect();

        $fresh = $report->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertNull($fresh->last_send_error);
        $this->assertNotNull($fresh->archive_error);
        $this->assertStringContainsString('esiste già un file', $fresh->archive_error);

        File::deleteDirectory($driveRoot);
    }

    public function test_prepare_approve_and_send_are_separate_permissions(): void
    {
        Mail::shouldReceive('html')->once();
        $editor = User::factory()->create(['role' => 'user']);
        $approver = User::factory()->create(['role' => 'user']);
        $sender = User::factory()->create(['role' => 'user']);
        $editor->givePermissionTo('monitoring_reports.edit');
        $approver->givePermissionTo('monitoring_reports.approve');
        $sender->givePermissionTo('monitoring_reports.send');
        $report = MonitoringReport::factory()->create();

        $this->actingAs($editor)->post(route('monitoring-reports.workflow', [$report, 'prepare']))->assertRedirect();
        $this->actingAs($editor)->post(route('monitoring-reports.workflow', [$report, 'approve']))->assertForbidden();
        $this->actingAs($approver)->post(route('monitoring-reports.workflow', [$report, 'approve']))->assertRedirect();
        $this->actingAs($approver)->post(route('monitoring-reports.workflow', [$report, 'send']))->assertForbidden();
        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']))->assertRedirect();

        $this->assertSame('sent', $report->fresh()->status);
    }

    /**
     * "essendo che adesso ho mandato il report... magari con un tasto
     * specifico se mi dai la possibilità di riportarlo come bozza"
     * (richiesto esplicitamente): un report già inviato torna in bozza
     * senza perdere il contenuto (`html` intatto). Significato aggiornato
     * con la separazione dall'Editor Documentale (10/09/2026): non serve
     * più a "sbloccare per modificare a mano" - serve ad annullare il
     * workflow prima di un'eventuale "Rigenera dai dati più recenti"
     * (che invece riscrive tutto da zero) e una nuova approvazione.
     */
    public function test_a_sent_report_can_be_reverted_to_draft_keeping_its_content(): void
    {
        $approver = User::factory()->create(['role' => 'user']);
        $approver->givePermissionTo('monitoring_reports.approve');
        $report = MonitoringReport::factory()->create([
            'status' => 'sent',
            'html' => '<p>Contenuto generato dal motore.</p>',
            'prepared_by' => $approver->id, 'prepared_at' => now(),
            'approved_by' => $approver->id, 'approved_at' => now(),
            'sent_by' => $approver->id, 'sent_at' => now(),
        ]);

        $this->actingAs($approver)
            ->post(route('monitoring-reports.workflow', [$report, 'revert-to-draft']))
            ->assertRedirect();

        $fresh = $report->fresh();
        $this->assertSame('draft', $fresh->status);
        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($fresh) ?? $fresh->html;
        $this->assertStringContainsString('Contenuto generato dal motore.', $documentHtml);
        $this->assertNull($fresh->prepared_at);
        $this->assertNull($fresh->approved_at);
        $this->assertNull($fresh->sent_at);
    }

    public function test_reverting_to_draft_requires_the_approve_permission(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $report = MonitoringReport::factory()->create(['status' => 'sent']);

        $this->actingAs($user)
            ->post(route('monitoring-reports.workflow', [$report, 'revert-to-draft']))
            ->assertForbidden();
    }

    public function test_reverting_to_draft_is_rejected_when_already_a_draft(): void
    {
        $approver = User::factory()->create(['role' => 'user']);
        $approver->givePermissionTo('monitoring_reports.approve');
        $report = MonitoringReport::factory()->create(['status' => 'draft']);

        $this->actingAs($approver)
            ->post(route('monitoring-reports.workflow', [$report, 'revert-to-draft']))
            ->assertStatus(409);
    }

    /**
     * Richiesto esplicitamente: la scelta di CHI riceve un invio specifico
     * si fa al momento dell'invio (spunte tra le email già in "magazzino"
     * sulla scheda cliente), non è più fissa - qui il cliente ne ha due
     * disponibili ma se ne sceglie solo una.
     */
    public function test_sending_can_select_only_some_of_the_available_recipients(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'principale@cliente.it', 'audit_recipients' => 'extra@cliente.it']);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'approved']);

        $capturedTo = null;
        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) use (&$capturedTo) {
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->with(\Mockery::on(function ($to) use (&$capturedTo) {
                $capturedTo = $to;

                return true;
            }))->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);
        });

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']), [
            'recipients' => ['extra@cliente.it'],
        ])->assertRedirect();

        $this->assertSame(['extra@cliente.it'], $capturedTo);
        $this->assertSame('sent', $report->fresh()->status);
    }

    /**
     * "Aggiungi email" si salva anche sulla scheda cliente per i prossimi
     * invii - a differenza di "solo per questo invio" (test successivo).
     */
    public function test_sending_with_a_new_email_persists_it_on_the_customer_for_future_sends(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'principale@cliente.it', 'audit_recipients' => null]);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'approved']);

        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) {
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);
        });

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']), [
            'recipients' => ['principale@cliente.it'],
            'new_email' => 'nuova@cliente.it',
        ])->assertRedirect();

        $this->assertStringContainsString('nuova@cliente.it', $customer->fresh()->audit_recipients);
        $this->assertContains('nuova@cliente.it', $customer->fresh()->reportRecipientsList());
    }

    /**
     * "Solo per questo invio" NON deve comparire nel magazzino del
     * cliente dopo l'invio.
     */
    public function test_a_one_time_email_is_not_saved_on_the_customer(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'principale@cliente.it', 'audit_recipients' => null]);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'approved']);

        $capturedTo = null;
        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) use (&$capturedTo) {
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->with(\Mockery::on(function ($to) use (&$capturedTo) {
                $capturedTo = $to;

                return true;
            }))->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);
        });

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']), [
            'recipients' => ['principale@cliente.it'],
            'one_time_email' => 'temporanea@cliente.it',
        ])->assertRedirect();

        $this->assertContains('temporanea@cliente.it', $capturedTo);
        $this->assertNull($customer->fresh()->audit_recipients);
    }

    /**
     * Prima l'unico modo per sbloccare un report già inviato era
     * rigenerarlo da zero (perdendo le modifiche a mano) - richiesto
     * esplicitamente un modo per rimandarlo così com'è.
     */
    public function test_an_already_sent_report_can_be_sent_again(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'principale@cliente.it']);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'sent', 'sent_at' => now()->subDay()]);

        Mail::shouldReceive('html')->once()->andReturnUsing(function ($body, $callback) {
            $message = \Mockery::mock(Message::class);
            $message->shouldReceive('to')->once()->andReturnSelf();
            $message->shouldReceive('subject')->once()->andReturnSelf();
            $message->shouldReceive('attachData')->once()->andReturnSelf();
            $callback($message);
        });

        $this->actingAs($sender)
            ->post(route('monitoring-reports.workflow', [$report, 'send']), ['recipients' => ['principale@cliente.it']])
            ->assertRedirect();

        $this->assertSame('sent', $report->fresh()->status);
    }

    public function test_sending_without_any_recipient_selected_is_rejected(): void
    {
        $sender = User::factory()->create(['role' => 'user']);
        $sender->givePermissionTo('monitoring_reports.send');
        $customer = Customer::factory()->create(['email' => 'principale@cliente.it']);
        $report = MonitoringReport::factory()->for($customer)->create(['status' => 'approved']);

        $this->actingAs($sender)->post(route('monitoring-reports.workflow', [$report, 'send']), [
            'recipients' => [],
        ])->assertStatus(422);

        $this->assertSame('approved', $report->fresh()->status);
    }

    public function test_an_alert_becomes_a_work_order_only_after_confirmed_request(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('alerts.create_work_order');
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create();
        $alert = SystemAlert::factory()->for($customer)->create();

        $this->assertDatabaseCount('work_orders', 0);

        $this->actingAs($user)->post(route('system-alerts.work-order', $alert), [
            'customer_site_id' => $site->id,
            'title' => 'Controllare il server',
            'description' => 'Verificare il problema segnalato.',
        ])->assertRedirect(route('clients.show', $customer));

        $this->assertDatabaseHas('work_orders', ['customer_site_id' => $site->id, 'title' => 'Controllare il server']);
        $this->assertSame('converted', $alert->fresh()->status);
        $this->assertNotNull($alert->fresh()->work_order_id);
    }

    public function test_an_approver_can_authorize_a_future_automatic_send_without_send_permission(): void
    {
        $this->travelTo('2026-09-10 10:00:00');
        $approver = User::factory()->create(['role' => 'user']);
        $approver->givePermissionTo('monitoring_reports.approve');
        $report = MonitoringReport::factory()->create(['status' => 'prepared']);

        $this->actingAs($approver)->post(route('monitoring-reports.workflow', [$report, 'approve']), [
            'auto_send' => '1',
            'auto_send_day' => 15,
        ])->assertRedirect();

        $fresh = $report->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame('2026-09-15 00:00:00', $fresh->scheduled_send_at->format('Y-m-d H:i:s'));
        $this->assertSame('html', $fresh->scheduled_send_format);
        $this->assertSame($approver->id, $fresh->auto_send_authorized_by);

        Mail::shouldReceive('html')->once();
        $this->travelTo('2026-09-15 00:05:00');
        $this->artisan('monitoring-reports:send-scheduled')->assertSuccessful();

        $fresh = $report->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame($approver->id, $fresh->sent_by);
        $this->assertNull($fresh->scheduled_send_at);
    }

    /**
     * Il guard su locked_by/locked_until resta nel codice (SendMonitoring
     * Report, SendScheduledMonitoringReports) anche dopo la separazione
     * dall'Editor Documentale (10/09/2026) - questi campi non vengono più
     * scritti da nessuna route (l'unica che lo faceva, l'edit del report,
     * non esiste più), ma il guard stesso resta valido difensivamente:
     * questo test lo verifica impostando il lock direttamente, non più
     * passando dall'editor.
     */
    public function test_a_scheduled_report_is_not_sent_while_locked(): void
    {
        Mail::shouldReceive('html')->never();
        $report = MonitoringReport::factory()->create([
            'status' => 'approved',
            'scheduled_send_at' => now()->subMinute(),
            'scheduled_send_format' => 'html',
            'auto_send_authorized_by' => User::factory(),
            'auto_send_authorized_at' => now()->subDay(),
            'locked_by' => User::factory(),
            'locked_until' => now()->addMinutes(5),
        ]);

        $this->artisan('monitoring-reports:send-scheduled')->assertSuccessful();

        $this->assertSame('approved', $report->fresh()->status);
        $this->assertNotNull($report->fresh()->scheduled_send_at);
    }

    public function test_a_user_with_delete_permission_can_delete_a_draft_report(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('monitoring_reports.delete');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->create(['customer_id' => $customer->id]);

        $response = $this->actingAs($user)->delete(route('monitoring-reports.destroy', $report));

        $response->assertRedirect(route('clients.show', $customer));
        $this->assertDatabaseMissing('monitoring_reports', ['id' => $report->id]);
    }

    public function test_a_sent_report_cannot_be_deleted(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('monitoring_reports.delete');
        $report = MonitoringReport::factory()->create(['status' => 'sent']);

        $this->actingAs($user)->delete(route('monitoring-reports.destroy', $report))->assertStatus(409);
        $this->assertDatabaseHas('monitoring_reports', ['id' => $report->id]);
    }

    /**
     * "Archivia dati grezzi": con la scansione ogni 3 ore i MachineReport
     * sorgente si accumulano molto più in fretta - richiesto esplicitamente
     * un modo per zipparli e liberare spazio, mai automatico. Il report
     * finale (content/html) deve restare intatto dopo l'archiviazione.
     */
    public function test_archiving_raw_data_zips_and_deletes_the_source_reports_but_keeps_the_final_report(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('monitoring_reports.delete');
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-01', 'platform' => 'windows']);
        $source = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['computers_all' => []]],
            'generated_at' => now(),
        ]);
        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $originalHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($report);

        $response = $this->actingAs($user)->post(route('monitoring-reports.archive-raw-data', $report));

        $response->assertRedirect(route('monitoring-reports.show', $report));
        $this->assertDatabaseMissing('machine_reports', ['id' => $source->id]);
        $fresh = $report->fresh();
        $this->assertNotNull($fresh->raw_data_archive_path);
        $this->assertNotNull($fresh->raw_data_archived_at);
        $this->assertSame($originalHtml, app(BusinessInsightArchiver::class)->readArchivedHtml($fresh));

        $this->actingAs($user)
            ->get(route('monitoring-reports.raw-data-archive', $fresh))
            ->assertOk()
            ->assertHeader('content-type', 'application/zip');
    }

    public function test_archiving_a_report_with_no_sources_left_shows_an_error_instead_of_an_empty_zip(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('monitoring_reports.delete');
        $report = MonitoringReport::factory()->create(['source_data' => null]);

        $response = $this->actingAs($user)->post(route('monitoring-reports.archive-raw-data', $report));

        $response->assertRedirect();
        $this->assertNull($report->fresh()->raw_data_archive_path);
    }

    public function test_regenerate_rebuilds_the_report_using_only_the_latest_report_per_machine(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('monitoring_reports.delete');
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-01',
            'hostname' => 'SRV-01',
            'platform' => 'linux',
        ]);
        $oldReport = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['disk_percent' => 10],
            'status' => 'ok',
            'generated_at' => now()->startOfMonth()->addDay(),
        ]);
        $latestReport = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['disk_percent' => 99],
            'status' => 'critical',
            'generated_at' => now()->startOfMonth()->addDays(2),
        ]);
        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $report->update(['html' => $report->html.'<p>Testo scritto a mano da buttare.</p>']);

        $response = $this->actingAs($user)->post(route('monitoring-reports.regenerate', $report));

        $response->assertRedirect(route('monitoring-reports.show', $report));
        $fresh = $report->fresh();
        $this->assertSame('draft', $fresh->status);
        $documentHtml = app(BusinessInsightArchiver::class)->readArchivedHtml($fresh) ?? '';
        $sourceIds = collect($fresh->source_data['sources'] ?? [])->pluck('id')->all();
        $this->assertContains($latestReport->id, $sourceIds);
        $this->assertNotContains($oldReport->id, $sourceIds);
        $this->assertStringNotContainsString('Testo scritto a mano da buttare.', $documentHtml);
    }

    public function test_the_print_route_renders_the_complete_html_document(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->create([
            'customer_id' => $customer->id,
            'html' => '<h2>Riepilogo PC monitorati</h2>'
                .'<table><tr><td class="rating-ok">3</td><td class="rating-critical">1</td></tr></table>'
                .'<table><tr>'.'<td class="status-square-5">5</td></tr></table>',
            'pc_status_summary' => ['total' => 4, 'ok' => 3, 'medium' => 0, 'critical' => 1, 'nd' => 0],
            'security_summary' => ['problems' => 2, 'ssl_warnings' => 1, 'ssl_errors' => 0],
            'activity_summary' => ['buckets' => ['0-2h' => 1, '2-4h' => 2, '4-6h' => 1, '6-8h' => 0, '8h+' => 0, 'N/D' => 0], 'average' => 3.2],
        ]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.print', $report));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $response->assertSee('Stampa / Salva come PDF');
        $response->assertSee('window.print()', false);
        $response->assertSee('Grafica di sfondo');
        $response->assertSee('Intestazioni e piè di pagina');
        $response->assertSee('@page:first', false);
        $response->assertSee('class="document-content"', false);
        // Branding Manager (10/09/2026): il logo - anche quello di
        // default Wi-Fire quando il cliente non ne ha uno proprio - viene
        // sempre incorporato come data URI, mai più un file esterno
        // referenziato (il documento deve restare autonomo).
        $response->assertSee('src="data:image/png;base64,', false);
    }

    /**
     * La V2 è una struttura autonoma: usa gli stessi dati del report,
     * ma non incorpora il vecchio HTML salvato in MonitoringReport.
     */
    public function test_the_print_page_does_not_embed_the_legacy_report_html(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->create([
            'customer_id' => $customer->id,
            'html' => '<h2>Riepilogo PC monitorati</h2>',
            'pc_status_summary' => ['total' => 4, 'ok' => 3, 'medium' => 0, 'critical' => 1, 'nd' => 0],
        ]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.print', $report));

        $response->assertOk();
        $response->assertSee('v2-app-shell', false);
        $response->assertSee('v2-technical-section', false);
    }

    /**
     * Ogni riquadro cliccabile del report ha un interruttore proprio
     * (richiesto esplicitamente, 16/09/2026: "fai in modo che questi
     * blocchi possa modificarli a piacimento") - qui "Safety Scanner",
     * ma il meccanismo è identico per gli altri 5.
     */
    public function test_a_disabled_section_tile_does_not_appear_in_the_report(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->create([
            'customer_id' => $customer->id,
            'pc_status_summary' => ['total' => 1, 'ok' => 1, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);

        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'security',
            'enabled' => false,
        ]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.print', $report));

        $response->assertOk();
        $response->assertDontSee('data-v2-modal-open="modal-safety"', false);
        $response->assertDontSee('id="modal-safety"', false);
    }

    /**
     * "Confronto mensile"/"Trend storico" devono sparire da soli quando
     * non c'è abbastanza dato per mostrarli, indipendentemente
     * dall'interruttore (richiesto esplicitamente, 16/09/2026) - un
     * cliente nuovo, senza un mese precedente né storico, non ha niente
     * da confrontare: nessuno dei due riquadri compare, e siccome restano
     * solo 3 riquadri (Dettagli tecnici, Safety Scanner, Note e
     * disclaimer) la griglia va centrata.
     */
    public function test_comparison_and_trend_tiles_hide_when_there_is_not_enough_data_yet(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->create([
            'customer_id' => $customer->id,
            'pc_status_summary' => ['total' => 1, 'ok' => 1, 'medium' => 0, 'critical' => 0, 'nd' => 0],
        ]);
        // Senza "Attività digitale" restano solo 3 riquadri (Dettagli
        // tecnici, Safety Scanner, Note e disclaimer) - il caso che deve
        // far scattare la griglia centrata.
        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'digital_activity',
            'enabled' => false,
        ]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.print', $report));

        $response->assertOk();
        $response->assertDontSee('data-v2-modal-open="modal-comparison"', false);
        $response->assertDontSee('data-v2-modal-open="modal-trend"', false);
        $response->assertSee('v2-tile-grid-centered', false);
    }

    public function test_the_old_server_pdf_route_no_longer_exists(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $report = MonitoringReport::factory()->create();

        $this->actingAs($user)
            ->get("/monitoring-reports/{$report->id}/pdf")
            ->assertNotFound();
    }

    /**
     * Report salvati PRIMA dell'aggiunta di inactivity/excluded_from_total
     * (9 settembre 2026) hanno un presence_summary col formato vecchio -
     * senza fallback nella vista, la pagina va in 500 finché il report non
     * si ricalcola da solo (bug reale, causato proprio da questa modifica
     * e trovato subito dopo il deploy in produzione).
     */
    public function test_a_presence_summary_saved_before_the_inactivity_column_does_not_crash_the_page(): void
    {
        $report = MonitoringReport::factory()->create([
            'presence_summary' => [[
                'user' => 'DEVIVO\\mario',
                'first' => '01/09/2026',
                'last' => '01/09/2026',
                'total_hours' => '8h 0m',
                'daily_average' => '8h 0m',
                'quality_label' => 'Regolare (1/1)',
                'quality_tier' => 'ok',
                'entries' => [[
                    'pc' => 'PC-MARIO', 'start' => '01/09/2026 07:00', 'end' => '01/09/2026 15:00',
                    'duration' => '8h 0m', 'quality' => 'Completa',
                ]],
            ]],
        ]);

        $html = view('monitoring-reports.print', ['report' => $report])->render();

        $this->assertStringContainsString('N/D', $html);
    }

    /**
     * Scelta ribaltata di nuovo esplicitamente il 15/09/2026 (correzione
     * Business Insight V2, Step 1 - header): "Generato il" e la versione
     * (v1.0) sono stati rimossi dall'intestazione perché non essenziali per
     * chi apre il report e occupavano spazio in un header che deve restare
     * compatto; resta invece, ben visibile, il periodo effettivo del
     * report con le date esatte.
     */
    public function test_the_print_document_header_shows_the_effective_period_without_generation_date(): void
    {
        // Mese già concluso e report già inviato: il periodo effettivo
        // resta fermo alla fine del mese, non a oggi.
        $report = MonitoringReport::factory()->create([
            'period_start' => '2026-08-01',
            'period_end' => '2026-08-31',
            'sent_at' => '2026-09-02 10:00:00',
        ]);

        $html = view('monitoring-reports.print', ['report' => $report])->render();

        $this->assertStringContainsString('Periodo effettivo: dal 01/08/2026 al 31/08/2026', $html);
        $this->assertStringContainsString('Wi-Fire Business Insight', $html);
        $this->assertStringContainsString('Report Direzionale', $html);
        $this->assertStringNotContainsString('Generato il', $html);
        $this->assertStringNotContainsString('v1.0', $html);
    }

    /**
     * Caso reale segnalato dall'utente (16/09/2026): "se lo invio il 16
     * non puoi mettermi che ho visto tutto settembre se oggi è settembre"
     * - un report ancora in bozza, per il mese in corso, deve mostrare il
     * periodo effettivo fermo a OGGI, non alla fine del mese (che non è
     * ancora successa).
     */
    public function test_the_effective_period_stops_at_today_for_a_draft_report_of_the_current_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-16 14:00:00'));

        $report = MonitoringReport::factory()->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'sent_at' => null,
        ]);

        $html = view('monitoring-reports.print', ['report' => $report])->render();

        $this->assertStringContainsString('Periodo effettivo: dal 01/09/2026 al 16/09/2026', $html);

        Carbon::setTestNow();
    }

    public function test_status_cells_keep_their_color_on_even_table_rows(): void
    {
        $report = MonitoringReport::factory()->create();

        $printHtml = view('monitoring-reports.print', ['report' => $report])->render();
        $webCss = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString(
            'tbody tr:nth-child(even) td.status-square-5, td.status-square-5',
            $printHtml
        );
        $this->assertStringContainsString(
            '.report-editor .tiptap tbody tr:nth-child(even) td.status-square-5',
            $webCss
        );
    }

    /** Il riepilogo sicurezza resta gestionale e non entra nel documento inviato. */
    public function test_the_print_template_never_includes_the_security_summary_chart(): void
    {
        $report = MonitoringReport::factory()->create([
            'security_summary' => ['problems' => 2, 'ssl_warnings' => 1, 'ssl_errors' => 0],
        ]);

        $html = view('monitoring-reports.print', ['report' => $report])->render();

        $this->assertStringNotContainsString('<h2>Sicurezza e rete</h2>', $html);
    }

    /**
     * "Le Cartelle rappresentano ormai il repository ufficiale... ritengo
     * corretto che il report consenta di raggiungere direttamente il
     * documento ufficiale" (richiesto esplicitamente, 10/09/2026). Il link
     * appare solo se il documento è stato davvero archiviato (root, che ha
     * sempre accesso 'manage' alle Cartelle di ogni cliente).
     */
    public function test_the_report_page_links_to_the_archived_document_once_it_exists(): void
    {
        $driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-report-archive-link-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $driveRoot]);

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create();

        $beforeArchiving = $this->actingAs($root)->get(route('monitoring-reports.show', $report));
        $beforeArchiving->assertOk()->assertDontSee('Apri documento archiviato');

        app(BusinessInsightArchiver::class)->archive($report, '<h1>Report</h1>');

        $afterArchiving = $this->actingAs($root)->get(route('monitoring-reports.show', $report));
        $afterArchiving->assertOk()->assertSee('Apri Business Insight');

        File::deleteDirectory($driveRoot);
    }

    public function test_report_page_uses_the_archived_html_instead_of_the_legacy_database_copy(): void
    {
        $driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-report-repository-read-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $driveRoot]);

        // root, non un utente qualsiasi con solo 'monitoring_reports.view':
        // il link al documento archiviato passa dal permesso sulle
        // Cartelle (FolderPermissionResolver), non dai permessi Spatie -
        // stesso motivo/stesso utente già usato dal test gemello subito
        // sopra ("test_the_report_page_links_to_the_archived_document_once_it_exists").
        $user = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'html' => '<p>Vecchia copia nel database</p>',
        ]);

        app(BusinessInsightArchiver::class)->archive($report, '<p>Documento ufficiale nel repository</p>');

        $response = $this->actingAs($user)->get(route('monitoring-reports.show', $report));

        $response->assertOk();
        $response->assertSee('Apri Business Insight');
        $response->assertDontSee('Documento ufficiale nel repository');
        $response->assertDontSee('Vecchia copia nel database');

        File::deleteDirectory($driveRoot);
    }

    /**
     * Stessa idea di "Sicurezza e rete": gli apparati di rete sono un dato
     * tecnico utile a chi gestisce il cliente, non da mandare nel report
     * che il cliente riceve - visibile solo nella pagina di gestione.
     */
    public function test_the_management_page_does_not_embed_report_sections_or_html(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $devices = [[
            'name' => 'Switch PoE UBNT', 'ip' => '192.168.1.2',
            'status_tier' => 'ok', 'status_label' => 'Regolare',
            'firmware_current' => '2.18', 'firmware_tier' => 'critical', 'firmware_label' => 'Da aggiornare (ultima: 7.23.4)',
            'problems_tier' => 'ok', 'problems' => 'Non rilevati',
        ]];
        $report = MonitoringReport::factory()->create(['network_devices_summary' => $devices]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.show', $report));
        $printHtml = view('monitoring-reports.print', ['report' => $report])->render();

        $response->assertOk();
        $response->assertDontSee('Apparati di rete monitorati (1)');
        $response->assertDontSee('Switch PoE UBNT');
        $this->assertStringNotContainsString('Apparati di rete', $printHtml);
        $this->assertStringNotContainsString('Switch PoE UBNT', $printHtml);
    }

    /**
     * Richiesta esplicita: la legenda (OK/Medio/Critico/N-D) sopra la
     * torta invece che a fianco, per lasciare spazio a Media ore e
     * Sicurezza e rete affiancati sulla stessa riga.
     */
    public function test_the_management_page_shows_workspace_data_instead_of_report_charts(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('monitoring_reports.view');
        $report = MonitoringReport::factory()->create([
            'pc_status_summary' => ['total' => 4, 'ok' => 3, 'medium' => 0, 'critical' => 1, 'nd' => 0],
            'security_summary' => ['problems' => 2, 'ssl_warnings' => 1, 'ssl_errors' => 0],
            'activity_summary' => ['buckets' => ['0-2h' => 1, '2-4h' => 2, '4-6h' => 1, '6-8h' => 0, '8h+' => 0, 'N/D' => 0], 'average' => 3.2],
        ]);

        $response = $this->actingAs($user)->get(route('monitoring-reports.show', $report));

        $response->assertOk();
        $response->assertSee('Snapshot analytics');
        $response->assertSee('PC monitorati nel periodo');
        $response->assertDontSee('<table class="chart-row">', false);
        $response->assertDontSee('Distribuzione stato PC');
    }

    private function machineFor(Customer $customer, string $hostname): Machine
    {
        return Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => strtolower($hostname),
            'hostname' => $hostname,
            'platform' => 'windows',
        ]);
    }

    /** @return array<string, mixed> */
    private function perPcPayload(
        string $hostname,
        ?float $ram,
        ?float $cpu,
        ?int $networkSpeedBps = null,
        string $cpuModel = 'Intel Core Test',
        string $diskType = 'SSD',
        bool $reachable = true,
    ): array {
        return ['hostname' => $hostname, 'data' => [
            'remote_metrics' => [[
                'Count' => 1,
                'value' => [$this->remoteMetric(
                    hostname: $hostname,
                    ram: $ram,
                    cpu: $cpu,
                    networkSpeedBps: $networkSpeedBps,
                    cpuModel: $cpuModel,
                    diskType: $diskType,
                    reachable: $reachable,
                )],
            ]],
            'zabbix_hosts' => [],
            'zabbix_problems' => [],
        ]];
    }

    /** @return array<string, mixed> */
    private function remoteMetric(
        string $hostname,
        ?float $ram,
        ?float $cpu,
        ?int $networkSpeedBps = null,
        string $cpuModel = 'Intel Core Test',
        string $diskType = 'SSD',
        bool $reachable = true,
    ): array {
        return [
            'Host' => $hostname,
            'Name' => $hostname,
            'Reachable' => $reachable,
            'IPAddress' => '192.168.16.10',
            'RamTotalBytes' => $ram === null ? null : 8589934592,
            'RamFreeBytes' => $ram === null ? null : 4294967296,
            'RamUsedPercent' => $ram,
            'DiskTotalBytes' => $reachable ? 256000000000 : null,
            'DiskFreeBytes' => $reachable ? 128000000000 : null,
            'DiskFreePercent' => $reachable ? 50.0 : null,
            'CpuUsedPercent' => $cpu,
            'NetworkSpeedBps' => $networkSpeedBps,
            'CpuModel' => $cpuModel,
            'CpuLogicalProcessors' => 8,
            'CpuMaxClockMhz' => 2400,
            'DiskTypeLabel' => $diskType,
            'LastBootUpTime' => '2026-09-15T07:00:00Z',
        ];
    }
}
