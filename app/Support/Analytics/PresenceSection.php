<?php

namespace App\Support\Analytics;

final class PresenceSection implements AnalyticsSection
{
    public function build(AnalyticsContext $context): ?array
    {
        if (! $context->isEnabled('presence')) {
            return null;
        }

        $presence = $context->currentKpis['presence'] ?? null;

        return is_array($presence) && $presence !== [] ? $presence : null;
    }
}
