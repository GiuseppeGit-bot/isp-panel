<?php

namespace App\Support\Analytics;

final class HistoricalTrendBuilder
{
    public function __construct(private readonly int $maxPoints = 12) {}

    /**
     * @return array<string, list<array{period_start: string|null, value: float}>
     */
    public function build(AnalyticsContext $context): ?array
    {
        if (count($context->historicalSnapshots) < 2) {
            return null;
        }

        $snapshots = array_slice($context->historicalSnapshots, -$this->maxPoints);
        $series = [];

        foreach ($snapshots as $snapshot) {
            $metrics = $snapshot['metrics'] ?? $snapshot;
            $period = $snapshot['period_start'] ?? null;

            foreach ($metrics as $category => $values) {
                if (! is_array($values)) {
                    continue;
                }

                foreach ($values as $metric => $value) {
                    if (! is_numeric($value)) {
                        continue;
                    }

                    $series[$category.'.'.$metric][] = [
                        'period_start' => $period,
                        'value' => (float) $value,
                    ];
                }
            }
        }

        return $series === [] ? null : $series;
    }
}
