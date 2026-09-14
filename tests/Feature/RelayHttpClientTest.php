<?php

namespace Tests\Feature;

use App\Support\RelayHttpClient;
use GuzzleHttp\Handler\CurlFactory;
use Illuminate\Http\Client\PendingRequest;
use ReflectionMethod;
use ReflectionProperty;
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

    public function test_the_options_never_conflict_with_guzzles_own_protocol_handling(): void
    {
        // BUG REALE trovato in produzione il 14/09/2026, poche ore dopo il
        // tentativo HTTP/1.1: CURLOPT_HTTP_VERSION dentro l'opzione 'curl'
        // fa scattare GuzzleHttp\Handler\CurlFactory::
        // rejectConflictingCurlOptions() PRIMA ANCORA di provare la
        // connessione - ha rotto TUTTE le chiamate al relay (nessuna
        // arrivava più a destinazione). Http::fake() nei test sopra non lo
        // intercetta mai perché non passa mai dal vero gestore Guzzle -
        // questo test invoca lo stesso identico controllo di Guzzle
        // direttamente sulle opzioni reali di RelayHttpClient, in modo che
        // una regressione come questa non possa più sfuggire.
        if (! extension_loaded('curl')) {
            $this->markTestSkipped('Richiede ext-curl (assente in questo ambiente di test locale).');
        }

        $options = new ReflectionProperty(PendingRequest::class, 'options');
        $options->setAccessible(true);

        $reject = new ReflectionMethod(CurlFactory::class, 'rejectConflictingCurlOptions');
        $reject->setAccessible(true);

        // Non deve lanciare GuzzleHttp\Exception\InvalidArgumentException.
        $reject->invoke(null, $options->getValue(RelayHttpClient::pending()));
        $this->assertTrue(true);
    }
}
