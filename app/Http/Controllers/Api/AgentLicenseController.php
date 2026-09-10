<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AgentHeartbeatRequest;
use App\Http\Requests\AgentReportRequest;
use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentLicenseController extends Controller
{
    public function check(AgentHeartbeatRequest $request): JsonResponse
    {
        $machine = $this->machine($request);

        if (! $machine->isAgentUsable()) {
            return $this->licenseBlockedResponse($machine);
        }

        $this->markMachineOnline($machine, $request->validated());

        return response()->json([
            'active' => true,
            'status' => 'licensed',
            'customer_id' => $machine->customer_id,
            'machine_id' => $machine->machine_id,
            // L'agente chiama questo endpoint ad ogni ciclo (anche quello
            // leggero, ogni minuto): è il modo più veloce per fargli sapere
            // che deve lanciare la scansione completa, senza aspettare il
            // prossimo giro mensile - vedi Machine::shouldRunFullCheck().
            'run_full_check' => $machine->shouldRunFullCheck(),
            // Intervallo scelto dal tecnico con "manda ora i dati" - null su
            // entrambi (il caso normale) e l'agente resta sul comportamento
            // di sempre (dal primo del mese corrente ad ora).
            'full_check_period_from' => $machine->full_check_period_from?->format('Y-m-d'),
            'full_check_period_to' => $machine->full_check_period_to?->format('Y-m-d'),
            // Ogni quante ore fare la scansione di sicurezza - configurabile
            // per cliente (Customer::security_scan_interval_hours).
            'security_scan_interval_hours' => $machine->customer?->security_scan_interval_hours,
        ]);
    }

    public function heartbeat(AgentHeartbeatRequest $request): JsonResponse
    {
        $machine = $this->machine($request);

        if (! $machine->isAgentUsable()) {
            return $this->licenseBlockedResponse($machine);
        }

        $this->markMachineOnline($machine, $request->validated());

        return response()->json([
            'active' => true,
            'status' => 'ok',
            'heartbeat_received_at' => now()->toIso8601String(),
            'machine_id' => $machine->machine_id,
        ]);
    }

    public function config(Request $request): JsonResponse
    {
        $machine = $this->machine($request);

        if (! $machine->isAgentUsable()) {
            return $this->licenseBlockedResponse($machine);
        }

        return response()->json([
            'active' => true,
            'customer_id' => $machine->customer_id,
            'machine_id' => $machine->machine_id,
            'poll_interval_seconds' => data_get($machine->configuration, 'poll_interval_seconds', 300),
            'thresholds' => array_merge([
                'cpu_warning' => 80,
                'ram_warning' => 80,
                'disk_warning' => 85,
            ], data_get($machine->configuration, 'thresholds', [])),
            'collection' => data_get($machine->configuration, 'collection', []),
            'run_full_check' => $machine->shouldRunFullCheck(),
            'full_check_period_from' => $machine->full_check_period_from?->format('Y-m-d'),
            'full_check_period_to' => $machine->full_check_period_to?->format('Y-m-d'),
        ]);
    }

    public function report(AgentReportRequest $request): JsonResponse
    {
        $machine = $this->machine($request);

        if (! $machine->isAgentUsable()) {
            return $this->licenseBlockedResponse($machine);
        }

        $data = $request->validated();
        $report = MachineReport::query()->create([
            'customer_id' => $machine->customer_id,
            'machine_id' => $machine->id,
            'report_type' => $data['report_type'] ?? 'periodic',
            'status' => $data['status'] ?? 'received',
            'summary' => $data['summary'] ?? [],
            'payload' => $data['payload'],
            'severity' => $data['severity'] ?? null,
            'generated_at' => $data['generated_at'] ?? now(),
        ]);

        $this->markMachineOnline($machine, $data + ['last_report_at' => now()]);
        // Un report arrivato qui è sempre la scansione completa (monitor.ps1,
        // non il controllo leggero di attività): toglie la richiesta
        // pendente e registra il mese, vedi Machine::shouldRunFullCheck().
        $machine->markFullCheckCompleted();

        return response()->json([
            'status' => 'ok',
            'report_id' => $report->id,
            'machine_id' => $machine->machine_id,
            'received_at' => now()->toIso8601String(),
        ], 201);
    }

    private function machine(Request $request): Machine
    {
        /** @var Machine $machine */
        $machine = $request->attributes->get('agentMachine');

        return $machine;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function markMachineOnline(Machine $machine, array $data): void
    {
        $metadata = $machine->metadata ?? [];
        if (filled($data['agent_version'] ?? null)) {
            $metadata['agent_version'] = $data['agent_version'];
        }

        $machine->update([
            'hostname' => $data['hostname'] ?? $machine->hostname,
            'platform' => $data['platform'] ?? $machine->platform,
            'os' => $data['os'] ?? $machine->os,
            'status' => 'online',
            'license_valid' => true,
            'is_online' => true,
            'last_seen_at' => now(),
            'last_heartbeat_at' => now(),
            'last_report_at' => $data['last_report_at'] ?? $machine->last_report_at,
            'registered_at' => $machine->registered_at ?? now(),
            'last_ip' => request()->ip(),
            'metadata' => $metadata,
        ]);
    }

    private function licenseBlockedResponse(Machine $machine): JsonResponse
    {
        $machine->update([
            'status' => 'blocked',
            'license_valid' => false,
            'is_online' => false,
            'last_seen_at' => now(),
            'last_ip' => request()->ip(),
        ]);

        return response()->json([
            'active' => false,
            'status' => 'blocked',
            'reason' => 'license_inactive',
        ], 403);
    }
}
