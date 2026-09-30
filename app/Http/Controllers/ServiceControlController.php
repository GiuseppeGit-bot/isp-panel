<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\SiteAssignment;
use App\Services\ServiceControlService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagina "Controllo servizi" di un cliente: per ogni servizio, stato PPPoE, sessioni del mese,
 * ping, traffico in tempo reale e check tecnico completo. Le azioni sono chiamate JSON usate dalla pagina.
 */
class ServiceControlController extends Controller
{
    public function __construct(private readonly ServiceControlService $control) {}

    public function index(Customer $customer): View
    {
        $sites = $customer->sites()
            ->with(['assignments' => fn ($q) => $q->where('status', '!=', 'released')->orderBy('service_type'), 'assignments.servicePlan:id,name', 'assignments.ipAssignment.ipAddress:id,address'])
            ->orderBy('site_type')->orderBy('name')->get();

        return view('clients.control', [
            'customer' => $customer,
            'sites' => $sites,
            'radiusEnabled' => (bool) config('freeradius.enabled', false),
        ]);
    }

    public function pppoeStatus(Customer $customer, SiteAssignment $assignment): JsonResponse
    {
        return $this->json($this->control->status($this->owned($customer, $assignment)));
    }

    public function sessions(Customer $customer, SiteAssignment $assignment): JsonResponse
    {
        return $this->json($this->control->sessions($this->owned($customer, $assignment)));
    }

    public function exportSessions(Customer $customer, SiteAssignment $assignment): StreamedResponse
    {
        $assignment = $this->owned($customer, $assignment);
        $result = $this->control->sessions($assignment);

        return response()->streamDownload(function () use ($result): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['username', 'nas_ip', 'ip', 'inizio', 'fine', 'durata_s', 'download_byte', 'upload_byte', 'totale_byte', 'causa_chiusura']);
            foreach ($result['rows'] as $row) {
                fputcsv($out, [$result['username'] ?? '', $row['nas_ip'], $row['framed_ip'], $row['started_at'], $row['stopped_at'], $row['duration'], $row['download'], $row['upload'], $row['total'], $row['terminate_cause']]);
            }
            fclose($out);
        }, 'sessioni-servizio-'.$assignment->id.'-'.now()->format('Ym').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function ping(Customer $customer, SiteAssignment $assignment): JsonResponse
    {
        return $this->json($this->control->ping($this->owned($customer, $assignment)));
    }

    public function check(Customer $customer, SiteAssignment $assignment): JsonResponse
    {
        return $this->json($this->control->check($this->owned($customer, $assignment)));
    }

    public function traffic(Customer $customer, SiteAssignment $assignment): JsonResponse
    {
        return $this->json($this->control->traffic($this->owned($customer, $assignment)));
    }

    /**
     * Il servizio deve appartenere a una sede del cliente indicato nell'URL.
     */
    private function owned(Customer $customer, SiteAssignment $assignment): SiteAssignment
    {
        $assignment->loadMissing(['site', 'ipAssignment.ipAddress']);
        abort_unless($assignment->site?->customer_id === $customer->id, 404);

        return $assignment;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function json(array $payload): JsonResponse
    {
        $code = match ($payload['status'] ?? null) {
            'missing_ip', 'missing_username' => 422,
            default => 200,
        };

        return response()->json($payload, $code);
    }
}
