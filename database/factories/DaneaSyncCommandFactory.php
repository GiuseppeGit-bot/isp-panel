<?php

namespace Database\Factories;

use App\Models\DaneaSyncCommand;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DaneaSyncCommand>
 */
class DaneaSyncCommandFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'requested_by' => User::factory(),
            'status' => 'pending',
            'requested_at' => now(),
        ];
    }
}
