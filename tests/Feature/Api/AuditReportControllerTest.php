<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditReportControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.audit_ingest.token' => 'test-audit-token']);
    }

    private function authHeaders(): array
    {
        return ['Authorization' => 'Bearer test-audit-token'];
    }

    public function test_endpoint_requires_a_valid_bearer_token(): void
    {
        $this->getJson('/api/audit/customers-settings')->assertUnauthorized();
        $this->getJson('/api/audit/customers-settings', ['Authorization' => 'Bearer sbagliato'])->assertUnauthorized();
    }

    public function test_settings_expose_the_same_zabbix_config_used_by_the_diagnostics_page(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Cliente Test',
            'audit_zabbix_enabled' => true,
            'audit_osint_enabled' => false,
        ]);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede Unica',
            'zabbix_url' => 'https://zabbix.esempio.it/api_jsonrpc.php',
            'zabbix_host_group' => 'gruppo-cliente-test',
            'zabbix_auth_token' => 'token-segreto',
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $response->assertOk();
        $payload = $response->json("clients.{$customer->id}");

        $this->assertTrue($payload['zabbix_enabled']);
        $this->assertCount(1, $payload['sites']);
        $this->assertSame('gruppo-cliente-test', $payload['sites'][0]['zabbix_host_group']);
        $this->assertSame('token-segreto', $payload['sites'][0]['zabbix_auth_token']);
    }

    public function test_sites_without_full_zabbix_config_are_excluded(): void
    {
        $customer = Customer::factory()->create(['audit_zabbix_enabled' => true]);
        // Sede senza host group: configurazione incompleta, non deve comparire.
        CustomerSite::factory()->for($customer)->create([
            'zabbix_url' => 'https://zabbix.esempio.it/api_jsonrpc.php',
            'zabbix_host_group' => null,
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $this->assertCount(0, $response->json("clients.{$customer->id}.sites"));
    }

    public function test_customers_with_no_audit_module_enabled_are_not_listed(): void
    {
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => false,
            'audit_osint_enabled' => false,
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $response->assertOk();
        $this->assertArrayNotHasKey((string) $customer->id, $response->json('clients'));
    }

    public function test_recipients_are_empty_when_email_sending_is_disabled(): void
    {
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => true,
            'email' => 'cliente@esempio.it',
            'audit_email_enabled' => false,
            'audit_recipients' => 'qualcuno@esempio.it',
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $this->assertSame([], $response->json("clients.{$customer->id}.recipients"));
    }

    public function test_recipients_default_to_the_customer_main_email(): void
    {
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => true,
            'email' => 'cliente@esempio.it',
            'audit_email_enabled' => true,
            'audit_email_source' => 'primary',
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $this->assertSame(['cliente@esempio.it'], $response->json("clients.{$customer->id}.recipients"));
    }

    public function test_recipients_use_the_custom_list_when_source_is_custom(): void
    {
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => true,
            'email' => 'cliente@esempio.it',
            'audit_email_enabled' => true,
            'audit_email_source' => 'custom',
            'audit_recipients' => 'it@esempio.it, noc@esempio.it',
        ]);

        $response = $this->getJson('/api/audit/customers-settings', $this->authHeaders());

        $this->assertSame(['it@esempio.it', 'noc@esempio.it'], $response->json("clients.{$customer->id}.recipients"));
    }
}
