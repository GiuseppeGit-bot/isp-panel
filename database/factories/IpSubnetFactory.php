<?php

namespace Database\Factories;

use App\Models\IpBlock;
use App\Models\IpSubnet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpSubnet>
 */
class IpSubnetFactory extends Factory
{
    protected $model = IpSubnet::class;

    public function definition(): array
    {
        $third = fake()->numberBetween(0, 254);

        return [
            'ip_block_id' => IpBlock::factory(),
            'cidr' => "79.16.100.{$third}/29",
            'gateway' => "79.16.100.{$third}",
            'vlan_id' => fake()->numberBetween(100, 400),
            'description' => null,
        ];
    }
}
