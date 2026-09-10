<?php

namespace App\Support\Analytics;

final class DigitalActivityAnalyticsProvider
{
    /** @return array<string, mixed>|null */
    public function provide(AnalyticsContext $context): ?array
    {
        $data = $context->currentKpis['activity'] ?? null;

        return is_array($data) && ($data['average'] ?? null) !== null ? $data : null;
    }
}
