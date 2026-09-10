<?php

namespace Tests\Unit\Analytics;

use App\Models\Customer;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\BusinessInsightSectionPipeline;
use Tests\TestCase;

class BusinessInsightSectionPipelineTest extends TestCase
{
    public function test_pipeline_returns_only_sections_with_data_and_enabled_configuration(): void
    {
        $context = new AnalyticsContext(
            customer: Customer::factory()->make(),
            periodStart: now()->startOfMonth(),
            periodEnd: now()->endOfMonth(),
            currentKpis: [
                'pc_status' => ['total' => 3, 'ok' => 3],
                'security' => ['problems' => 0],
                'activity' => ['average' => 4.2],
                'presence' => [['user' => 'Mario']],
                'network' => [['name' => 'Switch']],
            ],
            configuration: ['security' => false],
        );

        $sections = app(BusinessInsightSectionPipeline::class)->build($context);

        $this->assertArrayHasKey('executive_dashboard', $sections);
        $this->assertArrayHasKey('health_score', $sections);
        $this->assertArrayHasKey('digital_activity', $sections);
        $this->assertArrayHasKey('presence', $sections);
        $this->assertArrayHasKey('network', $sections);
        $this->assertArrayNotHasKey('security', $sections);
    }

    public function test_pipeline_omits_empty_sections(): void
    {
        $context = new AnalyticsContext(
            customer: Customer::factory()->make(),
            periodStart: now()->startOfMonth(),
            periodEnd: now()->endOfMonth(),
        );

        $this->assertSame([], app(BusinessInsightSectionPipeline::class)->build($context));
    }
}
