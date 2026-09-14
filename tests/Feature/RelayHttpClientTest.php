<?php

namespace Tests\Feature;

use App\Support\RelayHttpClient;
use Illuminate\Http\Client\PendingRequest;
use Tests\TestCase;

class RelayHttpClientTest extends TestCase
{
    public function test_it_returns_a_pending_request_regardless_of_the_curl_extension(): void
    {
        // Tentativo mirato del 14/09/2026 per i crash exit 255 "silenziosi"
        // mai spiegati da un'eccezione PHP (vedi docs/DEBUG_GESTIONALE_
        // TOTALE.md): non deve mai lanciare, con o senza ext-curl caricata
        // (in questo progetto l'ambiente di test in locale ne è privo).
        $client = RelayHttpClient::pending();

        $this->assertInstanceOf(PendingRequest::class, $client);
    }
}
