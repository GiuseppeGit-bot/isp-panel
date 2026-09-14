<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconcileOrphanMachineReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_realigns_a_machine_left_orphan_by_the_pre_fix_bug(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'is_online' => false,
            'last_seen_at' => now()->subDays(3),
        ]);

        // Simula esattamente lo stato "orfano" pre-fix (commit b2333e2):
        // il report esiste ed è più recente di last_seen_at, ma la
        // macchina non è mai stata aggiornata.
        MachineReport::factory()->for($machine)->for($customer)->create([
            'created_at' => now()->subHour(),
            'generated_at' => now()->subHour(),
        ]);

        $this->artisan('machines:reconcile-orphan-reports')->assertExitCode(0);

        $machine->refresh();
        $this->assertSame('online', $machine->status);
        $this->assertTrue($machine->is_online);
        $this->assertTrue($machine->last_seen_at->greaterThan(now()->subMinutes(90)));
    }

    public function test_dry_run_does_not_write_anything(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'last_seen_at' => now()->subDays(3),
        ]);
        MachineReport::factory()->for($machine)->for($customer)->create([
            'created_at' => now()->subHour(),
        ]);

        $this->artisan('machines:reconcile-orphan-reports --dry-run')->assertExitCode(0);

        $machine->refresh();
        $this->assertSame('offline', $machine->status);
    }

    public function test_it_leaves_a_correctly_synced_machine_untouched(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'online',
            'last_seen_at' => now(),
        ]);
        MachineReport::factory()->for($machine)->for($customer)->create([
            'created_at' => now()->subHour(),
        ]);

        $this->artisan('machines:reconcile-orphan-reports')
            ->expectsOutputToContain('Macchine riallineate: 0')
            ->assertExitCode(0);
    }
}
