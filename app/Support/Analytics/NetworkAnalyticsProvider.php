<?php

namespace App\Support\Analytics;

final class NetworkAnalyticsProvider
{
    /** @return list<array<string, mixed>>|null */
    public function provide(AnalyticsContext $context): ?array
    {
        $data = $context->currentKpis['network'] ?? null;

        return is_array($data) && $data !== [] ? $data : null;
    }
}
