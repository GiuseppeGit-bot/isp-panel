<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MachineReport>
 */
class MachineReportFactory extends Factory
{
    protected $model = MachineReport::class;

    public function definition(): array
    {
        return [
            'relay_uuid' => fake()->uuid(),
            'customer_id' => Customer::factory(),
            'machine_id' => Machine::factory(),
            'report_type' => 'periodic',
            'status' => 'received',
            'payload' => ['ram_used_percent_avg' => 42],
            'pdf_path' => null,
            'summary' => [],
            'severity' => null,
            'generated_at' => now(),
            'relay_received_at' => now(),
        ];
    }
}
