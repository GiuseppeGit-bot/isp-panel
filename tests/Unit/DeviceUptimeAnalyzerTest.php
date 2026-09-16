<?php

namespace Tests\Unit;

use App\Support\DeviceUptimeAnalyzer;
use Tests\TestCase;

class DeviceUptimeAnalyzerTest extends TestCase
{
    public function test_zabbix_activity_fills_uptime_when_windows_sessions_are_missing(): void
    {
        $pcDetails = [[
            'name' => 'PC-ZABBIX',
            'zabbix_activity' => [
                'hours' => 42.5,
                'daily_average' => 6.1,
                'days' => 7,
            ],
        ]];

        $merged = app(DeviceUptimeAnalyzer::class)->mergeIntoPcDetails($pcDetails, [], []);

        $this->assertSame(42.5, $merged[0]['uptime_total_hours']);
        $this->assertSame(6.1, $merged[0]['uptime_daily_average_hours']);
        $this->assertSame(7, $merged[0]['uptime_days_with_data']);
        $this->assertSame('zabbix_activity', $merged[0]['uptime_source']);
        $this->assertSame('ok', $merged[0]['uptime_tier']);
    }

    public function test_windows_sessions_keep_priority_over_zabbix_activity_for_uptime(): void
    {
        $pcDetails = [[
            'name' => 'PC-MIXED',
            'zabbix_activity' => [
                'hours' => 100.0,
                'daily_average' => 10.0,
                'days' => 10,
            ],
        ]];

        $usageDetails = [[
            'computer' => 'PC-MIXED',
            'total_hours' => 8.0,
            'daily_average_hours' => 4.0,
            'days_with_data' => 2,
        ]];

        $merged = app(DeviceUptimeAnalyzer::class)->mergeIntoPcDetails($pcDetails, [], $usageDetails);

        $this->assertSame(8.0, $merged[0]['uptime_total_hours']);
        $this->assertSame(4.0, $merged[0]['uptime_daily_average_hours']);
        $this->assertSame(2, $merged[0]['uptime_days_with_data']);
        $this->assertSame('windows_sessions', $merged[0]['uptime_source']);
    }
}
