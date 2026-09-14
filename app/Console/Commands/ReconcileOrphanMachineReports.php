<?php

namespace App\Console\Commands;

use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Comando una tantum (non schedulato) per sanare i report "orfani"
 * lasciati dal bug corretto in PullRelayReports::storeReport() il
 * 14/09/2026 (commit b2333e2): prima di quel fix, un crash capitato tra
 * il salvataggio del report e l'aggiornamento della macchina lasciava il
 * report salvato per sempre con la macchina mai aggiornata - e la
 * deduplicazione su relay_uuid nasconde per sempre il problema alle
 * esecuzioni successive, quindi non si sana da solo nel tempo.
 *
 * Uso: php artisan machines:reconcile-orphan-reports [--dry-run]
 */
#[Signature('machines:reconcile-orphan-reports {--dry-run : Mostra solo cosa verrebbe corretto, senza scrivere nulla}')]
#[Description('Riallinea lo stato delle macchine con il loro ultimo MachineReport, per i casi rimasti "orfani" prima del fix del 14/09/2026')]
class ReconcileOrphanMachineReports extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $fixed = 0;

        Machine::query()->chunkById(50, function ($machines) use (&$fixed, $dryRun): void {
            foreach ($machines as $machine) {
                $latestReport = MachineReport::query()
                    ->where('machine_id', $machine->id)
                    ->latest('created_at')
                    ->first();

                if ($latestReport === null) {
                    continue;
                }

                // "Orfano" = esiste un report più recente di quando la
                // macchina risulta essere stata vista l'ultima volta -
                // vuol dire che il report è stato salvato ma l'update
                // della macchina non è mai arrivato.
                $isOrphan = $machine->last_seen_at === null
                    || $latestReport->created_at->gt($machine->last_seen_at);

                if (! $isOrphan) {
                    continue;
                }

                $fixed++;
                $this->line(($dryRun ? '[dry-run] ' : '').
                    "{$machine->hostname} ({$machine->machine_id}): last_seen_at ".
                    ($machine->last_seen_at?->toDateTimeString() ?? 'mai').
                    ' -> '.$latestReport->created_at->toDateTimeString());

                if ($dryRun) {
                    continue;
                }

                DB::transaction(function () use ($machine, $latestReport): void {
                    $machine->update([
                        'status' => 'online',
                        'license_valid' => true,
                        'is_online' => true,
                        'last_seen_at' => $latestReport->created_at,
                        'last_report_at' => $latestReport->created_at,
                    ]);
                    $machine->markFullCheckCompleted($latestReport->generated_at);
                });
            }
        });

        $this->info(($dryRun ? '[dry-run] ' : '')."Macchine riallineate: {$fixed}");

        return self::SUCCESS;
    }
}
