<?php

namespace Tests\Unit\Analytics;

use App\Models\Customer;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\HistoricalTrendBuilder;
use Tests\TestCase;

class HistoricalTrendBuilderTest extends TestCase
{
    public function test_it_returns_null_with_fewer_than_two_snapshots(): void
    {
        $context = new AnalyticsContext(Customer::factory()->make(), now()->startOfMonth(), now()->endOfMonth(), [], [
            ['period_start' => '2026-09-01', 'metrics' => ['health' => ['score' => 80]]],
        ]);

        $this->assertNull((new HistoricalTrendBuilder)->build($context));
    }

    public function test_it_builds_two_and_five_point_series_in_chronological_order(): void
    {
        $snapshots = [];
        for ($month = 1; $month <= 5; $month++) {
            $snapshots[] = [
                'period_start' => sprintf('2026-%02d-01', $month),
                'metrics' => ['health' => ['score' => $month * 10], 'security' => ['score' => null]],
            ];
        }

        $context = new AnalyticsContext(Customer::factory()->make(), now()->startOfMonth(), now()->endOfMonth(), [], $snapshots);
        $trend = (new HistoricalTrendBuilder)->build($context);

        $this->assertCount(5, $trend['health.score']);
        $this->assertSame('2026-01-01', $trend['health.score'][0]['period_start']);
        $this->assertSame(50.0, $trend['health.score'][4]['value']);
        $this->assertArrayNotHasKey('security.score', $trend);
    }

    public function test_it_limits_the_series_to_the_latest_twelve_snapshots(): void
    {
        $snapshots = [];
        for ($month = 1; $month <= 18; $month++) {
            $snapshots[] = [
                'period_start' => now()->startOfYear()->addMonths($month - 1)->toDateString(),
                'metrics' => ['health' => ['score' => $month]],
            ];
        }

        $context = new AnalyticsContext(Customer::factory()->make(), now()->startOfMonth(), now()->endOfMonth(), [], $snapshots);
        $trend = (new HistoricalTrendBuilder)->build($context);

        $this->assertCount(12, $trend['health.score']);
        $this->assertSame(7.0, $trend['health.score'][0]['value']);
        $this->assertSame(18.0, $trend['health.score'][11]['value']);
    }
}
