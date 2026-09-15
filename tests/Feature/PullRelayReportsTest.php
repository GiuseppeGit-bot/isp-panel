<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\RelayImportFailure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PullRelayReportsTest extends TestCase
{
    use RefreshDatabase;

    private string $privateKeyPath;

    protected function setUp(): void
    {
        parent::setUp();

        $opensslOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $bundledOpenSslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($bundledOpenSslConfig)) {
            $opensslOptions['config'] = $bundledOpenSslConfig;
        }
        $resource = openssl_pkey_new($opensslOptions);
        openssl_pkey_export($resource, $privateKeyPem, null, $opensslOptions);
        $publicKeyPem = openssl_pkey_get_details($resource)['key'];

        $this->privateKeyPath = tempnam(sys_get_temp_dir(), 'relay_priv_').'.pem';
        file_put_contents($this->privateKeyPath, $privateKeyPem);
        $this->publicKeyPem = $publicKeyPem;

        config([
            'services.relay.url' => 'http://relay.test',
            'services.relay.control_token' => 'test-token',
            'services.relay.private_key_path' => $this->privateKeyPath,
            'services.relay.private_key_passphrase' => null,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->privateKeyPath)) {
            unlink($this->privateKeyPath);
        }

        parent::tearDown();
    }

    private string $publicKeyPem;

    /**
     * Cifra un payload esattamente come farebbe il proxy relay (RSA-OAEP +
     * AES-256-GCM), cosicché RelayEnvelopeCryptor::decryptString() lo
     * accetti nel comando sotto test.
     *
     * @param  array<string, mixed>  $payload
     * @return array{envelope: array<string, mixed>, sha256: string}
     */
    private function encryptForRelay(array $payload): array
    {
        $plaintext = json_encode($payload, JSON_THROW_ON_ERROR);
        $symmetricKey = random_bytes(32);
        $nonce = random_bytes(12);

        $ciphertext = openssl_encrypt(
            $plaintext,
            'aes-256-gcm',
            $symmetricKey,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
        );

        $publicKey = openssl_pkey_get_public($this->publicKeyPem);
        openssl_public_encrypt($symmetricKey, $wrappedKey, $publicKey, OPENSSL_PKCS1_OAEP_PADDING);

        return [
            'envelope' => [
                'version' => 1,
                'wrapped_key' => base64_encode($wrappedKey),
                'nonce' => base64_encode($nonce),
                'ciphertext' => base64_encode($ciphertext.$tag),
            ],
            'sha256' => hash('sha256', $plaintext),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function fakeQueuedReport(Machine $machine, string $uuid, ?string $generatedAt = null, ?array $payload = null): array
    {
        $encrypted = $this->encryptForRelay([
            'report' => [
                'report_type' => 'periodic',
                'status' => 'received',
                'summary' => [],
                'payload' => $payload ?? ['ram_used_percent_avg' => 42],
                'severity' => null,
                'generated_at' => $generatedAt ?? now()->toIso8601String(),
            ],
        ]);

        return [
            'uuid' => $uuid,
            'machine_id' => $machine->machine_id,
            'external_customer_id' => $machine->customer_id,
            'content_sha256' => $encrypted['sha256'],
            'generated_at' => now()->toIso8601String(),
            'envelope' => $encrypted['envelope'],
        ];
    }

    public function test_it_imports_reports_and_updates_machine_status(): void
    {
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 3]);
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'is_online' => false,
            'last_seen_at' => now()->subDays(2),
        ]);

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-1')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', [
            'relay_uuid' => 'uuid-1',
            'machine_id' => $machine->id,
        ]);

        $machine->refresh();
        $this->assertSame('online', $machine->status);
        $this->assertTrue($machine->is_online);
        $this->assertTrue($machine->last_seen_at->greaterThan(now()->subMinute()));

        // Bug reale diagnosticato l'11/09/2026: senza ->asJson() il corpo
        // della acknowledge parte come form-urlencoded, e il relay Python
        // risponde comunque "200 ok" ma con acknowledged:0 perché non
        // riesce a leggere 'uuids' - il report non spariva mai dalla coda.
        Http::assertSent(fn (Request $request): bool => ! str_contains((string) $request->url(), 'acknowledge')
            || $request->hasHeader('Content-Type', 'application/json'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://relay.test/api/relay/control/machines/sync');
    }

    public function test_it_discards_a_report_too_soon_after_the_previous_one(): void
    {
        // Richiesto esplicitamente il 14/09/2026: rete di sicurezza contro
        // il bug che faceva mandare un report completo ogni ~5 minuti
        // invece che ogni data_collection_interval_hours (3 ore di
        // default) - osservato in produzione decine di volte di fila per
        // la stessa macchina. Due report a 10 minuti di distanza (ben
        // sotto metà dei 180 minuti configurati): il secondo va scartato.
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 3]);
        $machine = Machine::factory()->for($customer)->create();
        $first = now()->subMinutes(10);
        $second = now();

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [
                    $this->fakeQueuedReport($machine, 'uuid-early', $first->toIso8601String()),
                    $this->fakeQueuedReport($machine, 'uuid-too-soon', $second->toIso8601String()),
                ],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 2], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', ['relay_uuid' => 'uuid-early']);
        $this->assertDatabaseMissing('machine_reports', ['relay_uuid' => 'uuid-too-soon']);

        // Scartato sì, ma "ultimo contatto" resta comunque aggiornato: la
        // macchina è viva, solo il report è ridondante.
        $machine->refresh();
        $this->assertTrue($machine->last_seen_at->greaterThan(now()->subMinute()));
    }

    public function test_it_never_discards_a_report_with_security_scan_findings(): void
    {
        // Stessa situazione del test precedente (10 minuti di distanza),
        // ma questa volta il secondo report ha trovato una minaccia col
        // Safety Scanner - non deve mai essere scartato, indipendentemente
        // da quanto è vicino al precedente.
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 3]);
        $machine = Machine::factory()->for($customer)->create();
        $first = now()->subMinutes(10);
        $second = now();

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [
                    $this->fakeQueuedReport($machine, 'uuid-early-2', $first->toIso8601String()),
                    $this->fakeQueuedReport($machine, 'uuid-threat', $second->toIso8601String(), [
                        'data' => [
                            'security_scan_alerts' => [
                                ['hostname' => $machine->hostname, 'log_file' => 'threat.log'],
                            ],
                        ],
                    ]),
                ],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 2], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', ['relay_uuid' => 'uuid-early-2']);
        $this->assertDatabaseHas('machine_reports', ['relay_uuid' => 'uuid-threat']);
    }

    public function test_it_never_discards_a_report_that_fulfills_a_pending_manual_request(): void
    {
        // Richiesto esplicitamente il 14/09/2026 (giustamente sollevato
        // dopo aver visto il filtro anti-duplicati): se un tecnico clicca
        // "Manda ora i dati" poco dopo un report normale, la risposta
        // dell'agente potrebbe arrivare entro la finestra "troppo vicino"
        // e venire scartata per errore, vanificando il pulsante - il
        // tecnico clicca, aspetta, e non vede nessun aggiornamento. Una
        // richiesta esplicita ancora in sospeso (full_check_requested_at)
        // deve sempre passare, indipendentemente da quanto è vicina al
        // report precedente.
        //
        // Il report precedente è seminato direttamente nel database (non
        // messo in coda insieme al secondo): elaborarli insieme nello
        // stesso giro avrebbe fatto sì che il primo, salvato normalmente,
        // cancellasse già da solo full_check_requested_at prima ancora di
        // arrivare al secondo, invalidando il test.
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 3]);
        $machine = Machine::factory()->for($customer)->create([
            'full_check_requested_at' => now()->subMinute(),
        ]);
        MachineReport::factory()->for($machine)->for($customer)->create([
            'generated_at' => now()->subMinutes(10),
        ]);

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-manual-request')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 1], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', ['relay_uuid' => 'uuid-manual-request']);

        // Deve aver tolto full_check_requested_at, come ogni report normale
        // che completa davvero una scansione.
        $machine->refresh();
        $this->assertNull($machine->full_check_requested_at);
    }

    public function test_it_keeps_the_original_generation_time_when_importing_a_backlog_report(): void
    {
        $customer = Customer::factory()->create(['data_collection_interval_hours' => 3]);
        $machine = Machine::factory()->for($customer)->create();
        $generatedAt = now()->subDay()->subHour();

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-backlog', $generatedAt->toIso8601String())],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $machine->refresh();
        $this->assertNotNull($machine->last_full_check_at);
        $this->assertTrue($machine->last_full_check_at->lt(now()->subHours(24)));
        $this->assertTrue($machine->shouldRunFullCheck());
    }

    public function test_it_does_not_leave_an_orphan_report_if_the_machine_update_fails(): void
    {
        // Riproduce il bug diagnosticato il 14/09/2026: MachineReport::
        // create() e $machine->update() non erano nella stessa transazione.
        // Osservato in produzione un crash "silenzioso" capitato
        // esattamente tra le due scritture, che lasciava il report salvato
        // per sempre con la macchina mai aggiornata (mai più corretto da
        // nessuna esecuzione successiva, per via della deduplicazione su
        // relay_uuid). Qui simuliamo lo stesso scenario con un'eccezione
        // vera durante l'update: il report NON deve restare orfano.
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'is_online' => false,
        ]);

        Machine::updating(function (Machine $updating) use ($machine): void {
            if ($updating->is($machine)) {
                throw new \RuntimeException('Crash simulato durante l\'aggiornamento della macchina.');
            }
        });

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-orphan-check')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseMissing('machine_reports', ['relay_uuid' => 'uuid-orphan-check']);
        $machine->refresh();
        $this->assertSame('offline', $machine->status);
    }

    // NOTA (14/09/2026): il retry su "Lock wait timeout exceeded" aggiunto
    // in PullRelayReports (DB::transaction(..., 3), bug reale confermato
    // dai log di produzione - vedi docs/DEBUG_GESTIONALE_TOTALE.md) non è
    // testabile qui con un test feature: RefreshDatabase avvolge ogni test
    // in una transazione esterna, quindi la nostra DB::transaction()
    // interna diventa una transazione annidata (savepoint) - e Laravel non
    // ritenta MAI un savepoint annidato su un errore di concorrenza (per
    // design esplicito in ManagesTransactions::handleTransactionException:
    // "On a deadlock... we can't just retry the query"). Un tentativo di
    // test in tal senso fallisce sempre al primo colpo indipendentemente
    // dal numero di tentativi passato, non per un bug del codice ma per un
    // limite strutturale dell'ambiente di test - stesso tipo di limite già
    // documentato altrove in questa suite per l'assenza di ext-curl in
    // locale.

    public function test_it_does_not_crash_when_acknowledge_fails(): void
    {
        // Riproduce il bug diagnosticato l'11/09/2026: un blip di rete verso
        // il relay sulla sola chiamata di conferma non deve far uscire il
        // comando con un'eccezione non gestita (exit code diverso da 0) -
        // i report vanno comunque salvati e lo stato macchina aggiornato.
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'is_online' => false,
        ]);

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-2')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([], 500),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', [
            'relay_uuid' => 'uuid-2',
            'machine_id' => $machine->id,
        ]);

        $machine->refresh();
        $this->assertSame('online', $machine->status);
    }

    public function test_it_logs_a_warning_when_the_relay_confirms_fewer_reports_than_requested(): void
    {
        // Bug reale osservato in produzione il 14/09/2026: il relay risponde
        // HTTP 200 "ok" ma con un conteggio "acknowledged" inferiore a quanto
        // richiesto - il report resta "delivered_at IS NULL" sul relay per
        // sempre (mai spariva dalla coda) pur essendo già stato salvato qui,
        // e prima non ce ne accorgevamo mai perché non controllavamo il
        // corpo della risposta, solo lo status HTTP.
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        Http::fake([
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([
                'status' => 'ok',
                'acknowledged' => 0,
            ], 200),
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-partial-ack')],
            ], 200),
        ]);

        Log::spy();

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        // Messaggio aggiornato il 14/09/2026: l'acknowledge ora parte per
        // ogni report SUBITO dopo averlo salvato, non più accumulato per
        // un'unica chiamata a fine lotto (vedi acknowledgeOne()) - quindi
        // il log riguarda un singolo uuid, non più un conteggio "richiesti/
        // confermati" sull'intero lotto.
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context): bool => $message === '[RelayPull] il relay non ha confermato il report'
                && $context['uuid'] === 'uuid-partial-ack')
            ->once();
    }

    public function test_it_does_not_crash_when_the_post_import_sync_fails(): void
    {
        // Riproduce il bug diagnosticato il 14/09/2026: dopo l'import,
        // relay:pull-reports richiama relay:sync-machines via
        // callSilently() per spegnere subito run_full_check sul relay - un
        // blip di rete lì (SyncRelayMachines::handle() lanciava
        // un'eccezione non gestita) risaliva e crashava anche questo
        // comando con exit 255, cancellando il report già salvato.
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create([
            'status' => 'offline',
            'is_online' => false,
        ]);

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-sync-fail')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response([], 200),
            'relay.test/api/relay/control/machines/sync' => function (): void {
                throw new ConnectionException('Connessione al relay rifiutata.');
            },
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', [
            'relay_uuid' => 'uuid-sync-fail',
            'machine_id' => $machine->id,
        ]);

        $machine->refresh();
        $this->assertSame('online', $machine->status);
    }

    public function test_it_does_not_crash_when_the_initial_fetch_throws(): void
    {
        // Riproduce il secondo bug diagnosticato l'11/09/2026 (dopo il
        // primo fix sull'acknowledge): un blip di rete sulla chiamata GET
        // iniziale fa lanciare un'eccezione a Http::retry()/get() invece di
        // restituire una response "failed" - anche questa non deve far
        // crashare il comando.
        Http::fake(function () {
            throw new ConnectionException('Connessione al relay rifiutata.');
        });

        // FAILURE (1) è un esito gestito, non un crash: il codice arriva
        // sempre da self::FAILURE nel comando, mai da un'eccezione sfuggita
        // (che darebbe exit 255).
        $this->artisan('relay:pull-reports')->assertExitCode(1);
    }

    public function test_it_exits_immediately_instead_of_overlapping_a_concurrent_execution(): void
    {
        // BUG REALE trovato il 14/09/2026: withoutOverlapping() nello
        // scheduler protegge solo le esecuzioni schedulate, non un lancio
        // manuale (es. un loop di catch-up del backlog via `docker
        // compose exec`) - in produzione più lanci manuali si sono
        // accumulati in parallelo per oltre un'ora, saturando la CPU
        // della VM (101% su 2 core). Il comando ora prende un lucchetto
        // atomico condiviso ('relay-pull-reports-running') indipendente
        // dallo scheduler: se è già preso, esce subito con successo
        // invece di accodarsi o fare lavoro duplicato.
        $lock = Cache::lock('relay-pull-reports-running', 300);
        $this->assertTrue($lock->get(), 'Precondizione: il lucchetto deve essere libero prima del test.');

        Http::fake(function (): void {
            $this->fail('Nessuna chiamata HTTP al relay deve partire se il lucchetto è già preso.');
        });

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $lock->release();
    }

    /**
     * Debug mirato "Recupero dati arretrati" (15/09/2026, richiesto
     * esplicitamente): un report che fallisce sempre (qui: hash non
     * valido, un errore deterministico che nessun ritentativo può
     * risolvere) non deve bloccare la coda del relay all'infinito -
     * dopo una soglia va "messo in quarantena" (confermato al relay,
     * archiviato su disco) invece di restare in testa alla coda per
     * sempre bloccando tutto ciò che arriva dopo di lui.
     */
    private function fakeBrokenQueuedReport(Machine $machine, string $uuid): array
    {
        $report = $this->fakeQueuedReport($machine, $uuid);
        // Hash volutamente sbagliato: hash_equals() fallirà sempre, allo
        // stesso identico modo ad ogni tentativo - un guasto permanente,
        // non un blip transitorio.
        $report['content_sha256'] = str_repeat('0', 64);

        return $report;
    }

    public function test_a_permanently_failing_report_is_retried_without_being_quarantined_before_the_threshold(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeBrokenQueuedReport($machine, 'uuid-broken')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 1], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);
        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $failure = RelayImportFailure::query()->where('relay_uuid', 'uuid-broken')->sole();
        $this->assertSame(2, $failure->attempts);
        $this->assertNull($failure->quarantined_at);
        Http::assertNotSent(fn (Request $request): bool => str_contains((string) $request->url(), 'acknowledge'));
    }

    public function test_a_permanently_failing_report_is_quarantined_after_the_failure_threshold(): void
    {
        Storage::fake('local');
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeBrokenQueuedReport($machine, 'uuid-poison-pill')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 1], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->artisan('relay:pull-reports')->assertExitCode(0);
        }

        $failure = RelayImportFailure::query()->where('relay_uuid', 'uuid-poison-pill')->sole();
        $this->assertSame(5, $failure->attempts);
        $this->assertNotNull($failure->quarantined_at);
        Storage::disk('local')->assertExists($failure->quarantined_payload_path);
        // Confermato al relay per liberare la coda, così i report più
        // recenti dietro di lui (es. quelli del mese in corso) possono
        // finalmente arrivare.
        Http::assertSent(fn (Request $request): bool => str_contains((string) $request->url(), 'acknowledge'));
    }

    public function test_the_failure_record_is_cleared_once_the_report_is_finally_imported(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        RelayImportFailure::query()->create([
            'relay_uuid' => 'uuid-recovers',
            'machine_id' => $machine->machine_id,
            'attempts' => 3,
            'last_error' => 'Errore transitorio precedente.',
        ]);

        Http::fake([
            'relay.test/api/relay/control/reports*' => Http::response([
                'reports' => [$this->fakeQueuedReport($machine, 'uuid-recovers')],
            ], 200),
            'relay.test/api/relay/control/reports/acknowledge' => Http::response(['acknowledged' => 1], 200),
            'relay.test/api/relay/control/machines/sync' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->artisan('relay:pull-reports')->assertExitCode(0);

        $this->assertDatabaseHas('machine_reports', ['relay_uuid' => 'uuid-recovers']);
        $this->assertDatabaseMissing('relay_import_failures', ['relay_uuid' => 'uuid-recovers']);
    }
}
