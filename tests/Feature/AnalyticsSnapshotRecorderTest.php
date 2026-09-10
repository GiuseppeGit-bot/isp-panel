<?php

namespace Tests\Feature;

use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\AnalyticsSnapshotRecorder;
use App\Support\Analytics\HealthAnalyticsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsSnapshotRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_first_snapshot_from_provider_data(): void
    {
        $customer = Customer::factory()->create();
        $context = new AnalyticsContext(
            customer: $customer,
            periodStart: now()->setDate(2026, 9, 15),
            periodEnd: now()->setDate(2026, 9, 30),
            currentKpis: ['pc_status' => ['total' => 10, 'ok' => 9]],
        );
        $health = app(HealthAnalyticsProvider::class)->provide($context);

        $snapshot = app(AnalyticsSnapshotRecorder::class)->record(
            $customer,
            $context->periodStart,
            ['health' => $health],
            'analytics-provider',
            'analytics-v1',
        );

        $this->assertSame($customer->id, $snapshot->customer_id);
        $this->assertSame('2026-09-01', $snapshot->period_start->toDateString());
        $this->assertSame(['health' => ['total' => 10, 'ok' => 9]], $snapshot->metrics);
    }

    public function test_recording_the_same_customer_period_updates_without_duplicates(): void
    {
        $customer = Customer::factory()->create();
        $recorder = app(AnalyticsSnapshotRecorder::class);

        $first = $recorder->record($customer, now()->setDate(2026, 9, 1), ['health' => 80]);
        $second = $recorder->record($customer, now()->setDate(2026, 9, 25), ['health' => 90]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, AnalyticsSnapshot::query()->where('customer_id', $customer->id)->count());
        $this->assertSame(['health' => 90], $second->fresh()->metrics);
    }

    public function test_snapshots_are_isolated_between_customers_and_periods(): void
    {
        $firstCustomer = Customer::factory()->create();
        $secondCustomer = Customer::factory()->create();
        $recorder = app(AnalyticsSnapshotRecorder::class);

        $recorder->record($firstCustomer, now()->setDate(2026, 9, 1), ['health' => 90]);
        $recorder->record($firstCustomer, now()->setDate(2026, 10, 1), ['health' => 92]);
        $recorder->record($secondCustomer, now()->setDate(2026, 9, 1), ['health' => 70]);

        $this->assertSame(3, AnalyticsSnapshot::query()->count());
    }
}
