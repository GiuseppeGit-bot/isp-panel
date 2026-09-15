<?php

namespace App\Console\Commands;

use App\Models\RelayImportFailure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Debug mirato "Recupero dati arretrati" (15/09/2026, richiesto
 * esplicitamente): visibilità su quali report relay stanno fallendo
 * l'importazione ripetutamente - senza questo comando l'unico modo per
 * saperlo era grep sui log. Mostra sia i tentativi ancora in corso (non
 * ancora in quarantena) sia quelli già quarantinati (report grezzo salvato
 * su disco, non perso, ma fuori dal flusso automatico).
 *
 * Uso: php artisan relay:import-failures
 */
#[Signature('relay:import-failures {--quarantined-only : Mostra solo i report già messi in quarantena}')]
#[Description('Elenca i report relay che stanno fallendo (o hanno fallito) ripetutamente l\'importazione nel gestionale')]
class RelayImportFailuresReport extends Command
{
    public function handle(): int
    {
        $query = RelayImportFailure::query()->orderByDesc('updated_at');
        if ($this->option('quarantined-only')) {
            $query->whereNotNull('quarantined_at');
        }

        $failures = $query->get();
        if ($failures->isEmpty()) {
            $this->info('Nessun report relay in errore ripetuto al momento.');

            return self::SUCCESS;
        }

        $this->table(
            ['UUID', 'Machine ID', 'Tentativi', 'Ultimo errore', 'Quarantinato il', 'File quarantena'],
            $failures->map(fn (RelayImportFailure $failure): array => [
                $failure->relay_uuid,
                $failure->machine_id ?? 'N/D',
                $failure->attempts,
                str($failure->last_error)->limit(80),
                $failure->quarantined_at?->toDateTimeString() ?? '—',
                $failure->quarantined_payload_path ?? '—',
            ])->all()
        );

        $stillRetrying = $failures->whereNull('quarantined_at')->count();
        $quarantined = $failures->whereNotNull('quarantined_at')->count();
        $this->line("In ritentativo: {$stillRetrying} · In quarantena: {$quarantined}");

        return self::SUCCESS;
    }
}
