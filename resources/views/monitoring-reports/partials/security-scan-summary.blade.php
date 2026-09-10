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
    <h2>Safety Scanner</h2>
    <table>
        <thead><tr><th>Giorno</th><th>Scansione</th><th>Esito</th></tr></thead>
        <tbody>
            @foreach ($days as $day)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($day['date'])->translatedFormat('d/m/Y') }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($day['scanned_at'])->format('H:i') }}</td>
                    <td style="{{ $day['all_clean'] ? 'color:#16a34a;' : 'color:#b42318;' }} font-weight:700;">
                        @if ($day['all_clean'])
                            Tutto ok
                        @else
                            {{ implode('; ', array_map(fn ($finding) => $finding['hostname'].': '.$finding['message'].($finding['resolved'] ? ' (risolto)' : ' (da risolvere)'), $day['findings'])) }}
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
