<?php

namespace App\Support\Analytics;

final class NetworkSection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('network')) {
            return null;
        }

        $network = $context->currentKpis['network'] ?? null;

        return is_array($network) && $network !== [] ? $network : null;
    }
}
