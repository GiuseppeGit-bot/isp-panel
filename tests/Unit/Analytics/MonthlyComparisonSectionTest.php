<?php

namespace Tests\Unit\Analytics;

use App\Models\Customer;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\MonthlyComparisonSection;
use Tests\TestCase;

class MonthlyComparisonSectionTest extends TestCase
{
    public function test_it_returns_null_without_a_previous_snapshot(): void
    {
        $context = new AnalyticsContext(Customer::factory()->make(), now()->startOfMonth(), now()->endOfMonth(), ['health' => ['score' => 90]]);

        $this->assertNull((new MonthlyComparisonSection)->build($context));
    }

    public function test_it_compares_only_numeric_metrics_available_in_both_periods(): void
    {
        $context = new AnalyticsContext(
            Customer::factory()->make(),
            now()->startOfMonth(),
            now()->endOfMonth(),
            ['health' => ['score' => 90, 'coverage' => 95], 'security' => ['score' => 80]],
            [['health' => ['score' => 85], 'security' => ['score' => null]]],
        );

        $result = (new MonthlyComparisonSection)->build($context);

        $this->assertSame(['score' => 5.0], $result['health']);
        $this->assertArrayNotHasKey('coverage', $result['health']);
        $this->assertArrayNotHasKey('security', $result);
    }
}
