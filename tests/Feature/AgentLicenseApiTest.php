<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AgentLicenseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_machine_receives_active_license(): void
    {
        [$machine, $token] = $this->licensedMachine();

        $response = $this->withToken($token)->postJson('/api/agent/license-check', [
            'hostname' => 'PC-01',
            'platform' => 'windows',
            'agent_version' => '1.0.0',
        ]);

        $response->assertOk()->assertJson([
            'active' => true,
            'status' => 'licensed',
            'customer_id' => $machine->customer_id,
            'machine_id' => $machine->machine_id,
        ]);
        $this->assertTrue($machine->fresh()->license_valid);
    }

    /**
     * L'intervallo scelto dal tecnico con "manda ora i dati" arriva
     * all'agente nella stessa risposta di license-check che gli dice di
     * lanciare la scansione completa.
     */
    public function test_license_check_carries_the_requested_full_check_period(): void
    {
        [$machine, $token] = $this->licensedMachine();
        $machine->requestFullCheck(
            Carbon::parse('2026-09-01'),
            Carbon::parse('2026-09-15'),
        );

        $response = $this->withToken($token)->postJson('/api/agent/license-check', [
            'hostname' => 'PC-01',
            'platform' => 'windows',
        ]);

        $response->assertOk()->assertJson([
            'run_full_check' => true,
            'full_check_period_from' => '2026-09-01',
            'full_check_period_to' => '2026-09-15',
        ]);
    }

    /**
     * Customer::security_scan_interval_hours (configurabile per cliente,
     * "il tecnico ha sempre il potere di decidere") arriva all'agente
     * tramite la stessa risposta di license-check.
     */
    public function test_license_check_carries_the_customers_security_scan_interval(): void
    {
        [$machine, $token] = $this->licensedMachine();
        $machine->customer->update(['security_scan_interval_hours' => 12]);

        $response = $this->withToken($token)->postJson('/api/agent/license-check', [
            'hostname' => 'PC-01',
            'platform' => 'windows',
        ]);

        $response->assertOk()->assertJson(['security_scan_interval_hours' => 12]);
    }

    public function test_agent_is_rejected_when_customer_agent_license_is_disabled(): void
    {
        [$machine, $token] = $this->licensedMachine();
        $machine->customer->update(['agent_monitoring_enabled' => false]);

        $this->withToken($token)
            ->postJson('/api/agent/license-check', ['platform' => 'windows'])
            ->assertForbidden()
            ->assertJson(['active' => false, 'reason' => 'license_inactive']);
    }

    public function test_invalid_machine_token_is_rejected(): void
    {
        $this->withToken('invalid-token')
            ->postJson('/api/agent/license-check', ['platform' => 'windows'])
            ->assertUnauthorized();
    }

    public function test_report_is_always_bound_to_authenticated_machine_and_customer(): void
    {
        [$machine, $token] = $this->licensedMachine();
        $otherCustomer = Customer::factory()->create(['agent_monitoring_enabled' => true]);

        $this->withToken($token)->postJson('/api/agent/report', [
            'client_id' => $otherCustomer->id,
            'machine_id' => 'spoofed-machine',
            'payload' => ['cpu_percent' => 42],
        ])->assertCreated();

        $report = MachineReport::sole();
        $this->assertSame($machine->customer_id, $report->customer_id);
        $this->assertSame($machine->id, $report->machine_id);
    }

    /**
     * @return array{Machine, string}
     */
    private function licensedMachine(): array
    {
        $customer = Customer::factory()->create([
            'status' => 'active',
            'agent_monitoring_enabled' => true,
            'agent_license_expires_at' => now()->addMonth(),
        ]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'machine-001',
            'hostname' => 'PC-01',
            'platform' => 'windows',
            'enabled' => true,
        ]);

        return [$machine, $machine->issueApiToken()];
    }
}
