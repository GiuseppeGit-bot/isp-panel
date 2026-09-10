<?php

namespace App\Support\Analytics;

interface AnalyticsSection
{
    /** @return array<string, mixed>|null */
    public function build(AnalyticsContext $context): ?array;
}
