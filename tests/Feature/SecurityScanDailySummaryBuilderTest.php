<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineSecurityScanDay;
use App\Models\SystemAlert;
use App\Support\SecurityScanDailySummaryBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityScanDailySummaryBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_day_where_every_pc_is_clean_is_marked_all_clean_without_findings(): void
    {
        $customer = Customer::factory()->create();
        $pc1 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-1', 'hostname' => 'PC-1', 'platform' => 'windows']);
        $pc2 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-2', 'hostname' => 'PC-2', 'platform' => 'windows']);

        MachineSecurityScanDay::query()->create(['machine_id' => $pc1->id, 'customer_id' => $customer->id, 'scan_date' => '2026-09-07', 'scanned_at' => '2026-09-07 08:00:00', 'result' => 'clean']);
        MachineSecurityScanDay::query()->create(['machine_id' => $pc2->id, 'customer_id' => $customer->id, 'scan_date' => '2026-09-07', 'scanned_at' => '2026-09-07 09:00:00', 'result' => 'clean']);

        $days = SecurityScanDailySummaryBuilder::build($customer->fresh());

        $this->assertCount(1, $days);
        $this->assertTrue($days->first()['all_clean']);
        $this->assertSame([], $days->first()['findings']);
        $this->assertSame('09:00', $days->first()['scanned_at']->format('H:i'));
    }

    /**
     * Un solo PC con una minaccia rende l'intero giorno "non pulito", ma
     * il dettaglio elenca solo quel PC - gli altri, puliti, non compaiono
     * (richiesto esplicitamente: niente lista completa ogni volta).
     */
    public function test_a_day_with_one_threat_lists_only_the_affected_pc_with_its_alert_message(): void
    {
        $customer = Customer::factory()->create();
        $clean = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-clean', 'hostname' => 'PC-CLEAN', 'platform' => 'windows']);
        $infected = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-infetto', 'hostname' => 'PC-INFETTO', 'platform' => 'windows']);

        MachineSecurityScanDay::query()->create(['machine_id' => $clean->id, 'customer_id' => $customer->id, 'scan_date' => '2026-09-08', 'scanned_at' => '2026-09-08 08:00:00', 'result' => 'clean']);
        MachineSecurityScanDay::query()->create(['machine_id' => $infected->id, 'customer_id' => $customer->id, 'scan_date' => '2026-09-08', 'scanned_at' => '2026-09-08 08:05:00', 'result' => 'threat']);

        SystemAlert::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $infected->id,
            'source_type' => 'security_scan:PC-INFETTO',
            'source_id' => 1,
            'severity' => 'critical',
            'title' => 'Minaccia rilevata (Safety Scanner)',
            'message' => 'PC-INFETTO: trovato Trojan.Generic',
            'status' => 'open',
            'detected_at' => '2026-09-08 08:05:00',
        ]);

        $day = SecurityScanDailySummaryBuilder::build($customer->fresh())->first();

        $this->assertFalse($day['all_clean']);
        $this->assertCount(1, $day['findings']);
        $this->assertSame('PC-INFETTO', $day['findings'][0]['hostname']);
        $this->assertStringContainsString('Trojan.Generic', $day['findings'][0]['message']);
        $this->assertFalse($day['findings'][0]['resolved']);
    }

    public function test_a_finding_whose_alert_was_converted_to_a_work_order_is_marked_resolved(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-05', 'hostname' => 'PC-05', 'platform' => 'windows']);

        MachineSecurityScanDay::query()->create(['machine_id' => $machine->id, 'customer_id' => $customer->id, 'scan_date' => '2026-09-09', 'scanned_at' => '2026-09-09 08:00:00', 'result' => 'threat']);
        SystemAlert::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'source_type' => 'security_scan:PC-05',
            'source_id' => 1,
            'severity' => 'critical',
            'title' => 'Minaccia rilevata (Safety Scanner)',
            'message' => 'PC-05: minaccia rilevata',
            'status' => 'converted',
            'detected_at' => '2026-09-09 08:00:00',
        ]);

        $day = SecurityScanDailySummaryBuilder::build($customer->fresh())->first();

        $this->assertTrue($day['findings'][0]['resolved']);
    }

    public function test_a_customer_with_no_scans_yet_returns_an_empty_collection(): void
    {
        $customer = Customer::factory()->create();

        $this->assertTrue(SecurityScanDailySummaryBuilder::build($customer)->isEmpty());
    }
}
