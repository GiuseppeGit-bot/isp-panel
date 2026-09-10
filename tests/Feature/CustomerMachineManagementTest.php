<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerMachineManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_can_register_machine_and_receives_token_only_once(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);

        $response = $this->actingAs($root)->post(route('clients.machines.store', $customer), [
            'machine_id' => 'de-vivo-dc-01',
            'hostname' => 'DC-01',
            'platform' => 'windows',
            'poll_interval_seconds' => 300,
        ]);

        $response->assertRedirect(route('clients.show', $customer));
        $token = session('agent_token');
        $this->assertIsString($token);
        $this->assertStringStartsWith('wfa_', $token);
        $this->assertDatabaseHas('machines', [
            'customer_id' => $customer->id,
            'machine_id' => 'de-vivo-dc-01',
            'api_token_hash' => hash('sha256', $token),
        ]);
        $this->assertDatabaseMissing('machines', ['api_token_hash' => $token]);
    }

    public function test_root_can_generate_and_regenerate_the_customer_enrollment_token(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);
        $this->assertNull($customer->agent_enrollment_token);

        $response = $this->actingAs($root)->post(route('clients.agent-enrollment-token.regenerate', $customer));

        $response->assertRedirect(route('clients.show', $customer));
        $firstToken = $customer->fresh()->agent_enrollment_token;
        $this->assertNotNull($firstToken);

        $this->actingAs($root)->post(route('clients.agent-enrollment-token.regenerate', $customer));

        $this->assertNotSame($firstToken, $customer->fresh()->agent_enrollment_token);
    }

    public function test_root_can_request_a_full_check_for_every_machine_of_a_customer_at_once(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $pc1 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-a', 'hostname' => 'PC-A', 'platform' => 'windows']);
        $pc2 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-b', 'hostname' => 'PC-B', 'platform' => 'windows']);

        $this->actingAs($root)->post(route('clients.machines.request-full-check-all', $customer))
            ->assertRedirect(route('clients.show', $customer));

        $this->assertNotNull($pc1->fresh()->full_check_requested_at);
        $this->assertNotNull($pc2->fresh()->full_check_requested_at);
    }

    public function test_the_request_all_period_applies_to_every_machine(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $pc1 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-c', 'hostname' => 'PC-C', 'platform' => 'windows']);
        $pc2 = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-d', 'hostname' => 'PC-D', 'platform' => 'windows']);

        $this->actingAs($root)->post(route('clients.machines.request-full-check-all', $customer), [
            'period_from' => '2026-09-01',
            'period_to' => '2026-09-08',
        ])->assertRedirect();

        foreach ([$pc1, $pc2] as $pc) {
            $fresh = $pc->fresh();
            $this->assertSame('2026-09-01', $fresh->full_check_period_from->toDateString());
            $this->assertSame('2026-09-08', $fresh->full_check_period_to->toDateString());
        }
    }

    public function test_root_can_manually_assign_a_user_to_a_machine(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-08', 'hostname' => 'PC-08', 'platform' => 'windows']);

        $this->actingAs($root)->patch(route('clients.machines.assigned-user', [$customer, $machine]), [
            'assigned_user' => 'Anna Bianchi',
        ])->assertRedirect(route('clients.show', $customer));

        $fresh = $machine->fresh();
        $this->assertSame('Anna Bianchi', $fresh->assigned_user);
        $this->assertTrue($fresh->assigned_user_is_manual);
    }

    public function test_revoke_deletes_the_machine_and_its_reports(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'test-machine',
            'hostname' => 'PC-TEST',
            'platform' => 'windows',
        ]);
        $report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['cpu_percent' => 10],
        ]);

        $response = $this->actingAs($root)->delete(route('clients.machines.revoke', [$customer, $machine]));

        $response->assertRedirect(route('clients.show', $customer));
        $this->assertDatabaseMissing('machines', ['id' => $machine->id]);
        $this->assertDatabaseMissing('machine_reports', ['id' => $report->id]);
    }

    public function test_manda_ora_i_dati_sets_the_pending_full_check_flag(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'test-machine',
            'hostname' => 'PC-TEST',
            'platform' => 'windows',
        ]);

        $response = $this->actingAs($root)->post(route('clients.machines.request-full-check', [$customer, $machine]));

        $response->assertRedirect(route('clients.show', $customer));
        $this->assertTrue($machine->fresh()->shouldRunFullCheck());
        $this->assertNotNull($machine->fresh()->full_check_requested_at);
    }

    /**
     * "Manda ora i dati" con un periodo specifico scelto dal tecnico (es.
     * "dal 1 al 15 settembre") invece del solito "dal primo del mese
     * corrente ad ora" - richiesto esplicitamente.
     */
    /**
     * La scansione completa gira da sola ogni 3 ore (non più una volta al
     * mese) - richiesto esplicitamente, per avere più fotografie durante
     * il mese invece di una sola.
     */
    public function test_the_full_check_is_due_again_after_three_hours(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'pc-3h',
            'platform' => 'windows',
            'last_full_check_at' => now()->subHours(2),
        ]);
        $this->assertFalse($machine->shouldRunFullCheck());

        $machine->update(['last_full_check_at' => now()->subHours(3)->subMinute()]);
        $this->assertTrue($machine->fresh()->shouldRunFullCheck());
    }

    /**
     * Ogni quanto raccogliere è configurabile per cliente (richiesto
     * esplicitamente: "il tecnico ha sempre il potere di decidere"), non
     * più un valore fisso uguale per tutti.
     */
    public function test_the_full_check_interval_is_configurable_per_customer(): void
    {
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 12]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'pc-custom-interval',
            'platform' => 'windows',
            'last_full_check_at' => now()->subHours(6),
        ]);

        $this->assertFalse($machine->shouldRunFullCheck());

        $machine->update(['last_full_check_at' => now()->subHours(12)->subMinute()]);
        $this->assertTrue($machine->fresh()->shouldRunFullCheck());
    }

    public function test_manda_ora_i_dati_can_carry_a_specific_period(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'test-machine',
            'hostname' => 'PC-TEST',
            'platform' => 'windows',
        ]);

        $this->actingAs($root)->post(route('clients.machines.request-full-check', [$customer, $machine]), [
            'period_from' => '2026-09-01',
            'period_to' => '2026-09-15',
        ])->assertRedirect(route('clients.show', $customer));

        $fresh = $machine->fresh();
        $this->assertTrue($fresh->shouldRunFullCheck());
        $this->assertSame('2026-09-01', $fresh->full_check_period_from->toDateString());
        $this->assertSame('2026-09-15', $fresh->full_check_period_to->toDateString());
    }

    public function test_manda_ora_i_dati_rejects_a_machine_from_another_customer(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $otherCustomer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $otherCustomer->id,
            'machine_id' => 'test-machine',
            'platform' => 'windows',
        ]);

        $this->actingAs($root)
            ->post(route('clients.machines.request-full-check', [$customer, $machine]))
            ->assertNotFound();
    }

    public function test_report_page_rejects_resources_from_another_customer(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $otherCustomer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'machine-01',
            'platform' => 'linux',
        ]);
        $report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['cpu_percent' => 10],
        ]);

        $this->actingAs($root)
            ->get(route('clients.machines.reports.show', [$otherCustomer, $machine, $report]))
            ->assertNotFound();
    }

    /**
     * Prima di questa modifica la pagina mostrava SOLO il JSON grezzo del
     * payload - illeggibile per chi ci arriva da una notifica ("Report
     * macchina critico/warning"). Ora riusa lo stesso renderer del report
     * mensile per QUESTO singolo invio.
     */
    public function test_a_windows_machine_report_shows_a_readable_table_instead_of_only_raw_json(): void
    {
        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'pc-mario',
            'hostname' => 'PC-MARIO',
            'platform' => 'windows',
        ]);
        $report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'severity' => 'warning',
            'summary' => ['activity_alerts' => ['24 accessi interattivi falliti nel periodo.']],
            'payload' => ['data' => [
                'remote_metrics' => [[
                    'ComputerName' => 'PC-MARIO', 'Status' => 'ok',
                    'DiskFreePercent' => 50, 'MemoryUsedPercent' => 30, 'CpuPercent' => 10,
                ]],
                'user_activity' => ['status' => 'available', 'sessions' => [[
                    'User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO',
                    'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true,
                ]]],
            ]],
        ]);

        $response = $this->actingAs($root)
            ->get(route('clients.machines.reports.show', [$customer, $machine, $report]));

        $response->assertOk();
        $response->assertSee('24 accessi interattivi falliti nel periodo.');
        $response->assertSee('DEVIVO\\mario');
        $response->assertSee('Dati grezzi (avanzato)');
    }
}
