<?php

namespace Database\Factories;

use App\Models\InfrastructurePop;
use App\Models\NetworkAccessServer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NetworkAccessServer>
 */
class NetworkAccessServerFactory extends Factory
{
    protected $model = NetworkAccessServer::class;

    public function definition(): array
    {
        return [
            'infra_pop_id' => InfrastructurePop::factory(),
            'code' => 'BRAS-'.fake()->unique()->numerify('####'),
            'name' => 'BRAS '.fake()->unique()->numerify('####'),
            'device_type' => 'mikrotik',
            'status' => 'active',
        ];
    }
}
