<?php

namespace App\Support\Analytics;

final class HealthScoreSection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('health_score')) {
            return null;
        }

        $health = $context->currentKpis['pc_status'] ?? null;

        return is_array($health) && ($health['total'] ?? 0) > 0 ? $health : null;
    }
}
