<?php

namespace Database\Factories;

use App\Models\InfrastructureNode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureNode>
 */
class InfrastructureNodeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('NODO-###')),
            'name' => 'Nodo '.fake()->city(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
            'latitude' => fake()->latitude(36, 47),
            'longitude' => fake()->longitude(7, 19),
            'status' => 'active',
            'notes' => null,
        ];
    }
}
