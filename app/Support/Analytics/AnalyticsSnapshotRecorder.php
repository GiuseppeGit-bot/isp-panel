<?php

namespace App\Support\Analytics;

use App\Models\AnalyticsSnapshot;
use App\Models\Customer;
use Carbon\CarbonInterface;

final class AnalyticsSnapshotRecorder
{
    /**
     * Salva una sola fotografia per cliente e periodo. Una nuova
     * elaborazione dello stesso periodo aggiorna lo snapshot esistente.
     *
     * @param  array<string, mixed>  $metrics
     */
    public function record(
        Customer $customer,
        CarbonInterface $periodStart,
        array $metrics,
        ?string $source = null,
        ?string $engineVersion = null,
    ): AnalyticsSnapshot {
        $month = $periodStart->copy()->startOfMonth();
        $snapshot = AnalyticsSnapshot::query()
            ->where('customer_id', $customer->id)
            ->whereDate('period_start', $month->toDateString())
            ->first();

        $attributes = [
            'metrics' => $metrics,
            'source' => $source,
            'engine_version' => $engineVersion,
        ];

        if ($snapshot === null) {
            return AnalyticsSnapshot::query()->create([
                'customer_id' => $customer->id,
                'period_start' => $month->toDateString(),
                ...$attributes,
            ]);
        }

        $snapshot->update($attributes);

        return $snapshot->fresh();
    }
}
