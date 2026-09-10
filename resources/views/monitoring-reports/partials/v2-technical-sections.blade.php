<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php($glance = $report->pc_status_summary ?? [])
    @php($pcDetails = $glance['details'] ?? [])
    @php($unavailable = $glance['unavailable'] ?? [])
    @if (! empty($glance))
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        <table class="health-table v2-compact-table v2-semantic-table">
            <thead><tr><th data-insight-key="pc_name" data-insight-value="Nome">Nome</th><th data-insight-key="pc_ip" data-insight-value="IP/DNS">IP/DNS</th><th data-insight-key="status_pc" data-insight-value="Stato">Stato</th><th data-insight-key="disk_free" data-insight-value="Disco libero">Disco libero</th><th data-insight-key="ram_usage" data-insight-value="RAM">RAM</th><th data-insight-key="cpu_usage" data-insight-value="CPU">CPU</th><th data-insight-key="active_problems" data-insight-value="Problemi attivi">Problemi attivi</th><th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th></tr></thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    <tr data-tutorial-point data-insight-key="pc_health" data-insight-value="{{ $pc['name'] }}" data-insight-severity="{{ $pc['score_tier'] }}"><td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}</td><td data-insight-key="pc_ip" data-insight-value="{{ $pc['ip'] }}">{{ $pc['ip'] }}</td><td class="{{ $pc['score_tier'] }}" data-insight-key="status_pc" data-insight-value="{{ $pc['score'] }}" data-insight-severity="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td><td class="metric-{{ $pc['disk_tier'] }}" data-insight-key="disk_free" data-insight-value="{{ $pc['disk'] }}" data-insight-severity="{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}</td><td class="metric-{{ $pc['ram_tier'] }}" data-insight-key="ram_usage" data-insight-value="{{ $pc['ram'] }}" data-insight-severity="{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}</td><td class="metric-{{ $pc['cpu_tier'] }}" data-insight-key="cpu_usage" data-insight-value="{{ $pc['cpu'] }}" data-insight-severity="{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}</td><td class="metric-{{ $pc['problems_tier'] }}" data-insight-key="active_problems" data-insight-value="{{ $pc['problems'] }}" data-insight-severity="{{ $pc['problems_tier'] }}">{{ $pc['problems'] }}</td><td class="status-description" data-insight-key="status_description" data-insight-value="{{ $pc['description'] }}">{{ $pc['description'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @if (! empty($unavailable))
            <h3>PC senza dati ({{ count($unavailable) }})</h3>
            <table class="health-table v2-compact-table v2-unavailable-table v2-semantic-table">
                <thead><tr><th data-insight-key="pc_name" data-insight-value="Nome">Nome</th><th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th><th data-insight-key="last_access" data-insight-value="Ultimo accesso">Ultimo accesso</th><th data-insight-key="recommended_action" data-insight-value="Prossimo controllo">Prossimo controllo</th></tr></thead>
                <tbody>
                    @foreach ($unavailable as $pc)
                        <tr data-tutorial-point data-insight-key="pc_without_data" data-insight-value="{{ $pc['name'] }}" data-insight-severity="warning">
                            <td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}</td><td class="metric-nd" data-insight-key="status_description" data-insight-value="{{ $pc['description'] }}">{{ $pc['description'] }}</td><td class="metric-nd" data-insight-key="last_access" data-insight-value="{{ $pc['last_access'] }}">{{ $pc['last_access'] }}</td><td class="metric-warning" data-insight-key="recommended_action" data-insight-value="Verificare rete e agente">Verificare rete e agente</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
</section>
