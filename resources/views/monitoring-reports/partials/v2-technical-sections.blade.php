<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php($glance = $report->pc_status_summary ?? [])
    @php($pcDetails = $glance['details'] ?? [])
    @php($unavailable = $glance['unavailable'] ?? [])
    @if (! empty($glance))
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        <table id="pc-health-table" class="health-table v2-compact-table v2-semantic-table">
            {{-- "Disco libero" = ultima rilevazione, "RAM/CPU media" = media
                 reale del periodo (richiesto esplicitamente, 11/09/2026) -
                 etichette diverse apposta, mai "media" vicino al disco. --}}
            <thead><tr><th data-insight-key="pc_name" data-insight-value="Nome">Nome</th><th data-insight-key="pc_ip" data-insight-value="IP/DNS">IP/DNS</th><th data-insight-key="status_pc" data-insight-value="Stato">Stato</th><th data-insight-key="disk_free" data-insight-value="Disco libero (ultima rilevazione)">Disco libero</th><th data-insight-key="ram_usage" data-insight-value="RAM media">RAM media</th><th data-insight-key="cpu_usage" data-insight-value="CPU media">CPU media</th><th data-insight-key="active_problems" data-insight-value="Problemi attivi">Problemi attivi</th><th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th></tr></thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    <tr data-tutorial-point data-insight-key="pc_health" data-insight-value="{{ $pc['name'] }}" data-insight-severity="{{ $pc['score_tier'] }}"><td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}</td><td data-insight-key="pc_ip" data-insight-value="{{ $pc['ip'] }}">{{ $pc['ip'] }}</td><td class="{{ $pc['score_tier'] }}" data-insight-key="status_pc" data-insight-value="{{ $pc['score'] }}" data-insight-severity="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td><td class="metric-{{ $pc['disk_tier'] }}" data-insight-key="disk_free" data-insight-value="{{ $pc['disk'] }}" data-insight-severity="{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'disk'])</td><td class="metric-{{ $pc['ram_tier'] }}" data-insight-key="ram_usage" data-insight-value="{{ $pc['ram'] }}" data-insight-severity="{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'ram'])</td><td class="metric-{{ $pc['cpu_tier'] }}" data-insight-key="cpu_usage" data-insight-value="{{ $pc['cpu'] }}" data-insight-severity="{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'cpu'])</td><td class="metric-{{ $pc['problems_tier'] }}" data-insight-key="active_problems" data-insight-value="{{ $pc['problems'] }}" data-insight-severity="{{ $pc['problems_tier'] }}">{{ $pc['problems'] }}</td><td class="status-description" data-insight-key="status_description" data-insight-value="{{ $pc['description'] }}">{{ $pc['description'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @foreach ($pcDetails as $pc)
            @if (! empty($pc['hardware']))
                <details class="v2-hardware-detail">
                    <summary>Hardware · {{ $pc['name'] }}</summary>
                    <table class="v2-semantic-table">
                        <tbody>
                            <tr><th>PC / IP</th><td>{{ $pc['name'] }} · {{ $pc['ip'] }}</td></tr>
                            <tr><th>Stato</th><td>{{ $pc['score'] }}/5</td></tr>
                            {{-- Chiarimento calcolo dati hardware (richiesto
                                 esplicitamente, 11/09/2026): RAM/CPU
                                 rappresentano la media REALE delle
                                 rilevazioni del periodo (fino a "adesso" se
                                 il mese non è ancora finito - vedi
                                 UpdateMonthlyMonitoringReport::
                                 withMonthlyHardwareAverages()), il Disco
                                 resta l'ultima rilevazione - etichette
                                 distinte apposta, mai la parola "media"
                                 vicino al disco. --}}
                            @foreach ([
                                'ram_used_percent_avg' => 'RAM media del periodo',
                                'cpu_used_percent_avg' => 'CPU media del periodo',
                                'disk_free_percent' => 'Disco libero (ultima rilevazione)',
                                'cpu_model' => 'Modello CPU', 'cpu_cores' => 'Processori rilevati (conteggio sorgente)',
                                'cpu_threads' => 'Thread', 'cpu_frequency_mhz' => 'Frequenza CPU (MHz)',
                                'architecture' => 'Architettura', 'ram_total_gb' => 'RAM totale (GiB)',
                                'ram_used_gb' => 'RAM usata (GiB)', 'disk_total_gb' => 'Disco totale (GiB)',
                                'disk_free_gb' => 'Disco libero (GiB)', 'disk_type' => 'Tipo disco',
                                'os' => 'Sistema operativo', 'last_seen' => 'Ultima rilevazione',
                                'agent_status' => 'Stato agente',
                            ] as $key => $label)
                                @if (isset($pc['hardware'][$key]) && $pc['hardware'][$key] !== '')
                                    <tr><th>{{ $label }}</th><td>{{ str_ends_with($key, '_gb') && is_numeric($pc['hardware'][$key]) ? number_format($pc['hardware'][$key], 1, ',', '.') : $pc['hardware'][$key] }}</td></tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        @endforeach
        @if (! empty($unavailable))
            <h3>PC senza dati ({{ count($unavailable) }})</h3>
            <table id="pc-without-data" class="health-table v2-compact-table v2-unavailable-table v2-semantic-table">
                <thead><tr><th data-insight-key="pc_name" data-insight-value="Nome">Nome</th><th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th><th data-insight-key="last_access" data-insight-value="Ultimo accesso">Ultimo accesso</th><th data-insight-key="recommended_action" data-insight-value="Prossimo controllo">Prossimo controllo</th></tr></thead>
                <tbody>
                    @foreach ($unavailable as $pc)
                        <tr data-tutorial-point data-insight-key="pc_without_data" data-insight-value="{{ $pc['name'] }}" data-insight-severity="warning">
                            <td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}</td><td class="metric-nd" data-insight-key="status_description" data-insight-value="{{ $pc['description'] }}">{{ $pc['description'] }}</td><td class="metric-nd" data-insight-key="last_access" data-insight-value="{{ $pc['last_access'] }}">{{ $pc['last_access'] }}</td><td class="metric-warning" data-insight-key="recommended_action" data-insight-value="Verificare rete">Verificare rete</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @include('monitoring-reports.partials.security-scan-summary', ['days' => $report->security_scan_summary ?? []])
</section>
