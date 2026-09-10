<?php

namespace Database\Factories;

use App\Models\IpBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpBlock>
 */
class IpBlockFactory extends Factory
{
    protected $model = IpBlock::class;

    public function definition(): array
    {
        $octet = fake()->numberBetween(10, 250);

        return [
            'name' => 'Blocco '.fake()->city(),
            'cidr' => "79.16.{$octet}.0/24",
            'type' => 'public',
            'description' => fake()->boolean(40) ? fake()->sentence() : null,
        ];
    }
}
