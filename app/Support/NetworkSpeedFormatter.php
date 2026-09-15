<?php

namespace App\Support;

/**
 * Fase 2 "Estensione bot per dati hardware/rete" (15/09/2026, richiesto
 * esplicitamente): estratta da ZabbixApiService::formatNetworkSpeed()
 * (che continua a usarla) per essere condivisa anche dalla raccolta
 * diretta via WifireAgent (WindowsHostReportRenderer::hostFromRemoteMetrics()),
 * così un cliente con Zabbix e uno senza vedono la stessa identica
 * etichetta ("1,0 Gbps"/"100 Mbps") per la stessa velocità, indipendentemente
 * da quale delle due fonti l'ha misurata.
 */
class NetworkSpeedFormatter
{
    public static function format(int|float|null $bitsPerSecond): ?string
    {
        if ($bitsPerSecond === null || $bitsPerSecond <= 0) {
            return null;
        }

        $mbps = $bitsPerSecond / 1_000_000;

        return $mbps >= 1000
            ? number_format($mbps / 1000, 1, ',', '').' Gbps'
            : number_format($mbps, 0, ',', '').' Mbps';
    }
}
