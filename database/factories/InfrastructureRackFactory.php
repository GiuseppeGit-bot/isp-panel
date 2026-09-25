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
    protected $model = InfrastructureRack::class;

    public function definition(): array
    {
        return [
            'infra_pop_id' => InfrastructurePop::factory(),
            'name' => 'Rack '.fake()->unique()->bothify('??-###'),
            'rack_units' => 42,
            'status' => 'active',
        ];
    }
}
