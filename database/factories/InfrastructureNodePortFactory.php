<?php

namespace Database\Factories;

use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureNodePort>
 */
class InfrastructureNodePortFactory extends Factory
{
    protected $model = InfrastructureNodePort::class;

    public function definition(): array
    {
        return [
            'infrastructure_node_id' => InfrastructureNode::factory(),
            'name' => 'eth'.fake()->unique()->numberBetween(1, 99999),
            'port_type' => 'sfp_plus',
            'speed_mbps' => 10000,
            'status' => 'enabled',
        ];
    }
}
