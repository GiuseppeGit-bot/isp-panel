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
        // 8, non più 9: la chiave "network" è stata rimossa insieme alla
        // raccolta dispositivi di rete dal Business Insight (commit
        // 2a9ec52, "Remove network device collection from Business
        // Insight") - questo test era rimasto non aggiornato.
        $this->assertCount(8, $configuration);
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
