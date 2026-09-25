<?php

namespace Database\Factories;

use App\Models\InfrastructureNode;
use App\Models\InfrastructurePop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructurePop>
 */
class InfrastructurePopFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'infrastructure_node_id' => InfrastructureNode::factory(),
            'code' => strtoupper(fake()->unique()->bothify('POP-###')),
            'name' => 'POP '.fake()->city(),
            'status' => 'active',
            'power_capacity_kw' => fake()->randomFloat(2, 1, 40),
            'notes' => null,
        ];
    }
}
