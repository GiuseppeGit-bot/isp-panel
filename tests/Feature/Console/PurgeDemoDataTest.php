<?php

namespace Tests\Feature\Console;

use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PurgeDemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_purge_removes_customers_and_their_audit_reports_without_leaving_orphans(): void
    {
        Storage::fake('local');

        $customer = Customer::factory()->create();
        AuditReport::factory()->for($customer)->create([
            'html_path' => "audit_reports/{$customer->id}/report.html",
        ]);
        Storage::disk('local')->put("audit_reports/{$customer->id}/report.html", '<html></html>');

        $this->artisan('demo:purge', ['--force' => true])
            ->assertExitCode(0);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('audit_reports', 0);
        Storage::disk('local')->assertDirectoryEmpty('audit_reports');
    }

    public function test_purge_keeps_users_untouched(): void
    {
        $user = User::factory()->create();

        $this->artisan('demo:purge', ['--force' => true])->assertExitCode(0);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_purge_without_force_asks_for_confirmation_and_does_nothing_if_declined(): void
    {
        Customer::factory()->create();

        $this->artisan('demo:purge')
            ->expectsConfirmation('Vuoi continuare?', 'no')
            ->assertExitCode(0);

        $this->assertDatabaseCount('customers', 1);
    }
}
