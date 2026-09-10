<?php

namespace App\Support\Analytics;

final class SecurityAnalyticsProvider
{
    /** @return array<string, mixed>|null */
    public function provide(AnalyticsContext $context): ?array
    {
        $data = $context->currentKpis['security'] ?? null;

        return is_array($data) && $data !== [] ? $data : null;
    }
}
