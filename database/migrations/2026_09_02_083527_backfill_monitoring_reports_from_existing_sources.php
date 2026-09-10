<?php

use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\AuditReport;
use App\Models\MachineReport;
use App\Models\SystemAlert;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $updateMonthlyReport = app(UpdateMonthlyMonitoringReport::class);

        AuditReport::query()->with('customer')->chunkById(100, function ($reports) use ($updateMonthlyReport): void {
            foreach ($reports as $report) {
                $updateMonthlyReport->execute($report->customer, $report);
                if ((int) $report->active_problems_count > 0) {
                    SystemAlert::query()->firstOrCreate(
                        ['source_type' => $report->getMorphClass(), 'source_id' => $report->id],
                        [
                            'customer_id' => $report->customer_id,
                            'severity' => 'warning',
                            'title' => 'Problemi Zabbix rilevati',
                            'message' => "{$report->active_problems_count} problemi attivi rilevati dall'audit.",
                            'detected_at' => $report->generated_at ?? $report->created_at,
                        ],
                    );
                }
            }
        });

        MachineReport::query()->with(['customer', 'machine'])->chunkById(100, function ($reports) use ($updateMonthlyReport): void {
            foreach ($reports as $report) {
                $updateMonthlyReport->execute($report->customer, $report);
                if (in_array($report->severity, ['warning', 'critical'], true)) {
                    $machineName = $report->machine?->hostname ?: $report->machine?->machine_id ?: 'Macchina';
                    SystemAlert::query()->firstOrCreate(
                        ['source_type' => $report->getMorphClass(), 'source_id' => $report->id],
                        [
                            'customer_id' => $report->customer_id,
                            'machine_id' => $report->machine_id,
                            'severity' => $report->severity,
                            'title' => $report->severity === 'critical' ? 'Report macchina critico' : 'Report macchina in warning',
                            'message' => "{$machineName} ha inviato un report con stato {$report->severity}.",
                            'detected_at' => $report->generated_at ?? $report->created_at,
                        ],
                    );
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Le tabelle vengono eliminate dalle migration precedenti durante il rollback.
    }
};
