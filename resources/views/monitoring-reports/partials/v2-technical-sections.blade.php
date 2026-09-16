<section class="v2-technical-section v2-reveal" data-tutorial-point>
    <div class="v2-block-heading"><h2>Dettagli tecnici</h2><span>Approfondimento operativo</span></div>

    @php
        $glance = $report->pc_status_summary ?? [];
        $pcDetails = \App\Support\PcHealthTableSorter::sort($glance['details'] ?? []);
        $unavailable = $glance['unavailable'] ?? [];
        $daVerificareCount = collect($pcDetails)->filter(fn (array $pc): bool => (int) $pc['score'] <= 3)->count();
        $daMonitorareCount = collect($pcDetails)->filter(fn (array $pc): bool => (int) $pc['score'] === 4)->count();
        $regolariCount = collect($pcDetails)->filter(fn (array $pc): bool => (int) $pc['score'] === 5)->count();
    @endphp
    @if (! empty($glance))
        <h3>Salute PC ({{ count($pcDetails) }})</h3>
        {{--
            Puntino "•" sul nome (richiesto esplicitamente, 16/09/2026: piccolo,
            mai una croce, e senza nessuna frase di spiegazione) per i PC il
            cui dato viene solo dal sistema di monitoraggio di rete - MAI un
            riferimento a Zabbix e MAI una legenda/messaggio a parte, il
            simbolo resta neutro e senza commento.
        --}}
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

            Ordinata di default per priorità tecnica (PcHealthTableSorter,
            richiesto esplicitamente: "non voglio che i PC regolari stiano
            sopra ai PC problematici"). Filtri rapidi/ricerca/ordinamento
            colonne sono JS vanilla, offline, solo a schermo (.no-print) -
            in stampa/PDF la tabella resta sempre completa nell'ordine di
            priorità di partenza, vedi resetPcHealthTableForPrint() più
            sotto.
        --}}
        <div class="v2-pc-table-toolbar no-print">
            <p class="v2-pc-table-summary" data-pc-summary>
                <span data-pc-summary-text>{{ count($pcDetails) }} PC totali · {{ $daVerificareCount }} da verificare · {{ $daMonitorareCount }} da monitorare · {{ $regolariCount }} regolari</span>
            </p>
            <div class="v2-pc-table-search">
                <input type="search" data-pc-search placeholder="Cerca per nome, IP, stato, note..." aria-label="Cerca PC">
            </div>
            <div class="v2-pc-table-filters" role="group" aria-label="Filtri rapidi Salute PC">
                <button type="button" class="v2-pc-filter-btn is-active" data-pc-filter="all">Tutti</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="critical">Da verificare</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="medium">Da monitorare</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="ok">Regolari</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="nd">Dati non disponibili</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="notes">Con note attive</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="shutdowns">Spegnimenti anomali</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="windows">Eventi Windows</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="network">Rete sotto 1 Gbps</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="disk">Disco basso</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="ram">RAM alta</button>
                <button type="button" class="v2-pc-filter-btn" data-pc-filter="cpu">CPU alta</button>
            </div>
        </div>
        <table id="pc-health-table" class="health-table v2-compact-table v2-semantic-table">
            <thead>
                <tr>
                    {{--
                        Colonne ordinabili (richiesto esplicitamente,
                        15/09/2026): un <button data-pc-sort="..."> dentro
                        ogni <th> ordinabile - il click sul pulsante ferma
                        la propagazione (stopPropagation nello script sotto)
                        così non apre anche il popup Assistente Wi-Fire
                        della colonna, che resta comunque disponibile
                        cliccando il resto dell'intestazione.
                    --}}
                    <th data-insight-key="pc_name" data-insight-value="Nome"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="name">Nome <span data-pc-sort-arrow></span></button><span class="v2-print-only">Nome</span></th>
                    <th data-insight-key="pc_ip" data-insight-value="IP/DNS">IP/DNS</th>
                    <th data-insight-key="status_pc" data-insight-value="Stato"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="score">Stato <span data-pc-sort-arrow></span></button><span class="v2-print-only">Stato</span></th>
                    <th data-insight-key="disk_free" data-insight-value="Disco libero (ultima rilevazione)"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="disk">Disco libero <span data-pc-sort-arrow></span></button><span class="v2-print-only">Disco libero</span></th>
                    <th data-insight-key="ram_usage" data-insight-value="RAM media"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="ram">RAM media <span data-pc-sort-arrow></span></button><span class="v2-print-only">RAM media</span></th>
                    <th data-insight-key="cpu_usage" data-insight-value="CPU media"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="cpu">CPU media <span data-pc-sort-arrow></span></button><span class="v2-print-only">CPU media</span></th>
                    <th data-insight-key="uptime_hours" data-insight-value="Ore accensione"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="uptime">Ore accensione <span data-pc-sort-arrow></span></button><span class="v2-print-only">Ore accensione</span></th>
                    <th data-insight-key="abnormal_shutdowns" data-insight-value="Spegnimenti anomali"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="shutdowns">Spegnimenti anomali <span data-pc-sort-arrow></span></button><span class="v2-print-only">Spegnimenti anomali</span></th>
                    <th data-insight-key="windows_events" data-insight-value="Eventi Windows"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="windows">Eventi Windows <span data-pc-sort-arrow></span></button><span class="v2-print-only">Eventi Windows</span></th>
                    <th data-insight-key="network_speed" data-insight-value="Velocità rete"><button type="button" class="v2-pc-sort-btn no-print" data-pc-sort="network">Velocità rete <span data-pc-sort-arrow></span></button><span class="v2-print-only">Velocità rete</span></th>
                    {{-- "Note attive" tolta dalla tabella (richiesta esplicitamente, 16/09/2026). --}}
                    <th data-insight-key="status_description" data-insight-value="Descrizione stato">Descrizione stato</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($pcDetails as $pc)
                    @php
                        // Ore accensione (dispositivo, mai la persona) -
                        // ridefinita 15/09/2026, richiesto esplicitamente:
                        // non più "PC fisicamente acceso" ma "postazione
                        // davvero usata" (sessione sbloccata, non in
                        // sospensione/blocco) - vedi
                        // DeviceUptimeAnalyzer::summarizeUsage(). Valore
                        // principale = TOTALE ore nel periodo (fino a oggi
                        // se il mese non è finito), media/giorno tra
                        // parentesi - calcolata solo sui giorni in cui
                        // risulta almeno un minuto d'uso, non su tutti i
                        // giorni del periodo.
                        $uptimeTotalHours = $pc['uptime_total_hours'] ?? null;
                        $uptimeDailyAverage = $pc['uptime_daily_average_hours'] ?? null;
                        $uptimeValue = $uptimeTotalHours !== null
                            ? number_format($uptimeTotalHours, 1, ',', '').' h (media '.number_format($uptimeDailyAverage, 1, ',', '').' h/g)'
                            : 'Dato non disponibile';
                        $uptimeSource = $pc['uptime_source'] ?? 'windows_sessions';
                        $uptimeDetail = match (true) {
                            $uptimeTotalHours === null => 'Non sono disponibili sessioni utente sufficienti per stimare le ore di utilizzo in questo periodo.',
                            $uptimeSource === 'zabbix_activity' => 'Totale '.number_format($uptimeTotalHours, 1, ',', '').' ore in cui il PC risulta raggiungibile/acceso dal monitoraggio di rete nel periodo, media di '.number_format($uptimeDailyAverage, 1, ',', '').' ore/giorno. Dato tecnico sul dispositivo: non misura produttività, presenza o prestazione lavorativa.',
                            default => 'Totale '.number_format($uptimeTotalHours, 1, ',', '').' ore di utilizzo effettivo nel periodo (sessione sbloccata, esclude sospensione/blocco), media di '.number_format($uptimeDailyAverage, 1, ',', '').' ore nei '.($pc['uptime_days_with_data'] ?? 0).' giorni in cui la postazione risulta usata.'
                                .' Dato tecnico sul dispositivo: non misura produttività, presenza o prestazione lavorativa.',
                        };

                        // "Non rilevato al momento della scansione" al posto
                        // sia di "Dato non disponibile" sia di uno "0" nudo
                        // (richiesto esplicitamente, 16/09/2026: "non diamo
                        // certezze assolute") - un conteggio a zero non è la
                        // certezza che non sia MAI successo nulla, solo che
                        // non è stato rilevato nelle scansioni ricevute.
                        // --- Spegnimenti anomali ---
                        $abnormalCount = $pc['abnormal_shutdowns'] ?? null;
                        $abnormalValue = ($abnormalCount === null || $abnormalCount === 0) ? 'Non rilevato al momento della scansione' : (string) $abnormalCount;
                        $abnormalEvents = $pc['abnormal_shutdown_events'] ?? [];
                        $abnormalDetail = match (true) {
                            $abnormalCount === null => 'Non sono disponibili dati sufficienti per rilevare spegnimenti anomali su questa postazione nel periodo.',
                            $abnormalCount === 0 => 'Nessuno spegnimento anomalo rilevato nelle scansioni ricevute nel periodo.',
                            default => $abnormalCount.' '.($abnormalCount === 1 ? 'spegnimento anomalo rilevato' : 'spegnimenti anomali rilevati').' nel periodo'
                                .($abnormalEvents !== [] ? ', ultimo il '.\Illuminate\Support\Carbon::parse($abnormalEvents[0]['occurred_at'])->format('d/m/Y \a\l\l\e H:i') : '')
                                .'. Possibili cause: perdita di alimentazione, spegnimento forzato, blocco di sistema, UPS assente o instabile. Azione consigliata: verificare alimentazione, UPS, stabilità Windows e log locali.',
                        };
                        // Tier forzato a "ok" (verde) quando mostriamo "Non
                        // rilevato al momento della scansione" - richiesto
                        // esplicitamente, 16/09/2026: l'assenza di un dato
                        // negativo non deve leggersi come "attenzione"
                        // (grigio/nd), ma come "nessun problema osservato".
                        $abnormalTier = ($abnormalCount === null || $abnormalCount === 0) ? 'ok' : ($pc['abnormal_shutdowns_tier'] ?? 'nd');

                        // --- Eventi Windows da verificare ---
                        $windowsEvents = $pc['windows_events'] ?? null;
                        $windowsValue = ($windowsEvents === null || $windowsEvents['count'] === 0) ? 'Non rilevato al momento della scansione' : (string) $windowsEvents['count'];
                        $windowsTier = ($windowsEvents === null || $windowsEvents['count'] === 0) ? 'ok' : ($windowsEvents['severity'] ?? 'nd');
                        $windowsDetail = $windowsEvents === null
                            ? 'Non sono disponibili dati sufficienti per rilevare eventi Windows su questa postazione nel periodo.'
                            : $windowsEvents['description']
                                .($windowsEvents['last_event'] ? ' Ultimo evento: '.$windowsEvents['last_event']['label'].' ('.\Illuminate\Support\Carbon::parse($windowsEvents['last_event']['occurred_at'])->format('d/m/Y H:i').').' : '')
                                .' Azione: '.$windowsEvents['recommended_action'];

                        // --- Velocità rete ---
                        $networkSpeed = $pc['network_speed'] ?? 'Dato non disponibile';
                        $networkTier = $pc['network_speed_tier'] ?? 'nd';
                        $networkSpeedSort = '';
                        if (preg_match('/([\d.,]+)\s*([kmg])bps/i', (string) $networkSpeed, $matches) === 1) {
                            $speedNumber = (float) str_replace(',', '.', $matches[1]);
                            $networkSpeedSort = match (strtolower($matches[2])) {
                                'g' => $speedNumber * 1000,
                                'm' => $speedNumber,
                                'k' => $speedNumber / 1000,
                            };
                        }
                        $networkDetail = match ($networkTier) {
                            'ok' => "Velocità rilevata: {$networkSpeed}. Stato: regolare per una connessione via cavo moderna.",
                            'medium' => "Velocità rilevata: {$networkSpeed} invece di 1 Gbps. Il PC funziona comunque, ma la velocità può essere inferiore al previsto. Possibili cause: cavo di rete non idoneo, presa LAN, porta dello switch o negoziazione della scheda di rete. Azione: controllare cablaggio e porta switch.",
                            default => 'La velocità della scheda di rete non è disponibile per questa postazione nel periodo (dato fornito solo quando è configurata la diagnostica di rete avanzata).',
                        };

                        // --- Descrizione stato (compatta) ---
                        $statusWord = match (true) {
                            (int) $pc['score'] === 5 => 'Stato regolare',
                            (int) $pc['score'] === 4 => 'Da monitorare',
                            default => 'Da verificare',
                        };
                        $statusFilterBucket = match (true) {
                            (int) $pc['score'] <= 3 => 'critical',
                            (int) $pc['score'] === 4 => 'medium',
                            default => 'ok',
                        };

                        // --- Attributi data-* per filtro/ordinamento/ricerca
                        //     JS vanilla, offline (richiesto esplicitamente,
                        //     15/09/2026) - solo lettura dei valori già
                        //     calcolati sopra, nessun dato nuovo. ---
                        $diskPercentAttr = str_ends_with($pc['disk'], '%') ? (float) $pc['disk'] : '';
                        $ramPercentAttr = str_ends_with($pc['ram'], '%') ? (float) $pc['ram'] : '';
                        $cpuPercentAttr = str_ends_with($pc['cpu'], '%') ? (float) $pc['cpu'] : '';
                        $hasMissingData = in_array('nd', [$pc['uptime_tier'] ?? 'nd', $abnormalTier, $windowsTier, $networkTier], true);
                        $searchText = mb_strtolower(implode(' ', array_filter([
                            $pc['name'], $pc['ip'], $statusWord, $networkSpeed,
                            $pc['problems'] === 'Non rilevati' ? '' : $pc['problems_detail'],
                            $pc['description'],
                        ])));
                    @endphp
                    <tr
                        data-tutorial-point data-insight-key="pc_health" data-insight-value="{{ $pc['name'] }}" data-insight-severity="{{ $pc['score_tier'] }}"
                        data-pc-status="{{ $statusFilterBucket }}"
                        data-pc-missing="{{ $hasMissingData ? '1' : '0' }}"
                        data-pc-name="{{ $pc['name'] }}"
                        data-pc-score="{{ $pc['score'] }}"
                        data-pc-disk="{{ $diskPercentAttr }}"
                        data-pc-ram="{{ $ramPercentAttr }}"
                        data-pc-cpu="{{ $cpuPercentAttr }}"
                        data-pc-disk-low="{{ in_array($pc['disk_tier'], ['medium', 'critical'], true) ? '1' : '0' }}"
                        data-pc-ram-high="{{ $pc['ram_tier'] === 'critical' ? '1' : '0' }}"
                        data-pc-cpu-high="{{ $pc['cpu_tier'] === 'critical' ? '1' : '0' }}"
                        data-pc-uptime="{{ $uptimeTotalHours ?? '' }}"
                        data-pc-shutdowns="{{ $abnormalCount ?? '' }}"
                        data-pc-windows="{{ $windowsEvents['count'] ?? '' }}"
                        data-pc-network="{{ $networkSpeedSort }}"
                        data-pc-network-tier="{{ $networkTier }}"
                        data-pc-notes="{{ $pc['problems'] === 'Non rilevati' ? 0 : $pc['problems'] }}"
                        data-search-text="{{ $searchText }}"
                    >
                        <td data-insight-key="pc_name" data-insight-value="{{ $pc['name'] }}">{{ $pc['name'] }}{{ ($pc['monitoring_only_source'] ?? false) ? ' •' : '' }}</td>
                        <td data-insight-key="pc_ip" data-insight-value="{{ $pc['ip'] }}">{{ $pc['ip'] }}</td>
                        <td class="{{ $pc['score_tier'] }}" data-insight-key="status_pc" data-insight-value="{{ $pc['score'] }}" data-insight-severity="{{ $pc['score_tier'] }}">{{ $pc['score'] }}</td>
                        <td class="metric-{{ $pc['disk_tier'] }}" data-insight-key="disk_free" data-insight-value="{{ $pc['disk'] }}" data-insight-severity="{{ $pc['disk_tier'] }}">{{ $pc['disk'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'disk'])</td>
                        <td class="metric-{{ $pc['ram_tier'] }}" data-insight-key="ram_usage" data-insight-value="{{ $pc['ram'] }}" data-insight-severity="{{ $pc['ram_tier'] }}">{{ $pc['ram'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'ram'])</td>
                        <td class="metric-{{ $pc['cpu_tier'] }}" data-insight-key="cpu_usage" data-insight-value="{{ $pc['cpu'] }}" data-insight-severity="{{ $pc['cpu_tier'] }}">{{ $pc['cpu'] }}@include('monitoring-reports.partials.v2.hardware-value', ['pc' => $pc, 'kind' => 'cpu'])</td>
                        <td class="metric-{{ $pc['uptime_tier'] ?? 'nd' }}" data-insight-key="uptime_hours" data-insight-value="{{ $uptimeValue }}" data-insight-severity="{{ $pc['uptime_tier'] ?? 'nd' }}" data-insight-detail="{{ $uptimeDetail }}">{{ $uptimeValue }}</td>
                        <td class="metric-{{ $abnormalTier }}" data-insight-key="abnormal_shutdowns" data-insight-value="{{ $abnormalValue }}" data-insight-severity="{{ $abnormalTier }}" data-insight-detail="{{ $abnormalDetail }}">{{ $abnormalValue }}</td>
                        <td class="metric-{{ $windowsTier }}" data-insight-key="windows_events" data-insight-value="{{ $windowsValue }}" data-insight-severity="{{ $windowsTier }}" data-insight-detail="{{ $windowsDetail }}">{{ $windowsValue }}</td>
                        <td class="metric-{{ $networkTier }}" data-insight-key="network_speed" data-insight-value="{{ $networkSpeed }}" data-insight-severity="{{ $networkTier }}" data-insight-detail="{{ $networkDetail }}">{{ $networkSpeed }}</td>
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
        <script>
            // Filtro rapido/ricerca/ordinamento colonne per la tabella
            // Salute PC (richiesto esplicitamente, 15/09/2026) - JS
            // vanilla, nessuna libreria/CDN, funziona offline. Non tocca
            // data-insight-*: i popup Assistente Wi-Fire restano
            // invariati dopo ogni filtro/ordinamento (le righe si
            // nascondono/riordinano nel DOM, gli attributi restano intatti).
            (function () {
                var table = document.getElementById('pc-health-table');
                if (!table) return;
                var tbody = table.querySelector('tbody');
                var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr'));
                var defaultOrder = rows.slice();
                var toolbar = document.querySelector('.v2-pc-table-toolbar');
                var searchInput = toolbar ? toolbar.querySelector('[data-pc-search]') : null;
                var summaryText = toolbar ? toolbar.querySelector('[data-pc-summary-text]') : null;
                var baseSummary = summaryText ? summaryText.textContent : '';
                var activeFilter = 'all';
                var currentSort = null; // { key: string, direction: 1|-1 }

                function matchesFilter(row) {
                    switch (activeFilter) {
                        case 'all': return true;
                        case 'critical': case 'medium': case 'ok':
                            return row.dataset.pcStatus === activeFilter;
                        case 'nd': return row.dataset.pcMissing === '1';
                        case 'notes': return parseInt(row.dataset.pcNotes || '0', 10) > 0;
                        case 'shutdowns': return parseInt(row.dataset.pcShutdowns || '0', 10) > 0;
                        case 'windows': return parseInt(row.dataset.pcWindows || '0', 10) > 0;
                        case 'network': return row.dataset.pcNetworkTier === 'medium';
                        case 'disk': return row.dataset.pcDiskLow === '1';
                        case 'ram': return row.dataset.pcRamHigh === '1';
                        case 'cpu': return row.dataset.pcCpuHigh === '1';
                        default: return true;
                    }
                }

                function matchesSearch(row, query) {
                    if (!query) return true;
                    return (row.dataset.searchText || '').indexOf(query) !== -1;
                }

                function applyFilters() {
                    var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
                    var shown = 0;
                    rows.forEach(function (row) {
                        var visible = matchesFilter(row) && matchesSearch(row, query);
                        row.hidden = !visible;
                        if (visible) shown++;
                    });
                    if (summaryText) {
                        summaryText.textContent = (activeFilter === 'all' && !query)
                            ? baseSummary
                            : 'Mostrati ' + shown + ' di ' + rows.length + ' PC';
                    }
                }

                if (toolbar) {
                    toolbar.querySelectorAll('[data-pc-filter]').forEach(function (button) {
                        button.addEventListener('click', function () {
                            toolbar.querySelectorAll('[data-pc-filter]').forEach(function (b) { b.classList.remove('is-active'); });
                            button.classList.add('is-active');
                            activeFilter = button.dataset.pcFilter;
                            applyFilters();
                        });
                    });
                }
                if (searchInput) {
                    searchInput.addEventListener('input', applyFilters);
                }

                // --- Ordinamento colonne ---
                var sortReaders = {
                    name: function (row) { return (row.dataset.pcName || '').toLowerCase(); },
                    score: function (row) { return parseFloat(row.dataset.pcScore || '0'); },
                    disk: function (row) { return row.dataset.pcDisk === '' ? -1 : parseFloat(row.dataset.pcDisk); },
                    ram: function (row) { return row.dataset.pcRam === '' ? -1 : parseFloat(row.dataset.pcRam); },
                    cpu: function (row) { return row.dataset.pcCpu === '' ? -1 : parseFloat(row.dataset.pcCpu); },
                    uptime: function (row) { return row.dataset.pcUptime === '' ? -1 : parseFloat(row.dataset.pcUptime); },
                    shutdowns: function (row) { return row.dataset.pcShutdowns === '' ? -1 : parseFloat(row.dataset.pcShutdowns); },
                    windows: function (row) { return row.dataset.pcWindows === '' ? -1 : parseFloat(row.dataset.pcWindows); },
                    network: function (row) { return row.dataset.pcNetwork === '' ? -1 : parseFloat(row.dataset.pcNetwork); },
                    notes: function (row) { return parseFloat(row.dataset.pcNotes || '0'); }
                };

                table.querySelectorAll('[data-pc-sort]').forEach(function (button) {
                    button.addEventListener('click', function (event) {
                        // Non deve anche aprire il popup Assistente Wi-Fire
                        // dell'intestazione (data-insight-key sul <th>
                        // genitore) - vedi il listener a livello di
                        // document in v2-tutorial.blade.php.
                        event.stopPropagation();
                        var key = button.dataset.pcSort;
                        var reader = sortReaders[key];
                        if (!reader) return;
                        var direction = (currentSort && currentSort.key === key) ? -currentSort.direction : 1;
                        currentSort = { key: key, direction: direction };
                        table.querySelectorAll('[data-pc-sort-arrow]').forEach(function (arrow) { arrow.textContent = ''; });
                        var arrow = button.querySelector('[data-pc-sort-arrow]');
                        if (arrow) arrow.textContent = direction === 1 ? '▲' : '▼';

                        var sorted = rows.slice().sort(function (a, b) {
                            var va = reader(a), vb = reader(b);
                            if (va < vb) return -1 * direction;
                            if (va > vb) return 1 * direction;
                            return 0;
                        });
                        sorted.forEach(function (row) { tbody.appendChild(row); });
                    });
                });

                // In stampa/PDF la tabella deve restare nell'ordine di
                // priorità di partenza (richiesto esplicitamente) -
                // qualunque filtro/ordinamento applicato a schermo viene
                // annullato prima di stampare, e ripristinato dopo (stesso
                // principio già usato per i grafici in completeChartsForPrint()).
                var restoreAfterPrint = null;
                window.addEventListener('beforeprint', function () {
                    restoreAfterPrint = { filter: activeFilter, search: searchInput ? searchInput.value : '', sort: currentSort };
                    rows.forEach(function (row) { row.hidden = false; });
                    defaultOrder.forEach(function (row) { tbody.appendChild(row); });
                });
                window.addEventListener('afterprint', function () {
                    if (!restoreAfterPrint) return;
                    if (restoreAfterPrint.sort) {
                        var btn = table.querySelector('[data-pc-sort="' + restoreAfterPrint.sort.key + '"]');
                        if (btn) { currentSort = null; btn.click(); if (restoreAfterPrint.sort.direction === -1) btn.click(); }
                    }
                    if (searchInput) searchInput.value = restoreAfterPrint.search;
                    var filterBtn = toolbar ? toolbar.querySelector('[data-pc-filter="' + restoreAfterPrint.filter + '"]') : null;
                    if (filterBtn) filterBtn.click(); else applyFilters();
                    restoreAfterPrint = null;
                });
            }());
        </script>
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
</section>
