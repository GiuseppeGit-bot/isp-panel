<?php

namespace App\Http\Controllers\Dev;

use App\Http\Controllers\Controller;
use App\Models\MonitoringReport;
use App\Support\BusinessInsightDocumentRenderer;
use App\Support\Demo\BusinessInsightDemoDataBuilder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Preview locale del Business Insight V2 con dati interamente fittizi
 * (richiesto esplicitamente, 14/09/2026: "poter modificare e perfezionare
 * il layout del report in locale... senza dover usare dati veri del
 * cliente"). Riusa la STESSA vista/partial/CSS/JS/regole di stampa del
 * report reale (BusinessInsightDocumentRenderer::compose() +
 * monitoring-reports.print) - qui cambia solo la sorgente dei dati
 * (BusinessInsightDemoDataBuilder, INSERT dentro una transazione sempre
 * annullata), mai il template.
 *
 * Non invia email, non archivia nulla nel repository documentale, non
 * tocca MachineReport/il workflow reale: la vista viene solo renderizzata
 * a stringa e restituita, dentro la stessa transazione che poi si annulla.
 */
class BusinessInsightPreviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Disponibile SEMPRE in ambiente locale; fuori da 'local' solo se
        // esplicitamente abilitata (config('services.business_insight_preview'),
        // env BUSINESS_INSIGHT_PREVIEW=true) - mai accessibile in
        // produzione per default, coerentemente con quanto richiesto.
        abort_unless(
            app()->environment('local') || config('services.business_insight_preview'),
            404,
        );

        $scenario = (string) $request->query('scenario', 'mixed');

        $html = app(BusinessInsightDemoDataBuilder::class)->withDemoReport(
            $scenario,
            fn (MonitoringReport $report) => $this->render($report),
        );

        return response($html);
    }

    private function render(MonitoringReport $report): string
    {
        $data = app(BusinessInsightDocumentRenderer::class)->compose($report);

        return view('monitoring-reports.print', array_merge(['report' => $report], $data))->render();
    }
}
