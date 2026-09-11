{{--
    Legenda orizzontale sopra la torta (OK/Medio/Critico/N-D + totale), non
    più incolonnata a fianco delle fette: liberava lo spazio a destra della
    torta per affiancarci Media ore e Sicurezza e rete nella stessa riga
    (vedi il <table class="chart-row"> in show.blade.php/pdf.blade.php).

    "chip" inline-block dentro un <div>, non una <table> o un flex/grid:
    la torta sta ora in una colonna stretta (un terzo della riga), quindi
    la legenda deve poter andare a capo se non ci sta tutta su una riga -
    normali elementi inline-block dentro
    un blocco vanno a capo da soli, come le parole di un paragrafo.

    @param array<int, array{label:string, value:int, color:string}> $segments
    @param int $total
--}}
@php
    // Ogni fetta di stato porta al dettaglio corrispondente (richiesto
    // esplicitamente, sprint tutele/tutorial V2 11/09/2026) - "Critico"
    // evidenzia le righe critiche in Salute PC, "N/D" apre la tabella PC
    // senza dati; Normale/Buono restano informative, nessuna destinazione.
    $legendTargets = [
        'Critico' => ['key' => 'pc_health', 'severity' => 'critical', 'target' => '#pc-health-table', 'filter' => 'critical'],
        'N/D' => ['key' => 'pc_without_data', 'severity' => 'warning', 'target' => '#pc-without-data', 'filter' => null],
    ];
@endphp
<div class="status-legend">
    @foreach ($segments as $segment)
        @php($meta = $legendTargets[$segment['label']] ?? null)
        <span
            class="status-legend-item"
            @if ($meta) data-insight-key="{{ $meta['key'] }}" data-insight-value="{{ $segment['label'] }} ({{ $segment['value'] }})" data-insight-severity="{{ $meta['severity'] }}" data-insight-target="{{ $meta['target'] }}" @if ($meta['filter']) data-insight-filter="{{ $meta['filter'] }}" @endif @endif
        ><span class="status-legend-dot" style="background:{{ $segment['color'] }};"></span>{{ $segment['label'] }} ({{ $segment['value'] }})</span>
    @endforeach
    <span class="status-legend-total">Totale: {{ $total }} PC</span>
</div>
