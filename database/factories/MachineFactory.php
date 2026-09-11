<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Machine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Machine>
 */
class MachineFactory extends Factory
{
    protected $model = Machine::class;

    public function definition(): array
    {
        $machineId = 'DESKTOP-'.strtoupper(fake()->bothify('???####'));

        return [
            'customer_id' => Customer::factory(),
            'machine_id' => $machineId,
            'hostname' => $machineId,
            'os' => 'Windows 11 Pro',
            'platform' => 'windows',
            'status' => 'pending',
            'last_seen_at' => null,
            'last_heartbeat_at' => null,
            'last_report_at' => null,
            'license_valid' => true,
            'is_online' => false,
        ];
    }
}
