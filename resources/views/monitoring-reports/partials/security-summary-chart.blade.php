{{--
    Grafico fisso, NON editabile: legge $summary da
    MonitoringReport::security_summary, un campo separato mai toccato
    dall'editor - vedi status-pie-chart.blade.php per la stessa idea.

    @param array{problems:int, ssl_warnings:int, ssl_errors:int}|null $summary
--}}
@if ($summary !== null)
    @php
        $stats = [
            ['label' => 'Rilevazioni attive', 'value' => (int) ($summary['problems'] ?? 0), 'color' => '#b42318'],
            ['label' => 'Avvisi SSL', 'value' => (int) ($summary['ssl_warnings'] ?? 0), 'color' => '#9b6200'],
            ['label' => 'Errori SSL', 'value' => (int) ($summary['ssl_errors'] ?? 0), 'color' => '#8f1b12'],
        ];
        $max = max(1, ...array_column($stats, 'value'));
    @endphp
    <h2>Sicurezza e rete</h2>
    <table>
        <thead><tr><th>Indicatore</th><th style="width:60%;">&nbsp;</th><th>Valore</th></tr></thead>
        <tbody>
            @foreach ($stats as $stat)
                @php $widthPercent = round(($stat['value'] / $max) * 100); @endphp
                <tr>
                    <td style="color: {{ $stat['color'] }}; font-weight:700;">{{ $stat['label'] }}</td>
                    <td>
                        <svg width="100%" height="16" viewBox="0 0 200 16" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="0" y="0" width="200" height="16" fill="#eef2f7" />
                            <rect x="0" y="0" width="{{ max(2, $widthPercent * 2) }}" height="16" fill="{{ $stat['color'] }}" />
                        </svg>
                    </td>
                    <td style="font-weight:700;">{{ $stat['value'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
