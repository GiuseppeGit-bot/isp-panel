<?php

namespace App\Support\Analytics;

final class DigitalActivitySection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('digital_activity')) {
            return null;
        }

        $activity = $context->currentKpis['activity'] ?? null;

        return is_array($activity) && ($activity['average'] ?? null) !== null ? $activity : null;
    }
}
