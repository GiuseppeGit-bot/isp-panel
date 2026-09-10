<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerReportTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerReportTemplate>
 */
class CustomerReportTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'name' => 'Modello mensile',
            'content' => ['type' => 'doc', 'content' => []],
            'html' => '<h1>Report di monitoraggio</h1><p>Riepilogo mensile.</p>',
            'settings' => [],
        ];
    }
}
