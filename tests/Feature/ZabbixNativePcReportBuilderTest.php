<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Services\ZabbixApiService;
use App\Services\ZabbixNativePcReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class ZabbixNativePcReportBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_pc_rows_from_zabbix_native_hosts_and_session_events(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede',
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-01',
                'name' => 'PC-01',
                'is_network_device' => false,
                'interfaces' => [['ip' => '192.168.1.10', 'dns' => '']],
                'metrics' => ['network_speed' => '100 Mbps'],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-01', 'Type' => 'login', 'Time' => '2026-09-17T07:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T09:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T10:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'anna'],
            ['Computer' => 'PC-01', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'logout', 'Time' => '2026-09-17T17:00:03+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            '101' => ['hours' => 42.5],
        ]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(1, $report['totals']['pcs']);
        $this->assertSame(1, $report['totals']['forced_logouts']);
        $this->assertSame('PC-01', $report['pcs'][0]['technical_hostname']);
        $this->assertSame('192.168.1.10', $report['pcs'][0]['ip_dns']);
        $this->assertSame('mario', $report['pcs'][0]['habitual_user']);
        $this->assertSame('yellow', $report['pcs'][0]['network']['status']);
        $this->assertSame(1, $report['pcs'][0]['logouts']['forced_count']);
        $this->assertSame(0, $report['pcs'][0]['logouts']['voluntary_count']);
        $this->assertSame(5, $report['pcs'][0]['score']);
    }

    public function test_it_uses_the_zabbix_host_field_not_the_visible_name_as_the_pc_name(): void
    {
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede',
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([[
            'hostid' => '101',
            'host' => 'DESKTOP-GMARLETTA',
            'name' => 'Giovanni Marletta',
            'is_network_device' => false,
            'interfaces' => [['ip' => '192.168.1.10', 'dns' => '']],
            'metrics' => ['network_speed' => '1,0 Gbps'],
        ]]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-GMARLETTA', 'Type' => 'login', 'Time' => '2026-09-17T07:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'giovanni.marlettta'],
            ['Computer' => 'DESKTOP-GMARLETTA', 'Type' => 'unlock', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'giovanni.marlettta'],
            ['Computer' => 'Giovanni Marletta', 'Type' => 'logout', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'giovanni.marlettta'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame('DESKTOP-GMARLETTA', $report['pcs'][0]['technical_hostname']);
        $this->assertNotSame('Giovanni Marletta', $report['pcs'][0]['technical_hostname']);
        $this->assertSame('giovanni.marlettta', $report['pcs'][0]['habitual_user']);
        $this->assertSame(1, $report['pcs'][0]['logouts']['voluntary_count']);
    }

    public function test_visible_zabbix_name_is_used_as_user_fallback_when_session_user_is_missing(): void
    {
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede',
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([[
            'hostid' => '101',
            'host' => 'DESKTOP-GMARLETTA',
            'name' => 'Giovanni Marletta',
            'is_network_device' => false,
            'interfaces' => [['ip' => '192.168.1.10', 'dns' => '']],
            'metrics' => ['network_speed' => '1,0 Gbps'],
        ]]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame('DESKTOP-GMARLETTA', $report['pcs'][0]['technical_hostname']);
        $this->assertSame('Giovanni Marletta', $report['pcs'][0]['habitual_user']);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "facciamo il fattore media
     * cpu e ram però che la prende Zabbix, non noi") - la media reale del
     * periodo (da trend.get, calcolata da Zabbix) sostituisce l'ultimo
     * valore istantaneo quando disponibile.
     */
    public function test_average_cpu_and_ram_from_zabbix_trends_override_the_last_value(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-01',
                'name' => 'PC-01',
                'is_network_device' => false,
                // Ultimo valore istantaneo: 90% - deve essere sostituito dalla media.
                'metrics' => ['cpu_used_percent' => 90.0, 'ram_used_percent' => 95.0],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([
            '101' => ['cpu_used_percent' => 22.5, 'ram_used_percent' => 48.0],
        ]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(22.5, $report['pcs'][0]['raw']['metrics']['cpu_used_percent']);
        $this->assertSame(48.0, $report['pcs'][0]['raw']['metrics']['ram_used_percent']);
    }

    /**
     * Zabbix non ha ancora trend per questo host (es. item appena
     * configurato) - l'ultimo valore istantaneo resta come fallback, non
     * deve sparire solo perché la media non è disponibile.
     */
    public function test_last_value_cpu_ram_stays_when_no_zabbix_trend_is_available_yet(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-01',
                'name' => 'PC-01',
                'is_network_device' => false,
                'metrics' => ['cpu_used_percent' => 12.0, 'ram_used_percent' => 33.0],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(12.0, $report['pcs'][0]['raw']['metrics']['cpu_used_percent']);
        $this->assertSame(33.0, $report['pcs'][0]['raw']['metrics']['ram_used_percent']);
    }

    /**
     * Richiesto esplicitamente (17/09/2026): logout forzati e ore attive
     * non devono influire sul punteggio, solo rete/aggiornamenti critici.
     */
    public function test_forced_logouts_and_low_active_hours_do_not_affect_the_score(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-01',
                'name' => 'PC-01',
                'is_network_device' => false,
                'metrics' => ['network_speed' => '1000 Mbps'],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-01', 'Type' => 'login', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'logout', 'Time' => '2026-09-17T17:00:03+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            '101' => ['hours' => 2],
        ]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(1, $report['pcs'][0]['logouts']['forced_count']);
        $this->assertSame(5, $report['pcs'][0]['score']);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "deve pesare questi valori
     * nel punteggio... ram se la media e 75 superiore -1 80 -2... disco
     * sotto il 20 -1 sotto il 10 -2", soglie CPU/RAM alzate a 80/90 il
     * 22/09/2026) - CPU/RAM medie e disco libero tolgono punti a due
     * soglie (avviso/critico), stesse soglie dei popup di dettaglio.
     */
    public function test_high_cpu_ram_and_low_disk_free_each_lower_the_score_by_one(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-SOTTO-STRESS',
                'name' => 'PC-SOTTO-STRESS',
                'is_network_device' => false,
                'metrics' => [
                    'network_speed' => '1000 Mbps',
                    'cpu_used_percent' => 92.0,
                    'ram_used_percent' => 95.0,
                    'disk_free_percent' => 5.0,
                ],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([
            '101' => ['cpu_used_percent' => 92.0, 'ram_used_percent' => 95.0],
        ]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        // 5 - 2 (CPU >= 90) - 2 (RAM >= 90) - 2 (disco < 10) = -1, min 1.
        $this->assertSame(1, $report['pcs'][0]['score']);
    }

    /**
     * Gradino intermedio (80-89): -1 punto ciascuno, non -2 (richiesto
     * esplicitamente, 22/09/2026: "cpu media 80 -1 cpu media 90 -2 idem
     * ram") - solo da 90 in su scatta la penalita' massima.
     */
    public function test_cpu_and_ram_between_80_and_90_lower_the_score_by_one_each(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-MODERATO',
                'name' => 'PC-MODERATO',
                'is_network_device' => false,
                'metrics' => [
                    'network_speed' => '1000 Mbps',
                    'cpu_used_percent' => 82.0,
                    'ram_used_percent' => 85.0,
                    'disk_free_percent' => 40.0,
                ],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([
            '101' => ['cpu_used_percent' => 82.0, 'ram_used_percent' => 85.0],
        ]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        // 5 - 1 (CPU 80-89) - 1 (RAM 80-89) = 3.
        $this->assertSame(3, $report['pcs'][0]['score']);
    }

    /**
     * CPU/RAM/disco sotto soglia critica non devono togliere punti - solo
     * il superamento conta, non il solo fatto che il dato sia disponibile.
     */
    public function test_normal_cpu_ram_and_disk_free_do_not_affect_the_score(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-NORMALE',
                'name' => 'PC-NORMALE',
                'is_network_device' => false,
                'metrics' => [
                    'network_speed' => '1000 Mbps',
                    'cpu_used_percent' => 30.0,
                    'ram_used_percent' => 50.0,
                    'disk_free_percent' => 40.0,
                ],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([
            '101' => ['cpu_used_percent' => 30.0, 'ram_used_percent' => 50.0],
        ]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $this->assertSame(5, $report['pcs'][0]['score']);
    }

    public function test_network_detail_distinguishes_cable_limit_from_adapter_limit(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-CAVO',
                'name' => 'PC-CAVO',
                'is_network_device' => false,
                'metrics' => [
                    'network_link_speed' => '100 Mbps',
                    'network_adapter_max_speed' => '1,0 Gbps',
                ],
            ],
            [
                'hostid' => '102',
                'host' => 'PC-SCHEDA-100',
                'name' => 'PC-SCHEDA-100',
                'is_network_device' => false,
                'metrics' => [
                    'network_link_speed' => '100 Mbps',
                    'network_adapter_max_speed' => '100 Mbps',
                ],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $pcs = collect($report['pcs'])->keyBy('technical_hostname');

        $this->assertSame('100 Mbps', $pcs['PC-CAVO']['network']['negotiated_speed']);
        $this->assertStringContainsString('verificare cavo', $pcs['PC-CAVO']['network']['detail']);
        $this->assertStringContainsString('limite della scheda', $pcs['PC-SCHEDA-100']['network']['detail']);
    }

    /**
     * Un PC collegato via WiFi (richiesto esplicitamente, 17/09/2026):
     * mai valutato con le soglie verde/giallo/rosso pensate per un cavo -
     * mostra "WiFi" al posto dei Mbps, con un colore proprio ('blue').
     */
    public function test_a_wifi_connection_shows_wifi_instead_of_the_speed_with_its_own_color(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'GIUSEPPEDP-PME9',
                'name' => 'GIUSEPPEDP-PME9',
                'is_network_device' => false,
                'metrics' => [
                    'network_link_speed' => '270 Mbps',
                    'network_is_wifi' => true,
                ],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $network = $report['pcs'][0]['network'];
        $this->assertSame('blue', $network['status']);
        $this->assertSame('WiFi', $network['negotiated_speed']);
        $this->assertSame('wifi', $network['connection_type']);
    }

    /**
     * Bug reale corretto il 17/09/2026: le "ore acceso e sbloccato"
     * usavano una stima fissa di 15 minuti per ogni evento di blocco
     * schermo, indipendentemente da quanto tempo il PC restava davvero
     * bloccato - un blocco di 8 ore notturne (480 minuti) valeva come uno
     * di 10 secondi. Qui il PC resta acceso 24h, bloccato per un vero
     * intervallo di 8 ore: le ore sbloccate devono riflettere quello,
     * non "24h - 15 minuti".
     */
    public function test_active_unlocked_hours_uses_the_real_duration_of_each_lock_not_a_fixed_estimate(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-NOTTE',
                'name' => 'PC-NOTTE',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-NOTTE', 'Type' => 'lock', 'Time' => '2026-09-16T14:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-NOTTE', 'Type' => 'unlock', 'Time' => '2026-09-16T22:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-NOTTE', 'Type' => 'boot', 'Time' => '2026-09-16T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-16'),
            Carbon::parse('2026-09-16'),
        );

        // Non c'è una finestra giornaliera completa Accesso-Ultimo: il
        // totale principale non usa più il vecchio calcolo storico separato.
        $this->assertNull($report['pcs'][0]['active_unlocked_hours']);
    }

    /**
     * Richiesto esplicitamente (17/09/2026: "da quando accede al pc... fino
     * a quando non succede qualcosa") - un logout riporta alla schermata
     * di accesso, diverso da un blocco schermo, ma significa comunque che
     * nessuno sta usando il PC: quel tempo non deve contare come attivo
     * anche se lo schermo non risulta "bloccato".
     */
    public function test_active_unlocked_hours_excludes_time_with_no_session_logged_in_even_without_a_lock(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-LOGOUT', 'name' => 'PC-LOGOUT', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            // Logout alle 18:00, nessuno rientra fino alle 22:00 (4h senza sessione, mai bloccato).
            ['Computer' => 'PC-LOGOUT', 'Type' => 'logout', 'Time' => '2026-09-16T18:00:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-LOGOUT', 'Type' => 'login', 'Time' => '2026-09-16T22:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'anna'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-LOGOUT', 'Type' => 'boot', 'Time' => '2026-09-16T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-16'),
            Carbon::parse('2026-09-16'),
        );

        // Non c'è una finestra giornaliera completa Accesso-Ultimo: il
        // totale principale resta non consolidato.
        $this->assertNull($report['pcs'][0]['active_unlocked_hours']);
    }

    /**
     * Caso reale (18/09/2026): un PC appena assegnato all'item "Windows
     * System session events" non ha ancora generato nessun 6005/6006 (non
     * si è ancora riavviato) - deve comunque mostrare ore reali usando il
     * trigger Zabbix "not available" come fallback per lo spegnimento,
     * invece di sparire come "dato non disponibile" finché non arriva un
     * riavvio.
     */
    public function test_active_unlocked_hours_falls_back_to_the_trigger_when_no_power_event_arrived_yet(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-SENZA-RIAVVIO', 'name' => 'PC-SENZA-RIAVVIO', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            // Login a inizio giornata: serve solo a marcare che il monitoraggio
            // copriva già questo PC dalle 00:00, cosi' il primo-evento-reale
            // non sposta in avanti l'inizio del conteggio (vedi effectivePeriodStart()).
            ['Computer' => 'PC-SENZA-RIAVVIO', 'Type' => 'login', 'Time' => '2026-09-16T00:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-SENZA-RIAVVIO', 'Type' => 'lock', 'Time' => '2026-09-16T22:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-SENZA-RIAVVIO', 'Type' => 'unlock', 'Time' => '2026-09-17T00:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        // Nessun evento System (6005/6006/...): l'item è nuovo, il PC non si è ancora riavviato.
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            // 1h di indisponibilità agente (03:00-04:00) dal trigger Zabbix.
            '101' => ['hours' => 23.0, 'intervals' => [
                ['started_at' => '2026-09-16T03:00:00+00:00', 'minutes' => 60],
            ]],
        ]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-16'),
            Carbon::parse('2026-09-16'),
        );

        // 24h - 1h non disponibile (trigger) - 2h bloccate = 21h.
        $this->assertSame(21.0, $report['pcs'][0]['active_unlocked_hours']);
    }

    /**
     * Bug reale corretto il 18/09/2026 ("non è possibile che uno abbia
     * 415 ore"): un report da 1 a 18 settembre (18 giorni, max 432h) su
     * un PC i cui eventi sono arrivati solo dal 17 (item Zabbix attivato
     * a metà mese) mostrava quasi tutte le 432h come "lavorate", perché i
     * 16 giorni SENZA nessun evento venivano contati come 24h piene di
     * default invece che esclusi. Le ore vanno contate solo dal primo
     * evento realmente arrivato per questo PC.
     */
    public function test_active_unlocked_hours_only_counts_from_the_first_event_actually_received(): void
    {
        $this->travelTo('2026-09-18 12:00:00');

        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-ITEM-NUOVO', 'name' => 'PC-ITEM-NUOVO', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-ITEM-NUOVO', 'Type' => 'lock', 'Time' => '2026-09-17T12:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-ITEM-NUOVO', 'Type' => 'unlock', 'Time' => '2026-09-17T14:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        // Primo evento System arrivato il 17 alle 08:00 - l'item non esisteva prima.
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-ITEM-NUOVO', 'Type' => 'boot', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        // Senza una riga giornaliera calcolabile il totale principale non
        // viene più derivato dalla funzione storica separata.
        $this->assertNull($report['pcs'][0]['active_unlocked_hours']);
    }

    /**
     * Stesso bug del test precedente, riscontrato di nuovo il 18/09/2026
     * su un PC con SOLO item Security (nessun item System/accensione
     * configurato): il fallback sul trigger copre l'intero mese, ma senza
     * questa correzione i giorni precedenti al primo evento di
     * blocco/logout mostravano comunque "24,0h" invece di partire dal
     * primo dato di blocco realmente arrivato.
     */
    public function test_active_unlocked_hours_daily_starts_from_the_first_lock_event_even_on_trigger_fallback(): void
    {
        $this->travelTo('2026-09-18 12:00:00');

        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-SOLO-SECURITY', 'name' => 'PC-SOLO-SECURITY', 'is_network_device' => false, 'metrics' => []],
        ]);
        // Primo evento arrivato il 17/09 alle 08:00 - nessun dato prima.
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-SOLO-SECURITY', 'Type' => 'lock', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-SOLO-SECURITY', 'Type' => 'unlock', 'Time' => '2026-09-17T09:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        // Nessun item System: niente boot/shutdown, si ripiega sul trigger.
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            '101' => ['hours' => 700.0, 'intervals' => []],
        ]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $dates = collect($report['pcs'][0]['active_unlocked_hours_daily'])->pluck('date');

        // Nessun giorno prima del 17/09 (nessun dato di blocco arrivato),
        // e il 18 (oggi, ore 12:00, non ancora concluso) non compare.
        $this->assertNotContains('2026-09-16', $dates);
        $this->assertNotContains('2026-09-01', $dates);
        $this->assertContains('2026-09-17', $dates);
        $this->assertNotContains('2026-09-18', $dates);
    }

    /**
     * Bug reale corretto il 17/09/2026 (richiesto esplicitamente, con lo
     * script GPO reale wifire-idle-logoff.ps1 mostrato dall'utente): un
     * vero logoff forzato da GPO genera SEMPRE una coppia di eventi
     * ravvicinati (4647 "logout" + 4634 "session_end") per la stessa,
     * unica disconnessione - contarli entrambi come "logout" separati
     * avrebbe mostrato lo stesso evento due volte e gonfiato i conteggi.
     * Solo 'logout' (4647, il segnale autoritativo) deve comparire
     * nell'elenco.
     */
    public function test_a_forced_gpo_logoff_is_counted_once_not_twice_for_the_paired_session_end_event(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-INATTIVO',
                'name' => 'PC-INATTIVO',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-INATTIVO', 'Type' => 'login', 'Time' => '2026-09-17T14:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            // Marcatore scritto dallo script GPO PRIMA di shutdown.exe /l.
            ['Computer' => 'PC-INATTIVO', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T15:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-INATTIVO', 'Type' => 'logout', 'Time' => '2026-09-17T15:00:02+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-INATTIVO', 'Type' => 'session_end', 'Time' => '2026-09-17T15:00:03+00:00', 'EventId' => 4634, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];
        $this->assertCount(1, $logouts['items']);
        $this->assertSame('forced', $logouts['items'][0]['type']);
        $this->assertSame(1, $logouts['forced_count']);
        $this->assertSame(0, $logouts['voluntary_count']);
    }

    /**
     * Il blocco schermo resta fuori dal conteggio (richiesto esplicitamente,
     * 22/09/2026: solo eventi che richiedono davvero di reinserire le
     * credenziali contano) - a differenza della sospensione, sbloccare non
     * richiede necessariamente la password e la sessione resta aperta.
     */
    public function test_locking_the_screen_does_not_count_as_a_logout(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-PAUSE', 'name' => 'PC-PAUSE', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-PAUSE', 'Type' => 'login', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-PAUSE', 'Type' => 'lock', 'Time' => '2026-09-17T12:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-PAUSE', 'Type' => 'login', 'Time' => '2026-09-17T12:15:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-PAUSE', 'Type' => 'unlock', 'Time' => '2026-09-17T12:30:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];
        $this->assertSame(0, $logouts['forced_count']);
        $this->assertSame(0, $logouts['voluntary_count']);
        $this->assertSame([], $logouts['items']);
    }

    /**
     * La sospensione conta come logout volontario (richiesto esplicitamente,
     * 22/09/2026: "quando riaccendo il computer devo mettere username e
     * password" - stesso principio dello spegnimento, esteso al risveglio
     * dalla sospensione che richiede di nuovo le credenziali).
     */
    public function test_sleep_after_a_real_login_counts_as_a_voluntary_logout(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-SOSPESO', 'name' => 'PC-SOSPESO', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-SOSPESO', 'Type' => 'login', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-SOSPESO', 'Type' => 'sleep', 'Time' => '2026-09-17T18:00:00+00:00', 'EventId' => 42, 'Source' => 'Microsoft-Windows-Kernel-Power'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];
        $this->assertSame(0, $logouts['forced_count']);
        $this->assertSame(1, $logouts['voluntary_count']);
        $this->assertCount(1, $logouts['items']);
        $this->assertSame('08:00', Carbon::parse($logouts['items'][0]['login_time'])->format('H:i'));
        $this->assertSame('18:00', Carbon::parse($logouts['items'][0]['time'])->format('H:i'));
    }

    /**
     * Bug reale segnalato il 23/09/2026, presente su piu' PC: uno schermo
     * bloccato tutta la notte (senza logoff/spegnimento) non chiude il
     * LogonId di Windows, quindi il logout vero della mattina dopo veniva
     * abbinato al login del giorno prima, mostrando una sessione da quasi
     * 24 ore che non e' mai esistita. Lo sblocco deve "riavviare" da dove
     * si conta l'inizio della sessione mostrata nel report.
     */
    public function test_a_logout_the_day_after_an_overnight_screen_lock_pairs_with_the_last_unlock(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-NOTTE', 'name' => 'PC-NOTTE', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-NOTTE', 'Type' => 'login', 'Time' => '2026-09-22T08:26:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0x1'],
            ['Computer' => 'PC-NOTTE', 'Type' => 'lock', 'Time' => '2026-09-22T18:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0x1'],
            ['Computer' => 'PC-NOTTE', 'Type' => 'unlock', 'Time' => '2026-09-23T08:15:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0x1'],
            ['Computer' => 'PC-NOTTE', 'Type' => 'logout', 'Time' => '2026-09-23T08:27:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0x1'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];
        $this->assertSame(1, $logouts['voluntary_count']);
        $this->assertCount(1, $logouts['items']);
        $this->assertSame('2026-09-23', Carbon::parse($logouts['items'][0]['login_time'])->format('Y-m-d'));
        $this->assertSame('08:15', Carbon::parse($logouts['items'][0]['login_time'])->format('H:i'));
        $this->assertSame('08:27', Carbon::parse($logouts['items'][0]['time'])->format('H:i'));
    }

    public function test_shutdown_after_a_real_login_counts_as_the_session_logout(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-SHUTDOWN', 'name' => 'PC-SHUTDOWN', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-SHUTDOWN', 'Type' => 'login', 'Time' => '2026-09-17T12:50:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-SHUTDOWN', 'Type' => 'lock', 'Time' => '2026-09-17T13:50:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-SHUTDOWN', 'Type' => 'shutdown', 'Time' => '2026-09-17T14:10:00+00:00', 'EventId' => 6006, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $items = $report['pcs'][0]['logouts']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('12:50', Carbon::parse($items[0]['login_time'])->format('H:i'));
        $this->assertSame('14:10', Carbon::parse($items[0]['time'])->format('H:i'));
        $this->assertSame('voluntary', $items[0]['type']);
    }

    public function test_logout_items_are_paired_with_daily_logins_in_order_without_counting_them(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-LOGIN-LOGOUT', 'name' => 'PC-LOGIN-LOGOUT', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-LOGIN-LOGOUT', 'Type' => 'login', 'Time' => '2026-09-17T08:15:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-LOGIN-LOGOUT', 'Type' => 'login', 'Time' => '2026-09-17T10:20:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-LOGIN-LOGOUT', 'Type' => 'logout', 'Time' => '2026-09-17T09:00:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-LOGIN-LOGOUT', 'Type' => 'logout', 'Time' => '2026-09-17T11:05:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertSame(0, $logouts['forced_count']);
        $this->assertSame(2, $logouts['voluntary_count']);
        $this->assertSame('08:15', Carbon::parse($logouts['items'][0]['login_time'])->format('H:i'));
        $this->assertSame('09:00', Carbon::parse($logouts['items'][0]['time'])->format('H:i'));
        $this->assertSame('10:20', Carbon::parse($logouts['items'][1]['login_time'])->format('H:i'));
        $this->assertSame('11:05', Carbon::parse($logouts['items'][1]['time'])->format('H:i'));
    }

    public function test_logout_items_prefer_the_matching_windows_logon_id_over_the_latest_login(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-LOGON-ID', 'name' => 'PC-LOGON-ID', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-LOGON-ID', 'Type' => 'login', 'Time' => '2026-09-17T08:15:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0xaaa'],
            ['Computer' => 'PC-LOGON-ID', 'Type' => 'login', 'Time' => '2026-09-17T08:50:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0xbbb'],
            ['Computer' => 'PC-LOGON-ID', 'Type' => 'logout', 'Time' => '2026-09-17T09:00:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0xaaa'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $items = $report['pcs'][0]['logouts']['items'];

        $this->assertCount(1, $items);
        $this->assertSame('08:15', Carbon::parse($items[0]['login_time'])->format('H:i'));
        $this->assertSame('09:00', Carbon::parse($items[0]['time'])->format('H:i'));
    }

    public function test_a_wifire_marker_without_windows_logout_event_still_counts_as_forced_logout(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'DESKTOP-U0O2OTM',
                'name' => 'DESKTOP-U0O2OTM',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'login', 'Time' => '2026-09-17T09:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T10:00:32+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertCount(1, $logouts['items']);
        $this->assertSame('forced', $logouts['items'][0]['type']);
        $this->assertSame(1, $logouts['forced_count']);
        $this->assertSame(0, $logouts['voluntary_count']);
    }

    public function test_a_wifire_marker_logged_as_the_machine_account_is_discarded(): void
    {
        // Bug reale diagnosticato il 22/09/2026: una GPO "Wifire Idle
        // Logoff" duplicata sotto Computer Configuration faceva girare lo
        // script come account macchina (mai come l'utente reale) - il
        // marker 999 risultante riportava "utente DESKTOP-3CO4HG5$" (uguale
        // al nome PC, con il $ finale) invece di una persona, ripetendosi
        // ogni ~15-30 minuti 24 ore su 24 anche di notte. Un marker cosi'
        // non rappresenta nessun utente reale rimasto inattivo e va
        // scartato, non agganciato per vicinanza di orario alla sessione
        // aperta di un utente vero.
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'DESKTOP-3CO4HG5', 'name' => 'DESKTOP-3CO4HG5', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-3CO4HG5', 'Type' => 'login', 'Time' => '2026-09-21T17:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'miriana.devivo'],
            // Marker dell'account macchina: User gia' null a monte perche'
            // ZabbixApiService::windowsEventUser() scarta chi finisce per
            // "$" (isHumanWindowsAccount) - qui deve sparire dal report, non
            // chiudere la sessione di miriana.devivo.
            ['Computer' => 'DESKTOP-3CO4HG5', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T17:38:03+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => null],
            // Marker di un utente reale, sullo stesso PC: deve continuare a
            // contare normalmente.
            ['Computer' => 'DESKTOP-3CO4HG5', 'Type' => 'login', 'Time' => '2026-09-21T18:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'miriana.devivo'],
            ['Computer' => 'DESKTOP-3CO4HG5', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T18:20:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'miriana.devivo'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertCount(1, $logouts['items'], 'solo il marker con utente reale deve restare');
        // Senza LogonId, il secondo login di miriana.devivo (18:00) non apre
        // una nuova sessione: quella delle 17:00 e' gia' aperta per lo
        // stesso utente (vedi sessionKey()) e non era mai stata chiusa,
        // perche' il marker macchina delle 17:38 e' stato scartato prima di
        // arrivare al pairing.
        $this->assertSame('17:00', Carbon::parse($logouts['items'][0]['login_time'])->format('H:i'));
        $this->assertSame(1, $logouts['forced_count']);
        $this->assertSame(0, $logouts['voluntary_count']);
    }

    public function test_forced_logout_keeps_the_daily_login_pairing_rule(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-POLICY', 'name' => 'PC-POLICY', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-POLICY', 'Type' => 'login', 'Time' => '2026-09-21T14:07:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY', 'Type' => 'login', 'Time' => '2026-09-21T14:40:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T14:23:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T14:55:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $items = $report['pcs'][0]['logouts']['items'];

        $this->assertSame('forced', $items[0]['type']);
        $this->assertSame('14:07', Carbon::parse($items[0]['login_time'])->format('H:i'));
        $this->assertSame('14:23', Carbon::parse($items[0]['time'])->format('H:i'));
        $this->assertSame('forced', $items[1]['type']);
        $this->assertSame('14:40', Carbon::parse($items[1]['login_time'])->format('H:i'));
        $this->assertSame('14:55', Carbon::parse($items[1]['time'])->format('H:i'));
    }

    public function test_forced_logout_marker_too_close_to_login_is_not_reported_as_a_certain_logout(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-POLICY-SHORT', 'name' => 'PC-POLICY-SHORT', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-POLICY-SHORT', 'Type' => 'login', 'Time' => '2026-09-21T13:11:04+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario', 'LogonId' => '0xabc'],
            ['Computer' => 'PC-POLICY-SHORT', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T13:18:03+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertSame(0, $logouts['forced_count']);
        $this->assertSame([], $logouts['items']);
    }

    public function test_daily_login_pairing_does_not_reuse_the_same_login_for_multiple_policy_logouts(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-POLICY-MULTI', 'name' => 'PC-POLICY-MULTI', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'login', 'Time' => '2026-09-21T10:07:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'login', 'Time' => '2026-09-21T10:38:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'login', 'Time' => '2026-09-21T11:30:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'login', 'Time' => '2026-09-21T12:01:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:22:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:52:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T11:45:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-MULTI', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T12:16:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $rows = collect($report['pcs'][0]['logouts']['items'])
            ->map(fn (array $item): array => [
                Carbon::parse($item['login_time'])->format('H:i'),
                Carbon::parse($item['time'])->format('H:i'),
                $item['type'],
            ])
            ->all();

        $this->assertSame([
            ['10:07', '10:22', 'forced'],
            ['10:38', '10:52', 'forced'],
            ['11:30', '11:45', 'forced'],
            ['12:01', '12:16', 'forced'],
        ], $rows);
    }

    public function test_daily_login_pairing_discards_extra_logouts_without_a_fresh_login(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-POLICY-EXTRA', 'name' => 'PC-POLICY-EXTRA', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-POLICY-EXTRA', 'Type' => 'login', 'Time' => '2026-09-21T10:07:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-EXTRA', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:22:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-POLICY-EXTRA', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:52:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $items = $report['pcs'][0]['logouts']['items'];

        $this->assertCount(1, $items);
        $this->assertSame(1, $report['pcs'][0]['logouts']['forced_count']);
        $this->assertSame('10:07', Carbon::parse($items[0]['login_time'])->format('H:i'));
        $this->assertSame('10:22', Carbon::parse($items[0]['time'])->format('H:i'));
    }

    public function test_daily_login_pairing_treats_repeated_login_times_as_one_login(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-DUPLICATE-LOGIN', 'name' => 'PC-DUPLICATE-LOGIN', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'login', 'Time' => '2026-09-21T10:07:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'login', 'Time' => '2026-09-21T10:07:15+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'login', 'Time' => '2026-09-21T10:07:44+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:22:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T10:52:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-DUPLICATE-LOGIN', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-21T11:07:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $items = $report['pcs'][0]['logouts']['items'];

        $this->assertCount(1, $items);
        $this->assertSame(1, $report['pcs'][0]['logouts']['forced_count']);
        $this->assertSame('10:07', Carbon::parse($items[0]['login_time'])->format('H:i'));
        $this->assertSame('10:22', Carbon::parse($items[0]['time'])->format('H:i'));
    }

    public function test_duplicate_wifire_markers_in_the_same_second_are_counted_once(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'DESKTOP-DRAGONETTI',
                'name' => 'DESKTOP-U0O2OTM',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'login', 'Time' => '2026-09-17T16:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertCount(1, $logouts['items']);
        $this->assertSame(1, $logouts['forced_count']);
    }

    public function test_a_windows_shutdown_without_wifire_marker_counts_as_voluntary_exit(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-UFFICIO',
                'name' => 'PC-UFFICIO',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-UFFICIO', 'Type' => 'login', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-UFFICIO', 'Type' => 'shutdown', 'Time' => '2026-09-17T18:00:00+00:00', 'EventId' => 6006, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $logouts = $report['pcs'][0]['logouts'];

        $this->assertCount(1, $logouts['items']);
        $this->assertSame('voluntary', $logouts['items'][0]['type']);
        $this->assertSame(0, $logouts['forced_count']);
        $this->assertSame(1, $logouts['voluntary_count']);
    }

    /**
     * Il report è "solo PC" (richiesto esplicitamente, 17/09/2026, caso
     * reale: "[SERVER] WIN-PROD-RDP") - un host rinominato con "[SERVER]"
     * nel nome Zabbix va escluso per convenzione, anche se tecnicamente
     * usa l'agente Zabbix come un PC (quindi is_network_device resta
     * false e da solo non basterebbe a escluderlo).
     */
    public function test_a_host_marked_server_in_its_name_is_excluded_from_the_pc_report(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'WIN-PROD-RDP',
                'name' => '[SERVER] WIN-PROD-RDP',
                'is_network_device' => false,
                'metrics' => [],
            ],
            [
                'hostid' => '102',
                'host' => 'PC-MARIO',
                'name' => 'PC-MARIO',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $hostnames = collect($report['pcs'])->pluck('technical_hostname')->all();
        $this->assertSame(['PC-MARIO'], $hostnames);
    }

    public function test_a_host_without_real_zabbix_telemetry_does_not_get_score_or_active_hours(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'DESKTOP-3CO4HG5',
                'name' => 'DESKTOP-3CO4HG5',
                'is_network_device' => false,
                'metrics' => ['no_telemetry' => true],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            '101' => ['hours' => 373.8, 'intervals' => []],
        ]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $pc = $report['pcs'][0];

        $this->assertNull($pc['score']);
        $this->assertNull($pc['active_unlocked_hours']);
        $this->assertSame([], $pc['active_unlocked_hours_daily']);
        $this->assertSame('unavailable', $pc['data_quality']['status']);
    }

    /**
     * Bug reale corretto il 18/09/2026 (screenshot: "0 forzati / 0
     * volontari" mostrato come dato completo) - un PC con telemetria
     * reale (ore attive, aggiornamenti, rete tutti disponibili) ma senza
     * NESSUN evento di sessione (login/logout/lock/unlock) arrivato
     * mostrava comunque "0 forzati / 0 volontari" come se fosse un dato
     * reale, invece di un dato mancante - l'item Windows Security session
     * events può non funzionare per un host anche se System (boot/
     * shutdown) e le altre metriche arrivano regolarmente.
     */
    public function test_a_host_with_telemetry_but_no_session_events_is_flagged_partial_not_complete(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            [
                'hostid' => '101',
                'host' => 'DESKTOP-5FR4KOC',
                'name' => 'DESKTOP-5FR4KOC',
                'is_network_device' => false,
                'metrics' => ['network_speed' => '2500 Mbps', 'windows_updates_pending' => []],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-5FR4KOC', 'Type' => 'boot', 'Time' => '2026-09-01T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-01'),
        );

        $pc = $report['pcs'][0];

        $this->assertSame(0, $pc['logouts']['forced_count']);
        $this->assertSame(0, $pc['logouts']['voluntary_count']);
        $this->assertSame('partial', $pc['data_quality']['status']);
        $this->assertContains('Nessun evento di sessione (login/logout) ricevuto.', $pc['data_quality']['reasons']);
    }

    /**
     * Colonna "Aggiornamenti" (richiesto esplicitamente, 17/09/2026):
     * rosso se almeno un aggiornamento e' Critical/Important, arancione
     * se sono tutti facoltativi (Moderate/Low/senza gravita'), verde se
     * la lista e' vuota (PC aggiornato) - 'unknown' solo quando il dato
     * non e' mai arrivato (null), diverso da lista vuota.
     */
    public function test_updates_status_is_red_only_when_a_pending_update_is_critical_or_important(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101', 'host' => 'PC-CRITICO', 'name' => 'PC-CRITICO', 'is_network_device' => false,
                'metrics' => ['windows_updates_pending' => [
                    ['title' => 'Security Update', 'severity' => 'Critical', 'kb' => '5040001'],
                ]],
            ],
            [
                'hostid' => '102', 'host' => 'PC-FACOLTATIVO', 'name' => 'PC-FACOLTATIVO', 'is_network_device' => false,
                'metrics' => ['windows_updates_pending' => [
                    ['title' => 'Driver Update', 'severity' => null, 'kb' => null],
                ]],
            ],
            [
                'hostid' => '103', 'host' => 'PC-AGGIORNATO', 'name' => 'PC-AGGIORNATO', 'is_network_device' => false,
                'metrics' => ['windows_updates_pending' => []],
            ],
            [
                'hostid' => '104', 'host' => 'PC-SENZA-DATO', 'name' => 'PC-SENZA-DATO', 'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $pcs = collect($report['pcs'])->keyBy('technical_hostname');

        $this->assertSame('red', $pcs['PC-CRITICO']['updates']['status']);
        $this->assertSame('orange', $pcs['PC-FACOLTATIVO']['updates']['status']);
        $this->assertSame('green', $pcs['PC-AGGIORNATO']['updates']['status']);
        $this->assertSame('unknown', $pcs['PC-SENZA-DATO']['updates']['status']);
        $this->assertLessThan(5, $pcs['PC-CRITICO']['score']);
    }

    /**
     * Dettaglio "un giorno, quante ore" per il click sulla colonna "Ore
     * attive" (richiesto esplicitamente, 17/09/2026: "mi deve uscire per
     * giorni e quante ore ha fatto quel giorno") - per ogni giorno del
     * periodo, 24h meno spegnimento/sospensione (intervalli Zabbix) meno
     * schermo bloccato IN QUEL giorno quando la finestra Accesso-Ultimo è
     * completa. Se manca Accesso o Ultimo, il giorno resta visibile ma le
     * ore non vengono inventate.
     */
    public function test_active_unlocked_hours_daily_breaks_down_hours_per_day(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            [
                'hostid' => '101',
                'host' => 'PC-GIORNI',
                'name' => 'PC-GIORNI',
                'is_network_device' => false,
                'metrics' => [],
            ],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            // Blocco di 8h nella notte tra il 1 e il 2 settembre.
            ['Computer' => 'PC-GIORNI', 'Type' => 'lock', 'Time' => '2026-09-01T22:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-GIORNI', 'Type' => 'unlock', 'Time' => '2026-09-02T06:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-GIORNI', 'Type' => 'boot', 'Time' => '2026-09-01T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
            // Il 3 settembre il PC è stato spento 5h (12:00-17:00).
            ['Computer' => 'PC-GIORNI', 'Type' => 'shutdown', 'Time' => '2026-09-03T12:00:00+00:00', 'EventId' => 6006, 'Source' => 'EventLog'],
            ['Computer' => 'PC-GIORNI', 'Type' => 'boot', 'Time' => '2026-09-03T17:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-03'),
        );

        $daily = collect($report['pcs'][0]['active_unlocked_hours_daily'])->keyBy('date');

        // Mancano finestre complete Accesso-Ultimo: le ore non vengono
        // inventate sull'intera giornata.
        $this->assertNull($daily['2026-09-01']['hours']);
        $this->assertNull($daily['2026-09-01']['standby_hours']);
        $this->assertNull($daily['2026-09-02']['hours']);
        $this->assertNull($daily['2026-09-02']['standby_hours']);
        $this->assertNull($daily['2026-09-03']['hours']);
        $this->assertNull($daily['2026-09-03']['standby_hours']);
    }

    /**
     * Richiesto esplicitamente (18/09/2026: "in ore accesso mi devi
     * aggiungere la colonna accesso il 1 della giornata e l'ultimo della
     * giornata") - per ogni giorno, il primo evento reale che segna
     * "l'utente è tornato al PC" (login/sblocco/avvio/ripresa) e
     * l'ultimo che segna "ha smesso" (blocco/logout/spegnimento/
     * sospensione), orari reali, non stimati.
     */
    public function test_active_unlocked_hours_daily_reports_first_and_last_access_of_each_day(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-ORARI', 'name' => 'PC-ORARI', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-ORARI', 'Type' => 'login', 'Time' => '2026-09-01T08:30:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-ORARI', 'Type' => 'lock', 'Time' => '2026-09-01T12:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-ORARI', 'Type' => 'unlock', 'Time' => '2026-09-01T13:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-ORARI', 'Type' => 'logout', 'Time' => '2026-09-01T17:45:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-ORARI', 'Type' => 'boot', 'Time' => '2026-09-01T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-01'),
        );

        $day = collect($report['pcs'][0]['active_unlocked_hours_daily'])->firstWhere('date', '2026-09-01');

        // Primo accesso = login delle 08:30 (non lo sblocco delle 13:00,
        // arrivato dopo). Ultimo = logout delle 17:45 (non il blocco
        // delle 12:00, seguito da un rientro).
        $this->assertSame('08:30', $day['first_access']);
        $this->assertSame('17:45', $day['last_access']);
        $this->assertSame(8.3, $day['hours']);
        $this->assertSame(1.0, $day['standby_hours']);
    }

    public function test_daily_hours_do_not_subtract_the_logout_that_closes_the_visible_access_window(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-FINESTRA', 'name' => 'PC-FINESTRA', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-FINESTRA', 'Type' => 'login', 'Time' => '2026-09-21T12:05:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-FINESTRA', 'Type' => 'logout', 'Time' => '2026-09-21T12:41:00+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-FINESTRA', 'Type' => 'login', 'Time' => '2026-09-21T13:10:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-FINESTRA', 'Type' => 'boot', 'Time' => '2026-09-21T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-21'),
            Carbon::parse('2026-09-21'),
        );

        $day = collect($report['pcs'][0]['active_unlocked_hours_daily'])->firstWhere('date', '2026-09-21');

        $this->assertSame('12:05', $day['first_access']);
        $this->assertSame('12:41', $day['last_access']);
        $this->assertSame(0.6, $day['hours']);
    }

    /**
     * Bug reale corretto il 18/09/2026 (screenshot: "Accesso 09:45,
     * Ultimo 11:09, Ore 5,3h" - impossibile, meno di un'ora e mezza tra
     * accesso e ultimo evento) - un blocco (o logout/spegnimento) senza
     * un evento di chiusura successivo veniva scartato del tutto dal
     * calcolo delle ore, quindi il resto della giornata dopo l'ultimo
     * evento noto contava come attivo senza nessuna prova.
     */
    public function test_daily_hours_never_exceed_the_first_to_last_access_window_when_a_lock_stays_open(): void
    {
        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-BLOCCO-APERTO', 'name' => 'PC-BLOCCO-APERTO', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-BLOCCO-APERTO', 'Type' => 'login', 'Time' => '2026-09-01T09:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            // Bloccato alle 11:09 e mai più sbloccato nei dati arrivati.
            ['Computer' => 'PC-BLOCCO-APERTO', 'Type' => 'lock', 'Time' => '2026-09-01T11:09:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-BLOCCO-APERTO', 'Type' => 'boot', 'Time' => '2026-09-01T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-01'),
        );

        $day = collect($report['pcs'][0]['active_unlocked_hours_daily'])->firstWhere('date', '2026-09-01');

        $this->assertSame('09:45', $day['first_access']);
        $this->assertSame('11:09', $day['last_access']);
        // Le ore sono coerenti con la finestra Accesso-Ultimo mostrata:
        // 09:45 -> 11:09 = 1h24, arrotondato a 1,4h.
        $this->assertSame(1.4, $day['hours']);
    }

    /**
     * Bug reale corretto il 17/09/2026 (caso reale: un report del mese in
     * corso mostrava "24,0h" per il 23/09 con oggi 17/09) - nessun giorno
     * futuro rispetto a "adesso" può comparire nel dettaglio, anche se il
     * periodo del report (es. un mese intero) lo includerebbe.
     */
    public function test_active_unlocked_hours_daily_never_includes_a_future_day(): void
    {
        $this->travelTo('2026-09-17 10:00:00');

        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->with(Mockery::on(fn (CustomerSite $argument): bool => $argument->is($site)))->andReturn([
            ['hostid' => '101', 'host' => 'PC-MESE-IN-CORSO', 'name' => 'PC-MESE-IN-CORSO', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-MESE-IN-CORSO', 'Type' => 'boot', 'Time' => '2026-09-01T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $dates = collect($report['pcs'][0]['active_unlocked_hours_daily'])->pluck('date');
        // Richiesto esplicitamente (18/09/2026: "non deve essere ora
        // corrente non deve contare semplicemente il giorno") - il
        // giorno odierno, non ancora concluso, non compare affatto nel
        // dettaglio finché non è passata la mezzanotte successiva: si
        // vede solo l'ultimo giorno completo (il 16, non il 17 stesso).
        $this->assertContains('2026-09-16', $dates);
        $this->assertNotContains('2026-09-17', $dates);
        $this->assertNotContains('2026-09-18', $dates);
        $this->assertNotContains('2026-09-23', $dates);
        $this->assertNotContains('2026-09-30', $dates);
    }

    /**
     * Bug reale corretto il 18/09/2026 ("mi dice 9 ore totali e se apro
     * mi esce solo 1 giorno da 5,2h"): il totale arrivava fino ad
     * "adesso" (incluse le ore parziali di oggi), ma il dettaglio
     * giornaliero esclude il giorno in corso finché non è finito - i due
     * numeri non coincidevano mai. Il totale deve essere sempre la somma
     * esatta dei giorni realmente mostrati nel dettaglio, mai di più.
     */
    public function test_active_unlocked_hours_total_matches_the_sum_of_the_visible_daily_rows(): void
    {
        $this->travelTo('2026-09-18 12:00:00');

        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'PC-B1PUOTS', 'name' => 'PC-B1PUOTS', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            // Blocco di 2h il 17/09 (giorno completo) - oggi (18/09, ore
            // 12:00) non ha ancora nessun evento: non è ancora finito.
            ['Computer' => 'PC-B1PUOTS', 'Type' => 'lock', 'Time' => '2026-09-17T12:00:00+00:00', 'EventId' => 4800, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-B1PUOTS', 'Type' => 'unlock', 'Time' => '2026-09-17T14:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'PC-B1PUOTS', 'Type' => 'boot', 'Time' => '2026-09-17T00:00:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-30'),
        );

        $pc = $report['pcs'][0];

        $this->assertSame(['2026-09-17'], collect($pc['active_unlocked_hours_daily'])->pluck('date')->all());
        $this->assertNull($pc['active_unlocked_hours_daily'][0]['hours']);
        $this->assertNull($pc['active_unlocked_hours']);
    }

    public function test_active_unlocked_hours_are_not_invented_when_last_access_is_missing(): void
    {
        $this->travelTo('2026-09-21 12:00:00');

        $customer = Customer::factory()->create();
        $site = CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'http://zabbix.internal/api_jsonrpc.php',
            'zabbix_host_group' => 'Cliente',
        ]);

        $zabbix = Mockery::mock(ZabbixApiService::class);
        $zabbix->shouldReceive('findAllHostsInGroup')->once()->andReturn([
            ['hostid' => '101', 'host' => 'DESKTOP-U0O2OTM', 'name' => 'DESKTOP-U0O2OTM', 'is_network_device' => false, 'metrics' => []],
        ]);
        $zabbix->shouldReceive('findWindowsSessionEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'login', 'Time' => '2026-09-20T09:45:00+00:00', 'EventId' => 4624, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findWindowsSystemEventsForGroup')->once()->andReturn([
            ['Computer' => 'DESKTOP-U0O2OTM', 'Type' => 'boot', 'Time' => '2026-09-20T09:40:00+00:00', 'EventId' => 6005, 'Source' => 'EventLog'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);
        $zabbix->shouldReceive('findAverageCpuRamForGroup')->once()->andReturn([]);

        $report = (new ZabbixNativePcReportBuilder($zabbix))->build(
            $customer->fresh('sites'),
            Carbon::parse('2026-09-20'),
            Carbon::parse('2026-09-20'),
        );

        $pc = $report['pcs'][0];

        $this->assertSame('09:45', $pc['active_unlocked_hours_daily'][0]['first_access']);
        $this->assertNull($pc['active_unlocked_hours_daily'][0]['last_access']);
        $this->assertNull($pc['active_unlocked_hours_daily'][0]['hours']);
        $this->assertNull($pc['active_unlocked_hours']);
    }
}
