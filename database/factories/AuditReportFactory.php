<?php

namespace Database\Factories;

use App\Models\AuditReport;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditReport>
 */
class AuditReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $generatedAt = fake()->dateTimeBetween('-2 months', 'now');

        return [
            'customer_id' => Customer::factory(),
            'generated_at' => $generatedAt,
            'email_sent_at' => $generatedAt,
            'received_at' => $generatedAt,
            'modules_run' => ['zabbix'],
            'active_problems_count' => fake()->numberBetween(0, 5),
            'ssl_warning_count' => 0,
            'ssl_error_count' => 0,
            'spf_missing' => false,
            'dmarc_missing' => false,
            'dnsbl_listed_count' => 0,
        ];
    }

    /**
     * Invio email fallito: nessun email_sent_at, presente il motivo.
     */
    public function emailFailed(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_sent_at' => null,
            'email_send_error' => 'Connessione SMTP rifiutata',
        ]);
    }
}
