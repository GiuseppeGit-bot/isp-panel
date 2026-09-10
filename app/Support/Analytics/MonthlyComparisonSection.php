<?php

namespace App\Support\Analytics;

final class MonthlyComparisonSection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('monthly_comparison') || $context->historicalSnapshots === []) {
            return null;
        }

        $latest = $context->historicalSnapshots[count($context->historicalSnapshots) - 1] ?? null;
        $latestPeriod = $latest['period_start'] ?? null;
        $currentPeriod = $context->periodStart->toDateString();
        $previous = $latestPeriod === $currentPeriod
            ? ($context->historicalSnapshots[count($context->historicalSnapshots) - 2] ?? null)
            : $latest;
        $previous = $previous['metrics'] ?? $previous;
        $comparison = [];

        foreach ($context->currentKpis as $key => $current) {
            $old = $previous[$key] ?? null;
            if (! is_array($current) || ! is_array($old)) {
                continue;
            }

            $deltas = [];
            foreach ($current as $metric => $value) {
                $previousValue = $old[$metric] ?? null;
                if (is_numeric($value) && is_numeric($previousValue)) {
                    $deltas[$metric] = (float) $value - (float) $previousValue;
                }
            }

            if ($deltas !== []) {
                $comparison[$key] = $deltas;
            }
        }

        return $comparison === [] ? null : $comparison;
    }
}
