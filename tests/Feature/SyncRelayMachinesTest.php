<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncRelayMachinesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.relay.url' => 'http://relay.test',
            'services.relay.control_token' => 'test-token',
        ]);
    }

    public function test_it_sends_the_sync_request_as_real_json(): void
    {
        // Riproduce il bug diagnosticato l'11/09/2026: senza ->asJson() il
        // corpo della richiesta parte come form-urlencoded invece di JSON,
        // e il relay Python (che fa json.loads(body)) non legge mai
        // correttamente i dati - risponde comunque "200 ok" ma senza
        // applicare nulla (incluso il flag run_full_check per "manda ora i
        // dati", che di fatto non arrivava mai agli agenti).
        $customer = Customer::factory()->create();
        Machine::factory()->for($customer)->create([
            'api_token_hash' => hash('sha256', 'token'),
        ]);

        Http::fake([
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:sync-machines')->assertExitCode(0);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'http://relay.test/api/relay/control/machines/sync'
                && $request->hasHeader('Content-Type', 'application/json')
                && is_array($request->data())
                && array_key_exists('machines', $request->data());
        });
    }

    public function test_it_does_not_crash_when_the_relay_connection_fails(): void
    {
        // Riproduce il bug diagnosticato il 14/09/2026: relay:pull-reports
        // richiama questo comando via callSilently() subito dopo ogni
        // import - un blip di rete qui non deve crashare con un'eccezione
        // non gestita (altrimenti risale e fa crashare anche il chiamante).
        Http::fake(function (): void {
            throw new ConnectionException('Connessione al relay rifiutata.');
        });

        $this->artisan('relay:sync-machines')->assertExitCode(1);
    }
}
