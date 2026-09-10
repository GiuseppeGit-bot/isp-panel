{{--
    Grafico a barre fisso, NON editabile: legge $summary da
    MonitoringReport::activity_summary - stessa idea di status-pie-chart.
    Non a torta di proposito (richiesta esplicita): quante fasce orarie di
    attività, non percentuali di un totale. Markup <svg> condiviso con
    activity-histogram-chart-pdf.blade.php - vedi _activity-histogram-svg.

    @param array{buckets: array<string,int>, average: float|null}|null $summary
--}}
@php
    $buckets = $summary['buckets'] ?? [];
    $total = array_sum($buckets);
@endphp
@if ($total > 0)
    @php $max = max(1, ...array_values($buckets)); @endphp
    <div class="v2-chart-card" data-tutorial-point data-insight-key="activity_chart" data-insight-value="{{ $total }} rilevazioni">
        <h2 data-insight-key="activity_chart" data-insight-value="Attività Windows">{{ ($summary['source'] ?? null) === 'windows_sessions' ? 'Attività Windows' : 'Accensione PC' }}</h2>
        @if (($summary['average'] ?? null) !== null)
            <p>Media: <strong>{{ $summary['average'] }}h/giorno</strong>.</p>
            @if (($summary['source'] ?? null) !== 'windows_sessions')
                <p class="v2-chart-note">Rilevazione tecnica di raggiungibilità, non ore lavorate.</p>
            @endif
        @endif
        @include('monitoring-reports.partials._activity-histogram-svg', ['buckets' => $buckets, 'max' => $max])
    </div>
@endif
