<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentEnrollmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_pc_can_enroll_itself_with_the_customer_enrollment_token(): void
    {
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);
        $enrollmentToken = $customer->ensureAgentEnrollmentToken();

        $response = $this->withToken($enrollmentToken)->postJson('/api/agent/enroll', [
            'hostname' => 'PC-NUOVO',
            'platform' => 'windows',
        ]);

        $response->assertOk()->assertJsonStructure(['api_token', 'machine_id', 'customer_id']);

        $machine = Machine::query()->where('customer_id', $customer->id)->where('machine_id', 'PC-NUOVO')->first();
        $this->assertNotNull($machine, 'La macchina deve comparire nel gestionale dopo l\'auto-registrazione.');
        $this->assertTrue($machine->enabled);
        $this->assertNotNull($machine->api_token_hash);
    }

    public function test_enrollment_is_rejected_with_an_invalid_token(): void
    {
        Customer::factory()->create(['agent_monitoring_enabled' => true]);

        $response = $this->withToken('token-inventato')->postJson('/api/agent/enroll', [
            'hostname' => 'PC-NUOVO',
        ]);

        $response->assertStatus(401);
        $this->assertSame(0, Machine::query()->count());
    }

    public function test_enrollment_is_rejected_when_agent_monitoring_is_disabled_for_the_customer(): void
    {
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => false]);
        $enrollmentToken = $customer->ensureAgentEnrollmentToken();

        $response = $this->withToken($enrollmentToken)->postJson('/api/agent/enroll', [
            'hostname' => 'PC-NUOVO',
        ]);

        $response->assertStatus(401);
    }

    public function test_the_same_pc_re_enrolling_reuses_its_existing_machine_instead_of_duplicating_it(): void
    {
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);
        $enrollmentToken = $customer->ensureAgentEnrollmentToken();

        $this->withToken($enrollmentToken)->postJson('/api/agent/enroll', ['hostname' => 'PC-NUOVO'])->assertOk();
        $second = $this->withToken($enrollmentToken)->postJson('/api/agent/enroll', ['hostname' => 'PC-NUOVO']);

        $second->assertOk();
        $this->assertSame(1, Machine::query()->where('machine_id', 'PC-NUOVO')->count());
    }

    public function test_a_revoked_machine_cannot_re_enroll_itself(): void
    {
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);
        $enrollmentToken = $customer->ensureAgentEnrollmentToken();
        $customer->machines()->create([
            'machine_id' => 'PC-REVOCATO',
            'hostname' => 'PC-REVOCATO',
            'platform' => 'windows',
            'enabled' => false,
            'revoked_at' => now(),
        ]);

        $response = $this->withToken($enrollmentToken)->postJson('/api/agent/enroll', [
            'hostname' => 'PC-REVOCATO',
        ]);

        $response->assertStatus(401);
    }

    public function test_ensure_agent_enrollment_token_is_generated_once_and_reused(): void
    {
        $customer = Customer::factory()->create();

        $first = $customer->ensureAgentEnrollmentToken();
        $second = $customer->fresh()->ensureAgentEnrollmentToken();

        $this->assertSame($first, $second);
    }

    public function test_regenerate_agent_enrollment_token_always_issues_a_new_one(): void
    {
        $customer = Customer::factory()->create();
        $first = $customer->ensureAgentEnrollmentToken();

        $second = $customer->regenerateAgentEnrollmentToken();

        $this->assertNotSame($first, $second);
    }
}
