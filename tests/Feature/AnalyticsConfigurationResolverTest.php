<?php

namespace Tests\Feature;

use App\Models\AnalyticsSectionConfiguration;
use App\Models\Customer;
use App\Support\Analytics\AnalyticsConfigurationResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsConfigurationResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_configuration_enables_known_sections(): void
    {
        $configuration = app(AnalyticsConfigurationResolver::class)->resolve(Customer::factory()->create());

        $this->assertTrue($configuration['historical_trend']);
        $this->assertTrue($configuration['monthly_comparison']);
        // 10, non più 8: 'details'/'notes' aggiunte il 16/09/2026 (un
        // interruttore per ciascun riquadro cliccabile del report, non
        // solo "Attività digitale" - vedi print.blade.php).
        $this->assertCount(10, $configuration);
        $this->assertArrayHasKey('details', $configuration);
        $this->assertArrayHasKey('notes', $configuration);
    }

    public function test_global_configuration_applies_to_customers_without_an_override(): void
    {
        AnalyticsSectionConfiguration::query()->create([
            'section_key' => 'historical_trend',
            'enabled' => false,
        ]);

        $configuration = app(AnalyticsConfigurationResolver::class)->resolve(Customer::factory()->create());

        $this->assertFalse($configuration['historical_trend']);
    }

    public function test_customer_override_has_priority_over_global_configuration(): void
    {
        $customer = Customer::factory()->create();
        AnalyticsSectionConfiguration::query()->create([
            'section_key' => 'historical_trend',
            'enabled' => false,
        ]);
        AnalyticsSectionConfiguration::query()->create([
            'customer_id' => $customer->id,
            'section_key' => 'historical_trend',
            'enabled' => true,
        ]);

        $configuration = app(AnalyticsConfigurationResolver::class)->resolve($customer);

        $this->assertTrue($configuration['historical_trend']);
    }
}
