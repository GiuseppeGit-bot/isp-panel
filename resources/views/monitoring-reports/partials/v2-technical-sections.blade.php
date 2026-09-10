<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php($glance = $report->pc_status_summary ?? [])
    @php($pcDetails = $glance['details'] ?? [])
    @if (! empty($glance))
        <div class="v2-block-heading"><h3>Riepilogo PC</h3><span>Stato complessivo del parco monitorato</span></div>
        <table class="glance-table v2-kpi-grid">
            <tr>
                <td style="width:20%"><div class="glance-card glance-total" data-tutorial-point><span class="num">{{ $glance['total'] ?? 0 }}</span><span class="lbl">PC monitorati</span></div></td>
                <td style="width:20%"><div class="glance-card glance-ok" data-tutorial-point><span class="num">{{ $glance['ok'] ?? 0 }}</span><span class="lbl">Perfetto</span></div></td>
                <td style="width:20%"><div class="glance-card glance-medium" data-tutorial-point><span class="num">{{ $glance['medium'] ?? 0 }}</span><span class="lbl">Buono</span></div></td>
                <td style="width:20%"><div class="glance-card glance-critical" data-tutorial-point><span class="num">{{ $glance['critical'] ?? 0 }}</span><span class="lbl">Critico</span></div></td>
                <td style="width:20%"><div class="glance-card glance-nd" data-tutorial-point><span class="num">{{ $glance['nd'] ?? 0 }}</span><span class="lbl">Senza dati</span></div></td>
            </tr>
        </table>
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        <table class="health-table v2-compact-table">
            <thead><tr><th>Nome</th><th>IP/DNS</th><th>Stato</th><th>Disco libero</th><th>RAM</th><th>CPU</th><th>Problemi attivi</th><th>Descrizione stato</th></tr></thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    <tr data-tutorial-point><td>{{ $pc['name'] }}</td><td>{{ $pc['ip'] }}</td><td class="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td><td class="metric-{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}</td><td class="metric-{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}</td><td class="metric-{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}</td><td class="metric-{{ $pc['problems_tier'] }}">{{ $pc['problems'] }}</td><td class="status-description">{{ $pc['description'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
</section>
