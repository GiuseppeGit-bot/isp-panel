<?php

namespace App\Support\Analytics;

final class HealthAnalyticsProvider
{
    /** @return array<string, mixed>|null */
    public function provide(AnalyticsContext $context): ?array
    {
        $data = $context->currentKpis['pc_status'] ?? null;

        return is_array($data) && ($data['total'] ?? 0) > 0 ? $data : null;
    }
}
