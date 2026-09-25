<?php

namespace Database\Factories;

use App\Models\InfrastructureLink;
use App\Models\InfrastructurePop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InfrastructureLink>
 */
class InfrastructureLinkFactory extends Factory
{
    protected $model = InfrastructureLink::class;

    public function definition(): array
    {
        return [
            'source_pop_id' => InfrastructurePop::factory(),
            'destination_pop_id' => InfrastructurePop::factory(),
            'name' => 'LNK-'.fake()->unique()->numerify('####'),
            'medium' => 'fiber',
            'capacity_mbps' => 10000,
            'status' => 'active',
        ];
    }
}
