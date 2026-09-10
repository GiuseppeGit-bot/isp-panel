<?php

namespace App\Support\Analytics;

final class ExecutiveSummarySection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('executive_summary')) {
            return null;
        }

        return $context->currentKpis !== [] ? $context->currentKpis : null;
    }
}
