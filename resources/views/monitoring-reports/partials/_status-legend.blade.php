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
<div class="status-legend">
    @foreach ($segments as $segment)
        <span class="status-legend-item"><span class="status-legend-dot" style="background:{{ $segment['color'] }};"></span>{{ $segment['label'] }} ({{ $segment['value'] }})</span>
    @endforeach
    <span class="status-legend-total">Totale: {{ $total }} PC</span>
</div>
