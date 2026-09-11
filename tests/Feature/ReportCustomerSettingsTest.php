<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonitoringReport;
use App\Models\User;
use App\Support\BusinessInsightArchiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportCustomerSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_settings_update_only_the_customer_and_return_to_the_report(): void
    {
        $customer = Customer::factory()->create(['email' => 'main@example.com', 'agent_monitoring_enabled' => true]);
        $report = MonitoringReport::factory()->create(['customer_id' => $customer->id]);
        Storage::fake('local');
        app(BusinessInsightArchiver::class)->archive($report, '<html><body>Report</body></html>');
        $originalReport = $report->refresh()->getAttributes();
        $root = User::factory()->create(['role' => 'root']);

        $this->actingAs($root)->get(route('monitoring-reports.show', $report))
            ->assertOk()->assertSee('Destinatari email report')->assertSee('Branding Business Insight')
            ->assertSee('Agente di monitoraggio')->assertSee('main@example.com')->assertSee('Apri Business Insight');

        $this->patch(route('monitoring-reports.customer-settings', $report), [
            'section' => 'recipients', 'audit_recipients' => 'extra@example.com', 'report_send_day_default' => 12,
            'name' => 'Unauthorized change', 'agent_monitoring_enabled' => false,
        ])->assertRedirect(route('monitoring-reports.show', $report));

        $this->assertSame('extra@example.com', $customer->fresh()->audit_recipients);
        $this->assertSame(12, $customer->fresh()->report_send_day_default);
        $this->assertSame('main@example.com', $customer->fresh()->email);
        $this->assertTrue($customer->fresh()->agent_monitoring_enabled);
        $this->assertSame($customer->name, $customer->fresh()->name);
        $this->assertSame($originalReport, $report->fresh()->getAttributes());
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('monitoring_reports', 1);
    }

    public function test_branding_uses_customer_storage_and_leaves_recipients_and_workflow_unchanged(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create(['audit_recipients' => 'existing@example.com']);
        $report = MonitoringReport::factory()->create(['customer_id' => $customer->id]);
        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->patch(route('monitoring-reports.customer-settings', $report), [
                'section' => 'branding', 'brand_display_name' => 'Company report',
                'brand_primary_color' => '123abc', 'brand_logo' => UploadedFile::fake()->createWithContent('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a9XkAAAAASUVORK5CYII=')),
                'audit_recipients' => 'ignored@example.com',
            ])->assertRedirect(route('monitoring-reports.show', $report));
        $customer->refresh();
        $this->assertSame('Company report', $customer->brand_display_name);
        $this->assertSame('#123abc', $customer->brand_primary_color);
        $this->assertSame('existing@example.com', $customer->audit_recipients);
        Storage::disk('local')->assertExists($customer->brand_logo_path);
        $this->assertSame('draft', $report->fresh()->status);
        $this->patch(route('monitoring-reports.customer-settings', $report), [
            'section' => 'branding', 'remove_brand_logo' => 1,
        ])->assertRedirect();
        $this->assertNull($customer->fresh()->brand_logo_path);
    }

    public function test_viewers_cannot_edit_and_customer_edit_permission_alone_cannot_access_report_settings(): void
    {
        $report = MonitoringReport::factory()->create();
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('monitoring_reports.view');
        $this->actingAs($viewer)->get(route('monitoring-reports.show', $report))
            ->assertOk()->assertDontSee('Salva branding')->assertDontSee('Salva destinatari');
        $this->patch(route('monitoring-reports.customer-settings', $report), [
            'section' => 'branding', 'brand_display_name' => 'Forbidden',
        ])->assertForbidden();
        $editor = User::factory()->create(['role' => 'user']);
        $editor->givePermissionTo('clients.edit');
        $this->actingAs($editor)->patch(route('monitoring-reports.customer-settings', $report), [
            'section' => 'recipients', 'audit_recipients' => 'blocked@example.com',
        ])->assertForbidden();
        $this->assertNull($report->customer->fresh()->brand_display_name);
    }

    public function test_invalid_settings_are_rejected_without_changing_the_customer(): void
    {
        $report = MonitoringReport::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'root']))
            ->patch(route('monitoring-reports.customer-settings', $report), [
                'section' => 'branding', 'brand_primary_color' => 'invalid', 'brand_contact_email' => 'invalid',
            ])->assertSessionHasErrors(['brand_primary_color', 'brand_contact_email']);
        $this->patch(route('monitoring-reports.customer-settings', $report), [
            'section' => 'recipients', 'report_send_day_default' => 31,
        ])->assertSessionHasErrors('report_send_day_default');
        $this->assertNull($report->customer->fresh()->brand_primary_color);
    }
}
