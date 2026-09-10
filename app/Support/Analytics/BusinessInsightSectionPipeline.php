<?php

namespace App\Support\Analytics;

final class BusinessInsightSectionPipeline
{
    /** @var list<AnalyticsSection> */
    private array $sections;

    public function __construct()
    {
        $this->sections = [
            new ExecutiveDashboardSection,
            new ExecutiveSummarySection,
            new HealthScoreSection,
            new SecuritySection,
            new DigitalActivitySection,
            new PresenceSection,
            new NetworkSection,
            new MonthlyComparisonSection,
            app(HistoricalTrendSection::class),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public function build(AnalyticsContext $context): array
    {
        $results = [];

        foreach ($this->sections as $section) {
            $result = $section->build($context);
            if ($result !== null) {
                $results[$this->keyFor($section)] = $result;
            }
        }

        return $results;
    }

    private function keyFor(AnalyticsSection $section): string
    {
        return match (true) {
            $section instanceof ExecutiveDashboardSection => 'executive_dashboard',
            $section instanceof ExecutiveSummarySection => 'executive_summary',
            $section instanceof HealthScoreSection => 'health_score',
            $section instanceof SecuritySection => 'security',
            $section instanceof DigitalActivitySection => 'digital_activity',
            $section instanceof PresenceSection => 'presence',
            $section instanceof NetworkSection => 'network',
            $section instanceof MonthlyComparisonSection => 'monthly_comparison',
            $section instanceof HistoricalTrendSection => 'historical_trend',
        };
    }
}
