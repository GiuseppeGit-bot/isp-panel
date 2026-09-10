<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAuditReportRequest;
use App\Models\AuditReport;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;

class AuditReportController extends Controller
{
    /**
     * Riceve i risultati di un audit dal bot Python e li storicizza come
     * bozza ('draft'). Il timestamp 'received_at' viene impostato qui da
     * Laravel (non dal bot): è la conferma, verificabile lato gestionale,
     * che il report è davvero arrivato - non solo che il bot ha provato a
     * inviarlo. Da qui in poi AuditReportObserver piega subito i suoi
     * numeri (problemi Zabbix, avvisi/errori SSL) nel report mensile
     * unificato del cliente (MonitoringReport, vedi
     * UpdateMonthlyMonitoringReport) - è quello il report che viene
     * davvero rivisto, approvato e inviato, non questo.
     */
    public function store(StoreAuditReportRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customerId = $data['customer_id'];
        Customer::query()->findOrFail($customerId);

        $htmlPath = null;
        $pdfPath = null;

        if ($request->hasFile('html_file')) {
            $htmlPath = $request->file('html_file')->store("audit_reports/{$customerId}", 'local');
        }
        if ($request->hasFile('pdf_file')) {
            $pdfPath = $request->file('pdf_file')->store("audit_reports/{$customerId}", 'local');
        }

        $report = AuditReport::create([
            'customer_id' => $customerId,
            'status' => 'draft',
            'generated_at' => $data['generated_at'],
            'received_at' => now(),
            'modules_run' => isset($data['modules_run']) ? json_decode($data['modules_run'], true) : null,
            'findings' => isset($data['findings']) ? json_decode($data['findings'], true) : null,
            'active_problems_count' => $data['active_problems_count'] ?? 0,
            'ssl_warning_count' => $data['ssl_warning_count'] ?? 0,
            'ssl_error_count' => $data['ssl_error_count'] ?? 0,
            'spf_missing' => $data['spf_missing'] ?? false,
            'dmarc_missing' => $data['dmarc_missing'] ?? false,
            'dnsbl_listed_count' => $data['dnsbl_listed_count'] ?? 0,
            'html_path' => $htmlPath,
            'pdf_path' => $pdfPath,
        ]);

        return response()->json([
            'id' => $report->id,
            'received_at' => $report->received_at->toIso8601String(),
            'message' => 'Report registrato correttamente.',
        ], 201);
    }

    /**
     * Espone, per ogni cliente con almeno un modulo attivo, quali moduli
     * eseguire (zabbix/osint), i destinatari email, e i gruppi host Zabbix
     * di ognuna delle sue sedi - così il bot Python non deve mai decidere
     * da solo "cosa il cliente paga per avere" né dove sono i suoi PC: lo
     * chiede al gestionale ad ogni esecuzione, la STESSA configurazione
     * Zabbix usata dalla pagina "Diagnostica Rete" nel gestionale (vedi
     * CustomerSite::zabbix_url/zabbix_host_group), non una copia separata.
     */
    public function settingsForAllClients(): JsonResponse
    {
        $customers = Customer::query()
            ->where('audit_zabbix_enabled', true)
            ->orWhere('audit_osint_enabled', true)
            ->with('sites:id,customer_id,name,zabbix_url,zabbix_auth_token,zabbix_host_group')
            ->get(['id', 'name', 'audit_zabbix_enabled', 'audit_osint_enabled', 'audit_recipients', 'audit_email_enabled', 'audit_email_source', 'email']);

        $settings = $customers->mapWithKeys(fn (Customer $customer) => [
            $customer->id => [
                'name' => $customer->name,
                'zabbix_enabled' => (bool) $customer->audit_zabbix_enabled,
                'osint_enabled' => (bool) $customer->audit_osint_enabled,
                'recipients' => $customer->auditRecipientsList(),
                'sites' => $customer->sites
                    ->filter(fn ($site) => filled($site->zabbix_url) && filled($site->zabbix_host_group))
                    ->map(fn ($site) => [
                        'name' => $site->name,
                        'zabbix_url' => $site->zabbix_url,
                        'zabbix_auth_token' => $site->zabbix_auth_token,
                        'zabbix_host_group' => $site->zabbix_host_group,
                    ])
                    ->values(),
            ],
        ]);

        return response()->json(['clients' => $settings]);
    }
}
