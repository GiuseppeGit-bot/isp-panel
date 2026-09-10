<?php

namespace App\Actions;

use App\Models\AuditReport;
use App\Models\MachineReport;
use App\Models\MonitoringReport;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * "Archivia dati grezzi": con la scansione completa ogni 3 ore (invece di
 * una volta al mese) i MachineReport/AuditReport sorgente si accumulano
 * molto più in fretta, e nessun comando li cancella mai da solo (verificato:
 * nessuna pulizia automatica esiste) - richiesto esplicitamente un modo per
 * liberare spazio in modo controllato, MAI automatico.
 *
 * Zippa il payload grezzo di ogni fonte elencata in
 * MonitoringReport::source_data['sources'], salva lo zip, e SOLO DOPO
 * cancella quelle righe sorgente. Il report finale (content/html, quello
 * che il tecnico vede/invia) non viene mai toccato - resta leggibile e
 * inviabile anche dopo l'archiviazione.
 */
class ArchiveMonitoringReportRawData
{
    public function execute(MonitoringReport $report): string
    {
        $sources = $report->source_data['sources'] ?? [];
        if ($sources === []) {
            throw new RuntimeException('Nessuna fonte grezza da archiviare per questo report.');
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'wifire-archive-').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($tempPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Impossibile creare il file zip di archiviazione.');
        }

        $machineReportIds = [];
        $auditReportIds = [];
        foreach ($sources as $key => $reference) {
            $type = $reference['type'] ?? null;
            $id = $reference['id'] ?? null;
            if ($id === null) {
                continue;
            }

            $model = match ($type) {
                MachineReport::class => MachineReport::query()->find($id),
                AuditReport::class => AuditReport::query()->find($id),
                default => null,
            };
            if ($model === null) {
                continue;
            }

            $zip->addFromString(
                str_replace([':', '\\', '/'], '-', $key).'.json',
                json_encode($model->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            );

            if ($type === MachineReport::class) {
                $machineReportIds[] = $id;
            } elseif ($type === AuditReport::class) {
                $auditReportIds[] = $id;
            }
        }

        $zip->close();

        $filename = sprintf(
            'monitoring-reports/%d/%s-%s.zip',
            $report->customer_id,
            $report->period_start->format('Y-m'),
            now()->format('YmdHis'),
        );
        Storage::disk('local')->put($filename, file_get_contents($tempPath));
        @unlink($tempPath);

        if ($machineReportIds !== []) {
            MachineReport::query()->whereIn('id', $machineReportIds)->delete();
        }
        if ($auditReportIds !== []) {
            AuditReport::query()->whereIn('id', $auditReportIds)->delete();
        }

        $report->update([
            'raw_data_archive_path' => $filename,
            'raw_data_archived_at' => now(),
        ]);

        return $filename;
    }
}
