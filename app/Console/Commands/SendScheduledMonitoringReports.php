<?php

namespace App\Console\Commands;

use App\Actions\SendMonitoringReport;
use App\Models\MonitoringReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('monitoring-reports:send-scheduled')]
#[Description('Invia i report mensili approvati e autorizzati per la data programmata')]
class SendScheduledMonitoringReports extends Command
{
    public function handle(SendMonitoringReport $sendReport): int
    {
        $sent = 0;
        $failed = 0;

        MonitoringReport::query()
            ->where('status', 'approved')
            ->whereNotNull('auto_send_authorized_by')
            ->whereNotNull('scheduled_send_at')
            ->where('scheduled_send_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', now()))
            ->with('autoSendAuthorizer')
            ->orderBy('id')
            ->chunkById(50, function ($reports) use ($sendReport, &$sent, &$failed): void {
                foreach ($reports as $report) {
                    try {
                        $sendReport->execute($report, $report->autoSendAuthorizer);
                        $sent++;
                    } catch (Throwable $exception) {
                        $failed++;
                        $this->error("Report #{$report->id}: {$exception->getMessage()}");
                    }
                }
            });

        $this->info("Report inviati: {$sent}; errori: {$failed}");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
