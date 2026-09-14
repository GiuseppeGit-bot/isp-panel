{{--
    Calendario del Safety Scanner (msert.exe) per il periodo del report -
    legge $days da MonitoringReport::security_scan_summary, un campo
    separato mai toccato dall'editor, stessa idea di status-pie-chart.blade.php.
    A differenza della versione nella scheda cliente (SecurityScanDailySummaryBuilder
    + clients/show.blade.php), qui i valori sono già scalari (date/orari come
    stringa), non oggetti Carbon - vedi UpdateMonthlyMonitoringReport::securityScanSummaryFor().

    @param list<array{date: string, scanned_at: string, all_clean: bool, findings: array<int, array{hostname: string, message: string, resolved: bool}>}> $days
--}}
@if (! empty($days))
    <h2 id="safety-scanner" data-insight-key="safety_scanner" data-insight-value="Safety Scanner">Safety Scanner</h2>
    <table data-tutorial-point>
        <thead><tr><th data-insight-key="scan_day" data-insight-value="Giorno">Giorno</th><th data-insight-key="scan_time" data-insight-value="Scansione">Scansione</th><th data-insight-key="scan_result" data-insight-value="Esito">Esito</th></tr></thead>
        <tbody>
            @foreach ($days as $day)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($day['date'])->translatedFormat('d/m/Y') }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($day['scanned_at'])->format('H:i') }}</td>
                    <td class="metric-{{ $day['all_clean'] ? 'ok' : 'critical' }}" data-insight-key="safety_scanner" data-insight-value="{{ $day['all_clean'] ? 'Esito regolare nei dati disponibili' : 'Rilevazioni' }}" data-insight-severity="{{ $day['all_clean'] ? 'ok' : 'critical' }}">
                        @if ($day['all_clean'])
                            Esito regolare nei dati disponibili
                        @else
                            {{ implode('; ', array_map(fn ($finding) => $finding['hostname'].': '.$finding['message'].($finding['resolved'] ? ' (risolto)' : ' (da risolvere)'), $day['findings'])) }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
