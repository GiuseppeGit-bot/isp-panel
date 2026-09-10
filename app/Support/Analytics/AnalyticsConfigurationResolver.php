<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsSectionConfiguration;
use App\Models\Customer;

final class AnalyticsConfigurationResolver
{
    /** @return array<string, bool> */
    public function resolve(Customer $customer): array
    {
        $global = AnalyticsSectionConfiguration::query()
            ->whereNull('customer_id')
            ->get()
            ->keyBy('section_key');
        $overrides = AnalyticsSectionConfiguration::query()
            ->where('customer_id', $customer->id)
            ->get()
            ->keyBy('section_key');

        $keys = [
            'executive_dashboard', 'executive_summary', 'health_score',
            'monthly_comparison', 'historical_trend', 'security',
            'digital_activity', 'presence', 'network',
        ];

        $configuration = [];
        foreach ($keys as $key) {
            $configuration[$key] = $overrides->has($key)
                ? (bool) $overrides->get($key)->enabled
                : ($global->has($key) ? (bool) $global->get($key)->enabled : true);
        }

        return $configuration;
    }
}
