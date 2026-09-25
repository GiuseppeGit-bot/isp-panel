<?php

namespace Database\Factories;

use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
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
            'source_node_id' => InfrastructureNode::factory(),
            'target_node_id' => InfrastructureNode::factory(),
            'link_type' => 'fiber',
            'status' => 'active',
        ];
    }
}
