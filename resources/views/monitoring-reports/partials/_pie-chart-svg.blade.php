{{--
    Solo il markup <svg> della torta, senza <h2>/legenda/wrapping: incluso
    sia da status-pie-chart.blade.php (pagina web, inline - il browser lo
    disegna da solo) sia da status-pie-chart-pdf.blade.php (renderizzato a
    stringa e incapsulato in un <img src="data:image/svg+xml;base64,...">,
    permette di mantenere il grafico vettoriale anche in stampa - un
    <svg> scritto a mano nell'HTML lo ignora, vedi i commenti in
    status-pie-chart-pdf).

    La legenda (nome/colore/conteggio di ogni fetta) NON è più disegnata
    qui dentro: prima stava a fianco della torta (dentro l'SVG stesso), ora
    sta sopra, in orizzontale, come testo HTML vero - vedi
    _status-legend.blade.php - per lasciare spazio a Media ore e Sicurezza
    e rete affiancati alla torta nella stessa riga. Il viewBox è quindi
    stretto solo intorno al cerchio, non più largo per fare posto al testo
    a destra.

    @param array<int, array{label:string, value:int, color:string}> $segments
    @param int $total
--}}
@php
    $radius = 90;
    $cx = 100;
    $cy = 100;
    $offset = 0;
@endphp
<svg width="200" height="200" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg">
    @foreach ($segments as $segment)
        @continue($segment['value'] <= 0)
        @php
            $startAngle = -90 + ($offset / $total) * 360;
            $endAngle = -90 + (($offset + $segment['value']) / $total) * 360;
            $x1 = $cx + $radius * cos(deg2rad($startAngle));
            $y1 = $cy + $radius * sin(deg2rad($startAngle));
            $x2 = $cx + $radius * cos(deg2rad($endAngle));
            $y2 = $cy + $radius * sin(deg2rad($endAngle));
            $largeArc = ($endAngle - $startAngle) > 180 ? 1 : 0;
            $isFullCircle = $segment['value'] === $total;
            $percent = round(($segment['value'] / $total) * 100, 1);
            $midAngle = ($startAngle + $endAngle) / 2;
            $labelX = $cx + ($radius * 0.65) * cos(deg2rad($midAngle));
            $labelY = $cy + ($radius * 0.65) * sin(deg2rad($midAngle));
        @endphp
        @if ($isFullCircle)
            <circle class="v2-pie-full" cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $radius }}" fill="{{ $segment['color'] }}" data-pie-full="true" />
        @else
            <path d="M {{ $cx }},{{ $cy }} L {{ $x1 }},{{ $y1 }} A {{ $radius }},{{ $radius }} 0 {{ $largeArc }} 1 {{ $x2 }},{{ $y2 }} Z"
                data-pie-start="{{ $startAngle }}" data-pie-end="{{ $endAngle }}" data-pie-color="{{ $segment['color'] }}" data-pie-large-arc="{{ $largeArc }}" fill="{{ $segment['color'] }}" stroke="#ffffff" stroke-width="2" />
        @endif
        @if ($percent >= 6)
            <text class="v2-pie-label" x="{{ $labelX }}" y="{{ $labelY }}" text-anchor="middle" dominant-baseline="middle"
                fill="#ffffff" font-size="13" font-weight="700">{{ rtrim(rtrim(number_format($percent, 1), '0'), '.') }}%</text>
        @endif
        @php $offset += $segment['value']; @endphp
    @endforeach
</svg>
