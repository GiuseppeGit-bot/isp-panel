<?php

namespace Tests\Feature;

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Support\BusinessInsightArchiver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalyticsSnapshotIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-analytics-integration-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_business_insight_generation_creates_and_updates_one_snapshot(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'PC-01',
            'hostname' => 'PC-01',
            'platform' => 'windows',
        ]);
        $machineReport = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => 'PC-01'],
            'status' => 'ok',
            'generated_at' => '2026-09-10 10:00:00',
        ]);

        $report = app(UpdateMonthlyMonitoringReport::class)->execute($customer, $machineReport);
        $firstSnapshot = AnalyticsSnapshot::query()->where('customer_id', $customer->id)->sole();
        $firstDocument = app(BusinessInsightArchiver::class)->readArchivedHtml($report);

        $report->refresh();
        $report->period_start = '2026-09-01';
        app(UpdateMonthlyMonitoringReport::class)->regenerate($report);

        $secondSnapshot = AnalyticsSnapshot::query()->where('customer_id', $customer->id)->sole();
        $secondDocument = app(BusinessInsightArchiver::class)->readArchivedHtml($report->fresh());

        $this->assertSame($firstSnapshot->id, $secondSnapshot->id);
        $this->assertSame(1, AnalyticsSnapshot::query()->where('customer_id', $customer->id)->count());
        $this->assertSame('business-insight-generation', $secondSnapshot->source);
        $this->assertNotNull($firstDocument);
        $this->assertNotNull($secondDocument);
    }
}
