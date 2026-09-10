{{--
    Apparati di rete: fisso, NON dentro $report->html (stessa idea di
    security-summary-chart/presence-by-user) - tolta da lì su richiesta
    esplicita: un dato tecnico utile a chi gestisce il cliente (switch/AP/
    firewall/router monitorati da Zabbix, non PC), non da mandare nel
    report che il cliente riceve. Per questo è incluso SOLO in
    show.blade.php, mai in print.blade.php.

    @param list<array{name:string, ip:string, status_tier:string, status_label:string, firmware_current:string, firmware_tier:string, firmware_label:string, problems_tier:string, problems:string}> $devices
--}}
@if (! empty($devices))
    <h2>Apparati di rete monitorati ({{ count($devices) }})</h2>
    <table class="network-devices-table v2-semantic-table">
        <thead>
            <tr>
                <th>Nome</th>
                <th>IP</th>
                <th>Stato</th>
                <th>Firmware installato</th>
                <th>Aggiornamento firmware</th>
                <th>Problemi attivi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($devices as $device)
                <tr>
                    <td>{!! $device['name'] !!}</td>
                    <td>{!! $device['ip'] !!}</td>
                    <td class="metric-{{ $device['status_tier'] }}">{{ $device['status_label'] }}</td>
                    <td>{!! $device['firmware_current'] !!}</td>
                    <td class="metric-{{ $device['firmware_tier'] }}">{{ $device['firmware_label'] }}</td>
                    <td class="metric-{{ $device['problems_tier'] }}">{!! $device['problems'] !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
