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
    <h2>{{ ($summary['source'] ?? null) === 'windows_sessions' ? 'Media ore rilevate dalle sessioni Windows' : 'Media giornaliera di accensione PC' }}</h2>
    @if (($summary['average'] ?? null) !== null)
        <p>Media complessiva: <strong>{{ $summary['average'] }}h/giorno</strong>.</p>
        @if (($summary['source'] ?? null) !== 'windows_sessions')
            <p>Dato tecnico di raggiungibilità del PC: non equivale alle ore lavorate dall'utente.</p>
        @endif
    @endif
    @include('monitoring-reports.partials._activity-histogram-svg', ['buckets' => $buckets, 'max' => $max])
@endif
