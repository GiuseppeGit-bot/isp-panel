{{--
    "Eventi Windows da verificare" (Fase 3 "Nuovi controlli PC", 15/09/2026,
    richiesto esplicitamente) - dato orientato al PC, non alla persona:
    spegnimenti anomali (Event ID 6008) e riavvii inattesi (inferiti da
    avvii senza uno spegnimento osservato in mezzo), aggregati da
    DeviceUptimeAnalyzer::windowsEventsSummary() dentro
    MonitoringReport::device_uptime_summary. Nessun altro Event ID oggi:
    il payload dell'agente non porta ancora BugCheck/WHEA/Service Control
    Manager/Ntfs/Disk - vedi la roadmap per cosa manca e va aggiunto in
    Bot V2, invece di inventare dati qui.

    Terminologia prudente (richiesta esplicitamente): MAI "PC guasto" o
    "errore certo" - solo "Regolare"/"Da monitorare"/"Da verificare".

    @param list<array{computer: string, windows_events: array{count:int, severity:string, last_event: array{type:string,label:string,occurred_at:string}|null, description:string, recommended_action:string}}> $devices
--}}
@php
    $devicesWithEvents = collect($devices ?? [])->filter(fn (array $device) => isset($device['windows_events']));
@endphp
@if ($devicesWithEvents->isNotEmpty())
    <h2 id="windows-events" data-insight-key="windows_events" data-insight-value="Eventi Windows da verificare">Eventi Windows da verificare</h2>
    <p class="v2-data-note">Segnali tecnici rilevati dal sistema operativo delle postazioni nel periodo - non indicano necessariamente un guasto.</p>
    <table id="windows-events-table" class="health-table v2-compact-table v2-semantic-table" data-tutorial-point>
        <thead>
            <tr>
                <th data-insight-key="pc_name" data-insight-value="PC">PC</th>
                <th data-insight-key="windows_events_count" data-insight-value="Eventi rilevati">Eventi rilevati</th>
                <th data-insight-key="windows_events_status" data-insight-value="Stato">Stato</th>
                <th data-insight-key="windows_events_last" data-insight-value="Ultimo evento">Ultimo evento</th>
                <th data-insight-key="recommended_action" data-insight-value="Azione consigliata">Azione consigliata</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($devicesWithEvents as $device)
                @php
                    $events = $device['windows_events'];
                    $statusLabel = match ($events['severity']) {
                        'critical' => 'Da verificare',
                        'medium' => 'Da monitorare',
                        default => 'Regolare',
                    };
                    $lastEventLabel = $events['last_event']
                        ? $events['last_event']['label'].' ('.\Illuminate\Support\Carbon::parse($events['last_event']['occurred_at'])->format('d/m/Y H:i').')'
                        : 'Nessuno';
                @endphp
                <tr data-tutorial-point data-insight-key="windows_events" data-insight-value="{{ $device['computer'] }}" data-insight-severity="{{ $events['severity'] }}" data-insight-detail="{{ $events['description'] }}">
                    <td data-insight-key="pc_name" data-insight-value="{{ $device['computer'] }}">{{ $device['computer'] }}</td>
                    <td class="metric-{{ $events['severity'] }}" data-insight-key="windows_events_count" data-insight-value="{{ $events['count'] }}" data-insight-severity="{{ $events['severity'] }}">{{ $events['count'] }}</td>
                    <td class="metric-{{ $events['severity'] }}" data-insight-key="windows_events_status" data-insight-value="{{ $statusLabel }}" data-insight-severity="{{ $events['severity'] }}">{{ $statusLabel }}</td>
                    <td data-insight-key="windows_events_last" data-insight-value="{{ $lastEventLabel }}">{{ $lastEventLabel }}</td>
                    <td data-insight-key="recommended_action" data-insight-value="{{ $events['recommended_action'] }}">{{ $events['recommended_action'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
