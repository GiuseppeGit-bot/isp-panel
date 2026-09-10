@include('monitoring-reports.partials.executive-dashboard', [
    'dashboard' => $dashboard ?? null,
    'executiveSummary' => $executiveSummary ?? [],
    'text' => $text ?? null,
])
