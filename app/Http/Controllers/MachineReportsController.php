<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Support\WindowsHostReportRenderer;
use Illuminate\Http\Response;
use Illuminate\View\View;

class MachineReportsController extends Controller
{
    public function __construct(private readonly WindowsHostReportRenderer $hostReportRenderer) {}

    public function show(Customer $customer, Machine $machine, MachineReport $report): View
    {
        $this->ensureNestedResources($customer, $machine, $report);

        $payload = collect($report->payload ?? [])->except('report_html')->all();

        // Prima di questa modifica la pagina mostrava SOLO il JSON grezzo -
        // illeggibile per chi arriva da una notifica ("Report macchina
        // critico/warning") e non lavora tutti i giorni col JSON. Riusa lo
        // stesso renderer del report mensile (tabella "Salute PC") e la
        // stessa vista "Presenze per utente", ma per QUESTO singolo invio
        // soltanto - il JSON resta disponibile in fondo, dentro un
        // dettaglio pieghevole, per chi lo vuole davvero.
        $hasDetailedPayload = is_array($payload) && array_key_exists('data', $payload);

        return view('machine-reports.show', [
            'customer' => $customer,
            'machine' => $machine,
            'report' => $report,
            'payload' => $payload,
            'html' => $hasDetailedPayload ? $this->hostReportRenderer->render($payload) : null,
            'presence' => $hasDetailedPayload ? $this->hostReportRenderer->presenceByUser($payload) : [],
        ]);
    }

    public function downloadHtml(Customer $customer, Machine $machine, MachineReport $report): Response
    {
        $this->ensureNestedResources($customer, $machine, $report);
        $html = (string) data_get($report->payload, 'report_html');
        abort_if($html === '', 404);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="report-'.$machine->machine_id.'-'.$report->id.'.html"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ensureNestedResources(Customer $customer, Machine $machine, MachineReport $report): void
    {
        abort_unless(
            $machine->customer_id === $customer->id
            && $report->customer_id === $customer->id
            && $report->machine_id === $machine->id,
            404,
        );
    }
}
