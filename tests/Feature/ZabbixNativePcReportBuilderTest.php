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
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T08:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T09:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'unlock', 'Time' => '2026-09-17T10:00:00+00:00', 'EventId' => 4801, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'anna'],
            ['Computer' => 'PC-01', 'Type' => 'forced_logoff_marker', 'Time' => '2026-09-17T17:00:00+00:00', 'EventId' => 999, 'Source' => 'WifireGPO', 'Channel' => 'application', 'User' => 'mario'],
            ['Computer' => 'PC-01', 'Type' => 'logout', 'Time' => '2026-09-17T17:00:03+00:00', 'EventId' => 4647, 'Source' => 'Security', 'Channel' => 'security', 'User' => 'mario'],
        ]);
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([
            '101' => ['hours' => 42.5],
        ]);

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
        $this->assertLessThan(5, $report['pcs'][0]['score']);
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
        $zabbix->shouldReceive('findActivityHoursForGroup')->once()->andReturn([]);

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
}
