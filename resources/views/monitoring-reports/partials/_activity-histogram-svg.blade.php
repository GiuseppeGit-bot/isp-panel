{{--
    Solo il markup <svg> dell'istogramma, senza <h2>/testo - stessa idea di
    _pie-chart-svg.blade.php: condiviso tra la pagina web (inline) e il PDF
    (incapsulato in un <img src="data:image/svg+xml;base64,...">).

    ViewBox tarato per stare affiancato alla torta e a Sicurezza e rete
    nella stessa riga (vedi <table class="chart-row"> in show.blade.php/
    pdf.blade.php) - non è più a piena larghezza: i numeri/etichette sono
    in scala 1:1 con la dimensione finale (width/height dell'<svg> qui
    sotto), altrimenti rimpicciolendo l'intero SVG rimpicciolisce anche il
    testo, che diventa illeggibile.

    @param array<string,int> $buckets
    @param int $max
--}}
@php
    $colors = ['0-2h' => '#b42318', '2-4h' => '#e07b0e', '4-6h' => '#e8a800', '6-8h' => '#16a34a', '8h+' => '#137a47', 'N/D' => '#8b95a8'];
@endphp
<svg width="260" height="186" viewBox="0 0 210 150" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg">
    @php $barWidth = 210 / count($buckets); $i = 0; @endphp
    @foreach ($buckets as $label => $count)
        @php
            $barHeight = ($count / $max) * 95;
            $x = $i * $barWidth + $barWidth * 0.15;
            $y = 115 - $barHeight;
            $w = $barWidth * 0.7;
        @endphp
        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $barHeight }}" fill="{{ $colors[$label] ?? '#8b95a8' }}" />
        <text class="v2-chart-number" data-target="{{ $count }}" x="{{ $x + $w / 2 }}" y="{{ $y - 5 }}" text-anchor="middle" font-size="10" font-weight="700" fill="#172033">0</text>
        <text x="{{ $x + $w / 2 }}" y="132" text-anchor="middle" font-size="9" fill="#64748b">{{ $label }}</text>
        @php $i++; @endphp
    @endforeach
    <line x1="0" y1="115" x2="210" y2="115" stroke="#dbe3ef" stroke-width="1" />
</svg>
