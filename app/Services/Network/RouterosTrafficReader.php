<?php

namespace App\Services\Network;

use App\Contracts\NasTrafficReader;

/**
 * Legge il traffico istantaneo di un'interfaccia PPPoE dinamica sul BRAS MikroTik
 * (/interface/monitor-traffic once). Sola lettura, riusa il client API della sonda.
 */
class RouterosTrafficReader extends RouterosApiProbe implements NasTrafficReader
{
    public function pppoeTraffic(string $host, int $port, string $apiUser, string $apiPassword, bool $tls, string $pppoeUsername, float $timeout = 4.0): array
    {
        $interface = "<pppoe-{$pppoeUsername}>";
        $socket = $this->open($host, $port, $tls, $timeout);

        try {
            $login = $this->command($socket, ['/login', '=name='.$apiUser, '=password='.$apiPassword]);
            $this->assertNotTrap($login, NetworkProbeException::AUTH);

            $reply = $this->command($socket, ['/interface/monitor-traffic', '=interface='.$interface, '=once=']);
            foreach ($reply as $sentence) {
                if (($sentence[0] ?? '') === '!trap') {
                    throw new NetworkProbeException("Sessione PPPoE {$pppoeUsername} non trovata sul BRAS (interfaccia {$interface}).", NetworkProbeException::PROTOCOL);
                }
            }
            $row = $this->firstRow($reply);
        } finally {
            fclose($socket);
        }

        if ($row === []) {
            throw new NetworkProbeException("Nessun dato di traffico per {$interface}.", NetworkProbeException::PROTOCOL);
        }

        // Sul BRAS rx = ciò che arriva dal cliente (upload), tx = ciò che va al cliente (download).
        return [
            'interface' => $row['name'] ?? $interface,
            'download_bps' => (int) ($row['tx-bits-per-second'] ?? 0),
            'upload_bps' => (int) ($row['rx-bits-per-second'] ?? 0),
        ];
    }
}
