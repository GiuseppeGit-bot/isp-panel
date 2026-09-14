<?php

namespace App\Support;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Client HTTP condiviso per tutte le chiamate al proxy relay
 * (PullRelayReports, SyncRelayMachines).
 *
 * Tentativo mirato trovato in code review il 14/09/2026 per i crash
 * exit 255 "silenziosi" mai spiegati da un'eccezione PHP normale (vedi
 * docs/DEBUG_GESTIONALE_TOTALE.md): forziamo HTTP/1.1 e connessioni
 * sempre fresche (mai riusate tra un tentativo e un retry). Pattern noto
 * di crash nativi in curl: multiplexing HTTP/2 e riuso di connessione su
 * reti VPN instabili con MTU ridotto (Tailscale) possono corrompere lo
 * stato interno di curl invece di restituire un errore PHP normale - non
 * è una certezza (nessuno strumento a disposizione per confermarlo con
 * uno stack trace nativo), ma è la causa più plausibile compatibile con
 * "nessuna eccezione mai loggata" osservato più volte in produzione.
 */
class RelayHttpClient
{
    public static function pending(): PendingRequest
    {
        $client = Http::acceptJson();

        // Guardia esplicita invece di dare per scontato ext-curl: Guzzle lo
        // richiede quasi sempre in produzione, ma non è detto che sia
        // caricato in ogni ambiente (es. i test in locale su Windows in
        // questo progetto ne sono privi) - senza questo controllo le
        // costanti CURLOPT_* non esisterebbero nemmeno, causando un errore
        // fatale invece del solo mancato tentativo di mitigazione.
        if (extension_loaded('curl')) {
            $client = $client->withOptions([
                'curl' => [
                    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                    CURLOPT_FRESH_CONNECT => true,
                    CURLOPT_FORBID_REUSE => true,
                ],
            ]);
        }

        return $client;
    }
}
