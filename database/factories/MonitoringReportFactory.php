<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\MonitoringReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonitoringReport>
 */
class MonitoringReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'period_start' => now()->startOfMonth(),
            'period_end' => now()->endOfMonth(),
            'status' => 'draft',
            'content' => ['type' => 'doc', 'content' => []],
            'source_data' => ['sources' => []],
            'html' => '<h1>Report di monitoraggio</h1><p>Riepilogo mensile.</p>',
        ];
    }
}
