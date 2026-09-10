<?php

namespace Tests\Feature;

use App\Models\AuditReport;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Copre solo l'ingestione (POST /api/audit/reports) dal bot Python: la
 * revisione/approvazione/invio del report non passano più da qui, ma dal
 * report mensile unificato (MonitoringReport) - vedi
 * tests/Feature/MonitoringReportWorkflowTest.php per come i numeri di un
 * AuditReport finiscono nel suo grafico di sicurezza fisso.
 */
class AuditReportIngestionTest extends TestCase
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

    public function test_store_registers_a_draft_report_with_the_aggregate_counts(): void
    {
        $customer = Customer::factory()->create();

        $this->postJson('/api/audit/reports', [
            'customer_id' => $customer->id,
            'generated_at' => now()->toIso8601String(),
            'active_problems_count' => 3,
            'ssl_warning_count' => 1,
            'ssl_error_count' => 0,
        ], $this->authHeaders())->assertCreated();

        $report = AuditReport::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame('draft', $report->status);
        $this->assertNotNull($report->received_at);
        $this->assertSame(3, $report->active_problems_count);
        $this->assertSame(1, $report->ssl_warning_count);
    }

    public function test_store_requires_a_valid_ingest_token(): void
    {
        $customer = Customer::factory()->create();

        $this->postJson('/api/audit/reports', [
            'customer_id' => $customer->id,
            'generated_at' => now()->toIso8601String(),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('audit_reports', 0);
    }

    public function test_store_rejects_an_unknown_customer(): void
    {
        $this->postJson('/api/audit/reports', [
            'customer_id' => 999999,
            'generated_at' => now()->toIso8601String(),
        ], $this->authHeaders())->assertUnprocessable();
    }
}
