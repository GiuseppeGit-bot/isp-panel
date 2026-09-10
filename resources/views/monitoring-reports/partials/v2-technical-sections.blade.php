<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php($glance = $report->pc_status_summary ?? [])
    @php($pcDetails = $glance['details'] ?? [])
    @php($unavailable = $glance['unavailable'] ?? [])
    @if (! empty($glance))
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        <table class="health-table v2-compact-table">
            <thead><tr><th>Nome</th><th>IP/DNS</th><th>Stato</th><th>Disco libero</th><th>RAM</th><th>CPU</th><th>Problemi attivi</th><th>Descrizione stato</th></tr></thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    <tr data-tutorial-point data-insight-key="pc_health" data-insight-value="{{ $pc['name'] }}" data-insight-severity="{{ $pc['score_tier'] }}"><td>{{ $pc['name'] }}</td><td>{{ $pc['ip'] }}</td><td class="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td><td class="metric-{{ $pc['disk_tier'] }}" data-insight-key="disk_free" data-insight-value="{{ $pc['disk'] }}" data-insight-severity="{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}</td><td class="metric-{{ $pc['ram_tier'] }}" data-insight-key="ram_usage" data-insight-value="{{ $pc['ram'] }}" data-insight-severity="{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}</td><td class="metric-{{ $pc['cpu_tier'] }}" data-insight-key="cpu_usage" data-insight-value="{{ $pc['cpu'] }}" data-insight-severity="{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}</td><td class="metric-{{ $pc['problems_tier'] }}">{{ $pc['problems'] }}</td><td class="status-description">{{ $pc['description'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @if (! empty($unavailable))
            <h3>PC senza dati ({{ count($unavailable) }})</h3>
            <table class="health-table v2-compact-table v2-unavailable-table">
                <thead><tr><th>Nome</th><th>Descrizione stato</th><th>Ultimo accesso</th></tr></thead>
                <tbody>
                    @foreach ($unavailable as $pc)
                        <tr data-tutorial-point data-insight-key="pc_without_data" data-insight-value="{{ $pc['name'] }}" data-insight-severity="warning">
                            <td>{{ $pc['name'] }}</td><td>{{ $pc['description'] }}</td><td>{{ $pc['last_access'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
</section>
