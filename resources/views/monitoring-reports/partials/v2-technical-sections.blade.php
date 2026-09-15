<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php
        $glance = $report->pc_status_summary ?? [];
        $pcDetails = $glance['details'] ?? [];
        $unavailable = $glance['unavailable'] ?? [];
    @endphp
    @if (! empty($glance))
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        {{--
            Correzione Fase 3 "Nuovi controlli PC" (15/09/2026, richiesto
            esplicitamente): la tabella Salute PC è la vista tecnica
            principale - ore accensione/spegnimenti anomali/eventi Windows/
            velocità rete finiscono QUI dentro, come colonne compatte, non
            in sezioni separate. Ogni cella importante è cliccabile (stesso
            meccanismo Assistente Wi-Fire di sempre, data-insight-key/
            -severity/-detail) e apre un popup con spiegazione/causa/azione -
            mai solo il numero nudo. "Disco libero" = ultima rilevazione,
            "RAM/CPU media" = media reale del periodo (richiesto
            esplicitamente, 11/09/2026) - etichette diverse apposta.
        --}}
        <table id="pc-health-table" class="health-table v2-compact-table v2-semantic-table">
            <thead>
                <tr>
                    <th data-insight-key="pc_name" data-insight-value="Nome">Nome</th>
                    <th data-insight-key="pc_ip" data-insight-value="IP/DNS">IP/DNS</th>
                    <th data-insight-key="status_pc" data-insight-value="Stato">Stato</th>
                    <th data-insight-key="disk_free" data-insight-value="Disco libero (ultima rilevazione)">Disco libero</th>
                    <th data-insight-key="ram_usage" data-insight-value="RAM media">RAM media</th>
                    <th data-insight-key="cpu_usage" data-insight-value="CPU media">CPU media</th>
                    <th data-insight-key="uptime_hours" data-insight-value="Ore accensione">Ore accensione</th>
                    <th data-insight-key="abnormal_shutdowns" data-insight-value="Spegnimenti anomali">Spegnimenti anomali</th>
                    <th data-insight-key="windows_events" data-insight-value="Eventi Windows">Eventi Windows</th>
                    <th data-insight-key="network_speed" data-insight-value="Velocità rete">Velocità rete</th>
                    <th data-insight-key="active_problems" data-insight-value="Note attive">Note attive</th>
                    <th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    @php
                        // --- Ore accensione (dispositivo, mai la persona) ---
                        $uptimeHours = $pc['uptime_daily_average_hours'] ?? null;
                        $uptimeValue = $uptimeHours !== null
                            ? number_format($uptimeHours, 1, ',', '').' h/g'
                            : 'Dato non disponibile';
                        $uptimeDetail = $uptimeHours !== null
                            ? 'Media stimata di '.number_format($uptimeHours, 1, ',', '').' ore di accensione al giorno, calcolata su '.($pc['uptime_days_with_data'] ?? 0).' giorni osservati nel periodo.'
                                .($pc['uptime_still_on'] ?? false ? ' La postazione risultava ancora accesa al momento della rilevazione.' : '')
                                .' Dato tecnico sul dispositivo: non misura produttività, presenza o prestazione lavorativa.'
                            : 'Non sono disponibili eventi di avvio/spegnimento sufficienti per stimare le ore di accensione in questo periodo.';

                        // --- Spegnimenti anomali ---
                        $abnormalCount = $pc['abnormal_shutdowns'] ?? null;
                        $abnormalValue = $abnormalCount === null ? 'Dato non disponibile' : (string) $abnormalCount;
                        $abnormalEvents = $pc['abnormal_shutdown_events'] ?? [];
                        $abnormalDetail = match (true) {
                            $abnormalCount === null => 'Non sono disponibili dati sufficienti per rilevare spegnimenti anomali su questa postazione nel periodo.',
                            $abnormalCount === 0 => 'Nessuno spegnimento anomalo rilevato nel periodo.',
                            default => $abnormalCount.' '.($abnormalCount === 1 ? 'spegnimento anomalo rilevato' : 'spegnimenti anomali rilevati').' nel periodo'
                                .($abnormalEvents !== [] ? ', ultimo il '.\Illuminate\Support\Carbon::parse($abnormalEvents[0]['occurred_at'])->format('d/m/Y \a\l\l\e H:i') : '')
                                .'. Possibili cause: perdita di alimentazione, spegnimento forzato, blocco di sistema, UPS assente o instabile. Azione consigliata: verificare alimentazione, UPS, stabilità Windows e log locali.',
                        };
                        $abnormalTier = $pc['abnormal_shutdowns_tier'] ?? 'nd';

                        // --- Eventi Windows da verificare ---
                        $windowsEvents = $pc['windows_events'] ?? null;
                        $windowsValue = $windowsEvents === null ? 'Dato non disponibile' : (string) $windowsEvents['count'];
                        $windowsTier = $windowsEvents['severity'] ?? 'nd';
                        $windowsDetail = $windowsEvents === null
                            ? 'Non sono disponibili dati sufficienti per rilevare eventi Windows su questa postazione nel periodo.'
                            : $windowsEvents['description']
                                .($windowsEvents['last_event'] ? ' Ultimo evento: '.$windowsEvents['last_event']['label'].' ('.\Illuminate\Support\Carbon::parse($windowsEvents['last_event']['occurred_at'])->format('d/m/Y H:i').').' : '')
                                .' Azione: '.$windowsEvents['recommended_action'];

                        // --- Velocità rete ---
                        $networkSpeed = $pc['network_speed'] ?? 'Dato non disponibile';
                        $networkTier = $pc['network_speed_tier'] ?? 'nd';
                        $networkDetail = match ($networkTier) {
                            'ok' => "Velocità rilevata: {$networkSpeed}. Stato: regolare per una connessione via cavo moderna.",
                            'medium' => "Velocità rilevata: {$networkSpeed} invece di 1 Gbps. Il PC funziona comunque, ma la velocità può essere inferiore al previsto. Possibili cause: cavo di rete non idoneo, presa LAN, porta dello switch o negoziazione della scheda di rete. Azione: controllare cablaggio e porta switch.",
                            default => 'La velocità della scheda di rete non è disponibile per questa postazione nel periodo (dato oggi fornito solo quando è configurata la diagnostica di rete Zabbix).',
                        };

                        // --- Descrizione stato (compatta) ---
                        $statusWord = match (true) {
                            (int) $pc['score'] === 5 => 'Stato regolare',
                            (int) $pc['score'] === 4 => 'Da monitorare',
                            default => 'Da verificare',
                        };
                    @endphp
                    <tr data-tutorial-point data-insight-key="pc_health" data-insight-value="{{ $pc['name'] }}" data-insight-severity="{{ $pc['score_tier'] }}">
                        <td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}</td>
                        <td data-insight-key="pc_ip" data-insight-value="{{ $pc['ip'] }}">{{ $pc['ip'] }}</td>
                        <td class="{{ $pc['score_tier'] }}" data-insight-key="status_pc" data-insight-value="{{ $pc['score'] }}" data-insight-severity="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td>
                        <td class="metric-{{ $pc['disk_tier'] }}" data-insight-key="disk_free" data-insight-value="{{ $pc['disk'] }}" data-insight-severity="{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'disk'])</td>
                        <td class="metric-{{ $pc['ram_tier'] }}" data-insight-key="ram_usage" data-insight-value="{{ $pc['ram'] }}" data-insight-severity="{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'ram'])</td>
                        <td class="metric-{{ $pc['cpu_tier'] }}" data-insight-key="cpu_usage" data-insight-value="{{ $pc['cpu'] }}" data-insight-severity="{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'cpu'])</td>
                        <td class="metric-{{ $pc['uptime_tier'] ?? 'nd' }}" data-insight-key="uptime_hours" data-insight-value="{{ $uptimeValue }}" data-insight-severity="{{ $pc['uptime_tier'] ?? 'nd' }}" data-insight-detail="{{ $uptimeDetail }}">{{ $uptimeValue }}</td>
                        <td class="metric-{{ $abnormalTier }}" data-insight-key="abnormal_shutdowns" data-insight-value="{{ $abnormalValue }}" data-insight-severity="{{ $abnormalTier }}" data-insight-detail="{{ $abnormalDetail }}">{{ $abnormalValue }}</td>
                        <td class="metric-{{ $windowsTier }}" data-insight-key="windows_events" data-insight-value="{{ $windowsValue }}" data-insight-severity="{{ $windowsTier }}" data-insight-detail="{{ $windowsDetail }}">{{ $windowsValue }}</td>
                        <td class="metric-{{ $networkTier }}" data-insight-key="network_speed" data-insight-value="{{ $networkSpeed }}" data-insight-severity="{{ $networkTier }}" data-insight-detail="{{ $networkDetail }}">{{ $networkSpeed }}</td>
                        <td class="metric-{{ $pc['problems_tier'] }}" data-insight-key="active_problems" data-insight-value="{{ $pc['problems'] }}" data-insight-detail="{{ $pc['problems_detail'] ?? $pc['problems'] }}" data-insight-severity="{{ $pc['problems_tier'] }}">{{ $pc['problems'] }}</td>
                        {{-- Descrizione compatta (richiesto esplicitamente,
                             15/09/2026): niente più testo lungo/hover in
                             cella - solo un'etichetta breve + pulsante che
                             apre lo stesso popup Assistente Wi-Fire. Il
                             testo completo resta comunque disponibile e
                             leggibile in stampa/PDF (.v2-print-only). --}}
                        <td class="status-description">
                            <button type="button" class="v2-cell-detail-btn no-print" data-insight-key="status_description" data-insight-value="{{ $statusWord }}" data-insight-severity="{{ $pc['score_tier'] }}" data-insight-detail="{{ $pc['description'] }}">{{ $statusWord }} · Dettaglio</button>
                            <span class="v2-print-only">{{ $pc['description'] }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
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
