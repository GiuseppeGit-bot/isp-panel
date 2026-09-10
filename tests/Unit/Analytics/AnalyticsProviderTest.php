<?php

namespace Tests\Unit\Analytics;

use App\Models\Customer;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\DigitalActivityAnalyticsProvider;
use App\Support\Analytics\HealthAnalyticsProvider;
use App\Support\Analytics\NetworkAnalyticsProvider;
use App\Support\Analytics\PresenceAnalyticsProvider;
use App\Support\Analytics\SecurityAnalyticsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_contains_only_structured_data_and_defaults_sections_to_enabled(): void
    {
        $context = new AnalyticsContext(
            customer: Customer::factory()->create(),
            periodStart: now()->startOfMonth(),
            periodEnd: now()->endOfMonth(),
            currentKpis: ['health' => ['total' => 3]],
        );

        $this->assertSame(['health' => ['total' => 3]], $context->currentKpis);
        $this->assertTrue($context->isEnabled('health_score'));
        $this->assertSame([], $context->historicalSnapshots);
    }

    public function test_providers_return_data_only_when_their_domain_data_is_available(): void
    {
        $context = new AnalyticsContext(
            customer: Customer::factory()->create(),
            periodStart: now()->startOfMonth(),
            periodEnd: now()->endOfMonth(),
            currentKpis: [
                'pc_status' => ['total' => 2, 'ok' => 2],
                'security' => ['problems' => 1],
                'activity' => ['average' => 4.5],
                'presence' => [['user' => 'Mario', 'hours' => 8]],
                'network' => [['name' => 'Switch', 'status_tier' => 'ok']],
            ],
        );

        $this->assertSame(['total' => 2, 'ok' => 2], app(HealthAnalyticsProvider::class)->provide($context));
        $this->assertSame(['problems' => 1], app(SecurityAnalyticsProvider::class)->provide($context));
        $this->assertSame(['average' => 4.5], app(DigitalActivityAnalyticsProvider::class)->provide($context));
        $this->assertSame([['user' => 'Mario', 'hours' => 8]], app(PresenceAnalyticsProvider::class)->provide($context));
        $this->assertSame([['name' => 'Switch', 'status_tier' => 'ok']], app(NetworkAnalyticsProvider::class)->provide($context));
    }

    public function test_providers_return_null_instead_of_empty_sections(): void
    {
        $context = new AnalyticsContext(
            customer: Customer::factory()->create(),
            periodStart: now()->startOfMonth(),
            periodEnd: now()->endOfMonth(),
        );

        $this->assertNull(app(HealthAnalyticsProvider::class)->provide($context));
        $this->assertNull(app(SecurityAnalyticsProvider::class)->provide($context));
        $this->assertNull(app(DigitalActivityAnalyticsProvider::class)->provide($context));
        $this->assertNull(app(PresenceAnalyticsProvider::class)->provide($context));
        $this->assertNull(app(NetworkAnalyticsProvider::class)->provide($context));
    }
}
