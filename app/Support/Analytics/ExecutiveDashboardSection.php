<?php

namespace App\Support\Analytics;

final class ExecutiveDashboardSection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('executive_dashboard')) {
            return null;
        }

        return $context->currentKpis !== [] ? $context->currentKpis : null;
    }
}
