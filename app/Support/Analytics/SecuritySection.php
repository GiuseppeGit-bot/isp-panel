<?php

namespace App\Support\Analytics;

final class SecuritySection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('security')) {
            return null;
        }

        $security = $context->currentKpis['security'] ?? null;

        return is_array($security) && $security !== [] ? $security : null;
    }
}
