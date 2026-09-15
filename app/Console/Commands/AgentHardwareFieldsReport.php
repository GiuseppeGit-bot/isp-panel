<?php

namespace App\Console\Commands;

use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Fase 3 "Test controllato del nuovo bot su tutte le macchine"
 * (15/09/2026, richiesto esplicitamente): dopo aver distribuito
 * WifireAgentInstaller.exe aggiornato e forzato una scansione completa,
 * questo comando dice - per ogni cliente o per tutti - quante macchine
 * hanno mandato un report dopo il deploy e quante hanno valorizzato i
 * nuovi campi hardware/rete (Fase 2). Nessuna scrittura: solo lettura,
 * pensato per essere lanciato più volte durante il rollout.
 *
 * Uso: php artisan agent:hardware-fields-report [--since=] [--customer=]
 */
#[Signature('agent:hardware-fields-report {--since= : Data/ora da cui considerare i report "dopo il deploy" (es. "2026-09-15 10:00"), default: oggi mezzanotte} {--customer= : ID cliente, se omesso considera tutte le macchine con licenza agente attiva}')]
#[Description('Riepilogo per la Fase 3: quante macchine hanno inviato un report dopo il deploy e quante hanno i nuovi campi hardware/rete valorizzati')]
class AgentHardwareFieldsReport extends Command
{
    public function handle(): int
    {
        $since = filled($this->option('since'))
            ? Carbon::parse((string) $this->option('since'))
            : now()->startOfDay();

        $machines = Machine::query()
            ->whereNotNull('api_token_hash')
            ->when($this->option('customer'), fn ($query) => $query->where('customer_id', $this->option('customer')))
            ->with('customer')
            ->get();

        $totalMachines = $machines->count();
        if ($totalMachines === 0) {
            $this->info('Nessuna macchina trovata con i filtri indicati.');

            return self::SUCCESS;
        }

        $rows = $machines->map(function (Machine $machine) use ($since): array {
            $report = MachineReport::query()
                ->where('machine_id', $machine->id)
                ->where('generated_at', '>=', $since)
                ->latest('generated_at')
                ->first();

            if ($report === null) {
                return [
                    'machine' => $machine->hostname ?? $machine->machine_id,
                    'customer' => $machine->customer?->name ?? 'N/D',
                    'reported' => false,
                    'network_speed' => null, 'cpu_model' => null, 'disk_type' => null, 'last_boot' => null,
                    'error' => null,
                ];
            }

            $metrics = data_get($report->payload, 'data.remote_metrics.0.value.0', []);

            return [
                'machine' => $machine->hostname ?? $machine->machine_id,
                'customer' => $machine->customer?->name ?? 'N/D',
                'reported' => true,
                'network_speed' => data_get($metrics, 'NetworkSpeedLabel') ?: (data_get($metrics, 'NetworkSpeedBps') ? 'bps senza label' : null),
                'cpu_model' => data_get($metrics, 'CpuModel'),
                'disk_type' => data_get($metrics, 'DiskTypeLabel'),
                'last_boot' => data_get($metrics, 'LastBootUpTime'),
                'error' => data_get($metrics, 'Error'),
            ];
        });

        $reported = $rows->where('reported', true);

        $this->line("Totale macchine: {$totalMachines}");
        $this->line("Report ricevuti dopo il deploy ({$since->toDateTimeString()}): {$reported->count()}/{$totalMachines}");
        $this->newLine();
        $this->line('Network speed disponibile: '.$reported->whereNotNull('network_speed')->count().'/'.$reported->count());
        $this->line('CPU model disponibile: '.$reported->whereNotNull('cpu_model')->count().'/'.$reported->count());
        $this->line('Disk type disponibile: '.$reported->whereNotNull('disk_type')->count().'/'.$reported->count());
        $this->line('LastBootUpTime disponibile: '.$reported->whereNotNull('last_boot')->count().'/'.$reported->count());

        $missing = $rows->filter(fn (array $row): bool => ! $row['reported']
            || $row['network_speed'] === null
            || $row['cpu_model'] === null
            || $row['disk_type'] === null
            || $row['last_boot'] === null);

        if ($missing->isEmpty()) {
            $this->newLine();
            $this->info('Nessuna macchina con dati mancanti.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->warn('Macchine con dati mancanti:');
        $this->table(
            ['Cliente', 'Macchina', 'Report ricevuto', 'Network', 'CPU', 'Disco', 'LastBoot', 'Errore raccolta'],
            $missing->map(fn (array $row): array => [
                $row['customer'],
                $row['machine'],
                $row['reported'] ? 'sì' : 'NO - nessun report dopo il deploy',
                $row['network_speed'] ?? 'mancante',
                $row['cpu_model'] ?? 'mancante',
                $row['disk_type'] ?? 'mancante',
                $row['last_boot'] ?? 'mancante',
                $row['error'] ?? '—',
            ])->all()
        );

        return self::SUCCESS;
    }
}
