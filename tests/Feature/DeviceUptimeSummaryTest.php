<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\MonitoringReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 3 "Nuovi controlli PC" (15/09/2026): il pezzo Laravel-only, senza
 * alcuna modifica al bot - gli eventi avvio/spegnimento (Event ID
 * 6005/6006/6008) arrivano già dentro data.user_activity.events di ogni
 * MachineReport, qui vengono solo aggregati in device_uptime_summary.
 */
class DeviceUptimeSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function machineReportPayload(array $events): array
    {
        return [
            'hostname' => 'WIN-DEMO',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [],
                    'events' => $events,
                ],
            ],
        ];
    }

    public function test_a_machine_report_with_boot_and_shutdown_events_populates_the_device_uptime_summary(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-demo', 'hostname' => 'WIN-DEMO', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $this->machineReportPayload([
                ['Computer' => 'WIN-DEMO', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'WIN-DEMO', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(16)->toIso8601String()],
            ]),
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertNotNull($report->device_uptime_summary);
        $device = collect($report->device_uptime_summary['details'])->firstWhere('computer', 'WIN-DEMO');
        $this->assertNotNull($device);
        // assertEquals, non assertSame: il valore torna dal cast JSON del
        // modello - 8.0 diventa l'intero 8 nel JSON, PHP lo ridecodifica
        // come int, non più float (limite di JSON, non un bug del calcolo).
        $this->assertEquals(8.0, $device['daily_average_hours']);
        $this->assertSame(0, $device['abnormal_shutdowns']);
    }

    public function test_an_unexpected_shutdown_event_is_counted_as_an_abnormal_shutdown(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-crash', 'hostname' => 'WIN-CRASH', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $this->machineReportPayload([
                ['Computer' => 'WIN-CRASH', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'WIN-CRASH', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
            ]),
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $device = collect($report->device_uptime_summary['details'])->firstWhere('computer', 'WIN-CRASH');
        $this->assertSame(1, $device['abnormal_shutdowns']);
    }

    public function test_a_bsod_event_from_machine_reports_populates_windows_events(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-bsod', 'hostname' => 'WIN-BSOD', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $this->machineReportPayload([
                ['Computer' => 'WIN-BSOD', 'Type' => 'bsod_crash', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
            ]),
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $device = collect($report->device_uptime_summary['details'])->firstWhere('computer', 'WIN-BSOD');
        $this->assertSame(1, $device['windows_events']['count']);
        $this->assertSame('medium', $device['windows_events']['severity']);
        $this->assertSame('bsod_crash', $device['windows_events']['last_event']['type']);
    }

    /**
     * Stesso bug già risolto per presence_summary/activity_summary: gli
     * eventi arrivano da UN SOLO MachineReport alla volta (l'agente è
     * per-PC) - un secondo PC dello stesso cliente non deve far sparire
     * il primo dal riepilogo.
     */
    public function test_events_from_multiple_machine_reports_of_the_same_customer_are_merged(): void
    {
        $customer = Customer::factory()->create();
        $machineA = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-a', 'hostname' => 'WIN-A', 'platform' => 'windows',
        ]);
        $machineB = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-b', 'hostname' => 'WIN-B', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machineA->id,
            'payload' => $this->machineReportPayload([
                ['Computer' => 'WIN-A', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'WIN-A', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(12)->toIso8601String()],
            ]),
            'generated_at' => now(),
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machineB->id,
            'payload' => $this->machineReportPayload([
                ['Computer' => 'WIN-B', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(9)->toIso8601String()],
                ['Computer' => 'WIN-B', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(10)->toIso8601String()],
            ]),
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();
        $computers = collect($report->device_uptime_summary['details'])->pluck('computer')->all();

        $this->assertContains('WIN-A', $computers);
        $this->assertContains('WIN-B', $computers);
    }

    public function test_no_device_uptime_summary_when_no_machine_report_carries_boot_shutdown_events(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'win-plain', 'hostname' => 'WIN-PLAIN', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => $this->machineReportPayload([]),
            'generated_at' => now(),
        ]);

        $report = MonitoringReport::query()->where('customer_id', $customer->id)->sole();

        $this->assertNull($report->device_uptime_summary);
    }
}
