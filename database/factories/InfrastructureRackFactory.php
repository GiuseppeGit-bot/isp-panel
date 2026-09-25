<?php

namespace Database\Factories;

use App\Models\InfrastructurePop;
use App\Models\InfrastructureRack;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureRack>
 */
class InfrastructureRackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'infrastructure_pop_id' => InfrastructurePop::factory(),
            'name' => 'Rack '.fake()->bothify('??-##'),
            'units_total' => 42,
            'units_used' => fake()->numberBetween(0, 42),
            'status' => 'active',
            'notes' => null,
        ];
    }
}
