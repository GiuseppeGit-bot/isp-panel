{{--
    Grafico a torta fisso, NON editabile: a differenza di $report->html
    (che passa da ReportHtmlSanitizer ad ogni salvataggio - niente <svg>
    sopravvive), questo partial legge $summary da
    MonitoringReport::pc_status_summary, un campo separato mai toccato
    dall'editor. Un tecnico non può toglierlo modificando il testo del
    report - va incluso a mano nella pagina/stampa, non dentro {!! $report->html !!}.

    Torta piena (non una ciambella): fette disegnate come <path> SVG, non
    stroke-dasharray su un cerchio - stessa tecnica di un grafico Chart.js
    "pie", ma generata da noi (nessun dato mandato a servizi esterni tipo
    QuickChart per disegnarla). Il markup vero e proprio è in
    _pie-chart-svg.blade.php: condiviso con status-pie-chart-pdf.blade.php,
    che lo incapsula in un <img> invece di scriverlo inline (unico modo in
    usata anche dal documento HTML stampabile. La legenda è
    invece in _status-legend.blade.php, sopra la torta - vedi i commenti lì
    per il perché.

    @param array{total:int, ok:int, medium:int, critical:int, nd:int}|null $summary
--}}
@php
    $summary = $summary ?? ['total' => 0, 'ok' => 0, 'medium' => 0, 'critical' => 0, 'nd' => 0];
    $total = max(0, (int) $summary['total']);
    // Valutazione a parole invece di "OK"/"Medio" (richiesto esplicitamente,
    // stesso principio già usato per "Presenze per utente") - "Critico"
    // resta invariato: qui è una valutazione reale sullo stato del PC, non
    // un giudizio più morbido come per la qualità delle sessioni.
    $segments = [
        ['label' => 'Perfetto', 'value' => (int) $summary['ok'], 'color' => '#16a34a'],
        ['label' => 'Buono', 'value' => (int) $summary['medium'], 'color' => '#e8a800'],
        ['label' => 'Critico', 'value' => (int) $summary['critical'], 'color' => '#b42318'],
        ['label' => 'N/D', 'value' => (int) $summary['nd'], 'color' => '#8b95a8'],
    ];
@endphp
@if ($total > 0)
    <div class="v2-chart-card" data-tutorial-point data-insight-key="pc_status_chart" data-insight-value="{{ $total }} PC">
        <h2 data-insight-key="pc_status_chart" data-insight-value="Stato dei PC">Stato dei PC</h2>
        @include('monitoring-reports.partials._status-legend', ['segments' => $segments, 'total' => $total])
        @include('monitoring-reports.partials._pie-chart-svg', ['segments' => $segments, 'total' => $total])
    </div>
@endif
