<?php

namespace Database\Factories;

use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalyticsSnapshot>
 */
class AnalyticsSnapshotFactory extends Factory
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
            'period_start' => now()->startOfMonth()->toDateString(),
            'metrics' => ['digital_health_score' => 87],
            'source' => 'test',
            'engine_version' => 'analytics-v1',
        ];
    }
}
