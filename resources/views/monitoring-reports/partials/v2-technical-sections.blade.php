<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php($glance = $report->pc_status_summary ?? [])
    @if (! empty($glance))
        <h3>Salute PC</h3>
        <table class="health-table v2-compact-table">
            <thead><tr><th>Indicatore</th><th>Valore</th><th>Interpretazione</th></tr></thead>
            <tbody>
                <tr><td>PC monitorati</td><td>{{ $glance['total'] ?? 0 }}</td><td>Dispositivi rilevati nel periodo</td></tr>
                <tr><td>Perfetto</td><td>{{ $glance['ok'] ?? 0 }}</td><td class="metric-ok">Nessuna criticità rilevata</td></tr>
                <tr><td>Buono</td><td>{{ $glance['medium'] ?? 0 }}</td><td class="metric-medium">Richiede verifica</td></tr>
                <tr><td>Critico</td><td>{{ $glance['critical'] ?? 0 }}</td><td class="metric-critical">Richiede intervento</td></tr>
                <tr><td>Senza dati</td><td>{{ $glance['nd'] ?? 0 }}</td><td class="metric-nd">Nessuna comunicazione nel periodo</td></tr>
            </tbody>
        </table>
    @endif

    @include('monitoring-reports.partials.network-devices', ['devices' => $report->network_devices_summary ?? []])
    @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
</section>
