<?php

namespace App\Support\Analytics;

final class HistoricalTrendSection implements AnalyticsSection
{
    public function __construct(private readonly HistoricalTrendBuilder $builder) {}

    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('historical_trend')) {
            return null;
        }

        return $this->builder->build($context);
    }
}
