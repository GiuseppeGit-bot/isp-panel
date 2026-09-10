<?php

namespace App\Support\Analytics;

final class PresenceAnalyticsProvider
{
    /** @return list<array<string, mixed>>|null */
    public function provide(AnalyticsContext $context): ?array
    {
        $data = $context->currentKpis['presence'] ?? null;

        return is_array($data) && $data !== [] ? $data : null;
    }
}
