<?php

namespace App\Console\Commands;

use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\RelayImportFailure;
use App\Support\RelayEnvelopeCryptor;
use App\Support\RelayHttpClient;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use JsonException;
use Throwable;

#[Signature('relay:pull-reports {--limit=25} {--loop : Gira in continuo invece di uscire dopo un giro solo - vedi doc sopra handle()}')]
#[Description('Scarica, verifica e importa nel gestionale i report cifrati presenti sul proxy cloud')]
class PullRelayReports extends Command
{
    /**
     * BUG DI PRODOTTO (non un bug di codice) trovato il 14/09/2026,
     * richiesto esplicitamente dall'utente: "non ci deve stare neanche
     * un secondo sul proxy". Lo scheduler girava una volta al minuto
     * (routes/console.php, everyMinute()) - un report poteva quindi
     * restare in coda sul relay fino a 60 secondi prima di essere
     * scaricato, anche a sistema sano. `--loop` trasforma il comando da
     * "un giro e esco" a un processo che non esce mai: prende il
     * lucchetto UNA VOLTA SOLA all'avvio (non per ogni giro, altrimenti
     * un altro processo potrebbe infilarsi tra un giro e l'altro) e lo
     * tiene per tutta la vita del processo, ripetendo pull() in loop con
     * una pausa breve tra un giro e l'altro SOLO quando la coda risulta
     * vuota (se c'è del lavoro da fare, il giro successivo parte subito,
     * senza aspettare). Va lanciato come processo a sé (vedi il servizio
     * dedicato "relay-poller" in docker-compose.yml), non dallo
     * scheduler - un comando "in loop" dentro schedule:work bloccherebbe
     * per sempre ogni altro comando schedulato dopo di lui.
     */
    private const IDLE_SLEEP_SECONDS = 2;

    /**
     * Debug mirato "Recupero dati arretrati" (15/09/2026, richiesto
     * esplicitamente): il relay serve i report NON confermati in ordine
     * di arrivo (`ORDER BY created_at ASC`, vedi relay_proxy.py) - un
     * report che fallisce SEMPRE (macchina cancellata, payload corrotto,
     * cliente non corrispondente) restava per sempre in testa alla coda,
     * ritentato ad ogni giro senza mai essere confermato: con più
     * fallimenti permanenti del valore di `--limit`, questo può bloccare
     * l'arrivo di TUTTI i report più recenti dietro di loro (mese
     * corrente compreso). Dopo questa soglia di tentativi falliti
     * CONSECUTIVI, il report viene "messo in quarantena" (l'inviluppo
     * grezzo viene salvato su disco, mai perso, poi il report viene
     * confermato al relay per liberare la coda) invece di bloccarla per
     * sempre. Valore prudente: abbastanza alto da non quarantinare un
     * report per un blip temporaneo (rete, lock MySQL), abbastanza basso
     * da non lasciare il backlog bloccato per giorni.
     */
    private const MAX_IMPORT_ATTEMPTS_BEFORE_QUARANTINE = 5;

    /** Quanti report c'erano in coda nell'ultimo giro di pull() - letto da handleLoop() per decidere se aspettare prima del prossimo giro. */
    private int $lastQueuedCount = 0;

    public function handle(RelayEnvelopeCryptor $cryptor): int
    {
        if ($this->option('loop')) {
            return $this->handleLoop($cryptor);
        }

        return $this->handleOnce($cryptor);
    }

    private function handleLoop(RelayEnvelopeCryptor $cryptor): int
    {
        $lock = Cache::lock('relay-pull-reports-running', 3600);
        if (! $lock->get()) {
            $this->warn('Un\'altra esecuzione di relay:pull-reports è già in corso, esco subito.');

            return self::SUCCESS;
        }

        // BUG REALE trovato il 14/09/2026: il blocco `finally` sotto (che
        // rilascia il lucchetto) gira SOLO su un return normale o
        // un'eccezione non gestita - PHP NON lo esegue su SIGTERM, il
        // segnale che Docker manda per fermare/riavviare un container
        // ("docker compose restart"/"stop", vedi timestamp "Stopped...
        // 10.4s" osservati - quei 10 secondi sono la grazia prima del
        // SIGKILL). Risultato osservato in produzione: OGNI riavvio del
        // container "relay-poller" lasciava il lucchetto occupato per
        // un'ora intera (il TTL della Causa #13), il container successivo
        // lo trovava già preso, usciva subito con SUCCESS, Docker lo
        // considerava "fermato" e lo faceva ripartire per via di
        // "restart: unless-stopped" - un ciclo di crash-restart
        // infinito ("Restarting (0)"), niente MAI davvero in esecuzione.
        // pcntl_async_signals + un gestore per SIGTERM/SIGINT che si
        // limita a segnare "basta" fa uscire dal ciclo in modo pulito al
        // PROSSIMO controllo (al massimo dopo IDLE_SLEEP_SECONDS), così
        // il `finally` gira sempre, anche su un riavvio del container.
        $shouldStop = false;
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function () use (&$shouldStop): void {
            $shouldStop = true;
        });
        pcntl_signal(SIGINT, function () use (&$shouldStop): void {
            $shouldStop = true;
        });

        try {
            while (! $shouldStop) {
                $this->pull($cryptor);
                // Rinnova il lucchetto ad ogni giro invece di fidarsi
                // solo dell'unica ora iniziale - un processo "--loop" per
                // definizione non ha una durata prevedibile, non deve mai
                // rischiare di scadere mentre gira ancora davvero (stessa
                // categoria di bug della Causa #10/13, stavolta prevenuta
                // invece che scoperta dopo).
                $lock->get();
                if (! $shouldStop && $this->lastQueuedCount === 0) {
                    sleep(self::IDLE_SLEEP_SECONDS);
                }
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }

    private function handleOnce(RelayEnvelopeCryptor $cryptor): int
    {
        // BUG REALE trovato il 14/09/2026: withoutOverlapping() nello
        // scheduler (routes/console.php) protegge SOLO le esecuzioni
        // partite dal cron di Laravel - un lancio manuale via
        // `docker compose exec app php artisan relay:pull-reports` (es.
        // per smaltire più in fretta un backlog) lo ignora completamente
        // e può partire in parallelo alla schedulata, o a un altro lancio
        // manuale. Osservato in produzione: un loop manuale di catch-up
        // ha accumulato più di 10 processi sovrapposti nel giro di
        // un'ora, ognuno a contendersi le stesse righe `machines` via
        // MySQL, saturando la CPU della VM (101% su 2 core) e bloccando
        // di fatto ogni progresso reale. Il lucchetto atomico qui sotto
        // (condiviso, via cache 'database') protegge da QUALUNQUE fonte
        // di esecuzione concorrente, schedulata o manuale che sia -
        // niente attesa: se un'altra esecuzione è già in corso, questa
        // esce subito invece di accodarsi.
        //
        // Nota: questo percorso "un giro solo" resta per compatibilità
        // (test, lanci manuali puntuali) - lo scheduler di produzione usa
        // ormai il servizio dedicato "relay-poller" con --loop (vedi
        // handleLoop() sopra), non più Schedule::command() a cadenza
        // fissa.
        //
        // BUG REALE trovato il 14/09/2026, poche ore dopo l'introduzione
        // di questo lucchetto: il TTL era 300 secondi (5 minuti), ma
        // durante un recupero backlog il comando può impiegare
        // legittimamente molto più tempo (osservato in produzione: oltre
        // 18 minuti ancora in corso) - il lucchetto scadeva da solo A
        // META' ESECUZIONE, permettendo al giro schedulato successivo di
        // acquisirlo di nuovo e partire IN PARALLELO a quello vecchio
        // ancora vivo - lo stesso identico sintomo della Causa #10 (CPU
        // saturata, coda che cresce invece di scendere), stavolta
        // causato dal fix di quella causa invece che risolto da esso.
        // Un'ora di margine: il comando stesso resta sicuro anche se
        // gira più a lungo (ogni report e' comunque una transazione
        // atomica indipendente), quindi un TTL lungo qui non rischia
        // nulla - rischiava tutto essere troppo corto.
        $lock = Cache::lock('relay-pull-reports-running', 3600);
        if (! $lock->get()) {
            $this->warn('Un\'altra esecuzione di relay:pull-reports è già in corso, esco subito.');

            return self::SUCCESS;
        }

        try {
            return $this->pull($cryptor);
        } finally {
            $lock->release();
        }
    }

    private function pull(RelayEnvelopeCryptor $cryptor): int
    {
        // BUG REALE trovato il 14/09/2026, poco dopo il rilascio del retry
        // su lock MySQL transitori (vedi DB::transaction(..., 3) sotto):
        // "Allowed memory size of 134217728 bytes exhausted" - alcuni report
        // (es. macchine con un log attività Windows molto grande, migliaia
        // di eventi) hanno un payload JSON già pesante di suo; il retry
        // dell'intera transazione fino a 3 volte su quello stesso payload
        // moltiplica il picco di memoria necessario, superando il limite
        // di 128MB di default della CLI PHP. Non tocchiamo il limite
        // globale di php.ini (impatterebbe ogni comando artisan): lo
        // alziamo solo qui, dove sappiamo che può servire. Margine ampio
        // (richiesto esplicitamente il 14/09/2026) per non dover
        // ritoccare questo valore ad ogni report insolitamente pesante
        // che si presenta in futuro.
        ini_set('memory_limit', '2G');

        // Azzerato subito: se questo giro fallisce prima di arrivare alla
        // risposta del relay (non configurato, connessione rifiutata,
        // HTTP fallito), handleLoop() deve comunque fare una pausa breve
        // invece di ripartire a martellare un relay già in difficoltà -
        // senza questo reset resterebbe il valore (magari > 0) dell'ULTIMO
        // giro riuscito, facendo saltare la pausa proprio quando serve di più.
        $this->lastQueuedCount = 0;

        $relayUrl = rtrim((string) config('services.relay.url'), '/');
        $controlToken = (string) config('services.relay.control_token');
        if ($relayUrl === '' || $controlToken === '') {
            Log::warning('[RelayPull] relay non configurato: nessun report importato', [
                'relay_url_configured' => $relayUrl !== '',
                'control_token_configured' => $controlToken !== '',
            ]);
            $this->warn('Relay non configurato: verifica RELAY_URL e RELAY_CONTROL_TOKEN.');

            return self::SUCCESS;
        }

        $limit = min(max((int) $this->option('limit'), 1), 100);

        try {
            // La rete verso il relay (Tailscale) può avere blip a livello di
            // connessione (non un semplice errore HTTP): in quel caso
            // retry()/get() lancia un'eccezione invece di restituire una
            // response "failed" - va catturata qui, altrimenti il comando
            // crasha con eccezione non gestita (vedi troubleshooting
            // 11/09/2026, stesso problema già risolto per l'acknowledge).
            $response = RelayHttpClient::pending()
                ->withToken($controlToken)
                ->connectTimeout(5)
                ->timeout(30)
                ->retry(3, 500)
                ->get($relayUrl.'/api/relay/control/reports', ['limit' => $limit]);
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Connessione al relay fallita, verrà ritentata al prossimo giro: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($response->failed()) {
            Log::error('[RelayPull] proxy ha risposto con errore HTTP', [
                'status' => $response->status(),
                'relay_url' => $relayUrl,
            ]);
            $this->error('Scaricamento relay fallito: HTTP '.$response->status());

            return self::FAILURE;
        }

        $queuedReports = $response->json('reports', []);
        // Letto da handleLoop() per decidere se aspettare prima del
        // prossimo giro (0 = coda vuota, va bene una pausa breve) o
        // ripartire subito (c'era del lavoro, probabile che ce ne sia
        // ancora appena finito questo giro).
        $this->lastQueuedCount = count($queuedReports);

        // BUG DI PRODOTTO trovato il 14/09/2026, richiesto esplicitamente
        // dall'utente ("non ci deve stare neanche un secondo sul proxy"):
        // prima l'acknowledge partiva UNA VOLTA SOLA, alla fine, per
        // TUTTO il lotto insieme - un lotto da 100 poteva impiegare
        // minuti (un report che innesca l'arricchimento Zabbix basta a
        // rallentare l'intero giro), e finché il lotto non finiva
        // nessuno dei 100 spariva dalla coda del relay, anche quelli già
        // salvati con successo da tempo. Ora ogni report viene confermato
        // SUBITO dopo essere stato processato (acknowledgeOne() sotto),
        // non alla fine: un report lento non tiene più in ostaggio i 99
        // dietro di lui.
        $acknowledged = [];
        foreach ($queuedReports as $queuedReport) {
            try {
                $plaintext = $cryptor->decryptString($queuedReport['envelope']);
                if (! hash_equals(strtolower($queuedReport['content_sha256']), hash('sha256', $plaintext))) {
                    throw new JsonException('Hash del report relay non valido.');
                }

                $decoded = json_decode($plaintext, true, flags: JSON_THROW_ON_ERROR);
                $this->storeReport($queuedReport, $decoded);
                $acknowledged[] = $queuedReport['uuid'];
                $this->acknowledgeOne($queuedReport['uuid'], $relayUrl, $controlToken);
                // Un report che aveva già fallito in un giro precedente e
                // ora è passato (es. la macchina era in ritardo di sync,
                // o era un lock MySQL transitorio): la cronologia di
                // errore non serve più.
                RelayImportFailure::query()->where('relay_uuid', $queuedReport['uuid'])->delete();
            } catch (Throwable $exception) {
                report($exception);
                $this->warn('Report relay non importato: '.($queuedReport['uuid'] ?? 'senza UUID'));
                $this->handleImportFailure($queuedReport, $exception, $relayUrl, $controlToken);
            }
        }

        if ($acknowledged !== []) {
            // Appena il report completo viene salvato, la macchina locale
            // viene marcata come aggiornata e shouldRunFullCheck() torna
            // false. Il relay però non lo sa finché non riceve un nuovo
            // sync: aspettare il job schedulato ogni 5 minuti può far
            // vedere ancora run_full_check=true all'agente, che nel
            // frattempo produce 2-3 report completi duplicati. Sincronizza
            // subito lo stato aggiornato per spegnere il comando sul proxy.
            //
            // Doppia sicurezza (bug reale trovato il 14/09/2026): il try/
            // catch qui non deve MAI mancare, anche se relay:sync-machines
            // dovesse tornare a lanciare un'eccezione non gestita per
            // qualunque motivo - non deve mai poter trascinare giù un
            // import di report già riuscito.
            try {
                $syncExitCode = $this->callSilently('relay:sync-machines');
                if ($syncExitCode !== self::SUCCESS) {
                    Log::warning('[RelayPull] sync immediato dopo import non riuscito', [
                        'exit_code' => $syncExitCode,
                    ]);
                }
            } catch (Throwable $exception) {
                report($exception);
                $this->warn('Sync immediato dopo import fallito, verrà ritentato al prossimo giro: '.$exception->getMessage());
            }
        }

        $this->info('Report importati dal relay: '.count($acknowledged));
        Log::info('[RelayPull] completato', [
            'queued_reports' => count($response->json('reports', [])),
            'imported_reports' => count($acknowledged),
        ]);

        return self::SUCCESS;
    }

    /**
     * Conferma UN report al relay, subito dopo averlo salvato - non più
     * accumulato con gli altri del lotto per un'unica chiamata finale
     * (vedi il commento più esteso nel chiamante). Stessa identica logica
     * di prima (Content-Type JSON esplicito, conteggio reale della
     * risposta, mai un'eccezione che risale), solo su un singolo uuid.
     */
    private function acknowledgeOne(string $uuid, string $relayUrl, string $controlToken): void
    {
        try {
            // La rete verso il relay (Tailscale) può avere blip intermittenti:
            // se la conferma fallisce non deve far crashare l'intero comando
            // (altrimenti lo scheduler lo segna fallito con eccezione non
            // gestita, cosa che confonde chi fa debug - vedi troubleshooting
            // 11/09/2026). Il report è già stato salvato; se la conferma
            // fallisce, il relay lo rimanderà al giro successivo e la
            // deduplicazione su relay_uuid in storeReport() lo ignorerà
            // senza rifare danni, ritentando solo l'acknowledge.
            //
            // BUG REALE trovato l'11/09/2026: senza ->asJson() il body
            // parte come form-urlencoded, non JSON - il relay Python
            // risponde comunque "200 ok" ma con acknowledged:0 perché
            // non riesce a leggere 'uuids' dal body, quindi non toglie
            // mai il report dalla sua coda (resta "delivered_at IS
            // NULL" per sempre, e il relay lo ripropone identico ad
            // ogni giro senza generare mai un errore lato Laravel).
            $acknowledgeResponse = RelayHttpClient::pending()->asJson()
                ->withToken($controlToken)
                ->timeout(20)
                ->retry(3, 500)
                ->post($relayUrl.'/api/relay/control/reports/acknowledge', ['uuids' => [$uuid]])
                ->throw();

            // BUG REALE trovato il 14/09/2026: un HTTP 200 non garantisce
            // che il relay abbia davvero tolto questo report dalla sua
            // coda - osservato in produzione una risposta "200 ok" con
            // "acknowledged: 0" pur essendo stato salvato correttamente
            // qui. Il corpo della risposta porta il conteggio reale, va
            // quantomeno loggato per avere dati concreti invece di
            // scoprirlo per caso mesi dopo.
            $reallyAcknowledged = (int) $acknowledgeResponse->json('acknowledged', 1);
            if ($reallyAcknowledged < 1) {
                Log::warning('[RelayPull] il relay non ha confermato il report', ['uuid' => $uuid]);
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Conferma al relay fallita per '.$uuid.', verrà ritentata al prossimo giro: '.$exception->getMessage());
        }
    }

    /**
     * Conta i tentativi falliti CONSECUTIVI per questo uuid (azzerati al
     * primo import riuscito, vedi sopra) e, superata la soglia, mette il
     * report in quarantena invece di lasciarlo bloccare per sempre la
     * coda del relay - vedi MAX_IMPORT_ATTEMPTS_BEFORE_QUARANTINE.
     *
     * @param  array<string, mixed>  $queuedReport
     */
    private function handleImportFailure(array $queuedReport, Throwable $exception, string $relayUrl, string $controlToken): void
    {
        $uuid = $queuedReport['uuid'] ?? null;
        if ($uuid === null) {
            // Senza UUID non possiamo nemmeno tracciare i tentativi - resta
            // solo il log già scritto dal chiamante, stesso comportamento
            // di prima.
            return;
        }

        $failure = RelayImportFailure::query()->firstOrNew(['relay_uuid' => $uuid]);
        $failure->machine_id = $queuedReport['machine_id'] ?? $failure->machine_id;
        $failure->attempts = ($failure->attempts ?? 0) + 1;
        $failure->last_error = $exception->getMessage();

        if ($failure->attempts < self::MAX_IMPORT_ATTEMPTS_BEFORE_QUARANTINE) {
            $failure->save();

            return;
        }

        // Soglia raggiunta: il dato grezzo NON deve andare perso (richiesto
        // esplicitamente) - l'inviluppo così com'è arrivato dal relay
        // (cifrato, non decifrabile in chiaro qui se il problema è proprio
        // nella decifratura) viene salvato su disco per un recupero
        // manuale futuro, poi il report viene confermato al relay per
        // liberare la coda.
        $quarantinePath = 'relay-quarantine/'.$uuid.'.json';
        Storage::disk('local')->put($quarantinePath, json_encode($queuedReport, JSON_PRETTY_PRINT));
        $failure->quarantined_payload_path = $quarantinePath;
        $failure->quarantined_at = now();
        $failure->save();

        Log::error('[RelayPull] report messo in quarantena dopo tentativi falliti ripetuti', [
            'uuid' => $uuid,
            'machine_id' => $queuedReport['machine_id'] ?? null,
            'attempts' => $failure->attempts,
            'last_error' => $exception->getMessage(),
            'quarantine_path' => $quarantinePath,
        ]);
        $this->error("Report {$uuid} messo in quarantena dopo {$failure->attempts} tentativi falliti - vedi storage/app/{$quarantinePath}");

        $this->acknowledgeOne($uuid, $relayUrl, $controlToken);
    }

    /**
     * @param  array<string, mixed>  $queuedReport
     * @param  array<string, mixed>  $decoded
     */
    private function storeReport(array $queuedReport, array $decoded): void
    {
        if (MachineReport::query()->where('relay_uuid', $queuedReport['uuid'])->exists()) {
            return;
        }

        $machine = Machine::query()
            ->with('customer')
            ->where('machine_id', $queuedReport['machine_id'])
            ->firstOrFail();
        if ((int) $queuedReport['external_customer_id'] !== $machine->customer_id) {
            throw new JsonException('Cliente del report relay non valido.');
        }

        $report = $decoded['report'] ?? null;
        if (! is_array($report) || ! is_array($report['payload'] ?? null)) {
            throw new JsonException('Contenuto del report relay non valido.');
        }

        $generatedAt = Carbon::parse($report['generated_at'] ?? $queuedReport['generated_at']);

        // Richiesto esplicitamente il 14/09/2026: rete di sicurezza contro
        // il bug (già corretto altrove, vedi callSilently('relay:sync-
        // machines') sopra) che faceva mandare al bot un report completo
        // ogni 5 minuti invece che ogni data_collection_interval_hours -
        // se dovesse ripresentarsi, non deve più intasare la coda con
        // decine di righe quasi identiche. Due eccezioni, mai scartate
        // indipendentemente da quanto sono vicine al report precedente:
        // 1) una minaccia trovata dal Safety Scanner (quel dato non deve
        //    mai andare perso) 2) una richiesta esplicita "Manda ora i
        //    dati" ancora in sospeso (full_check_requested_at) - altrimenti
        //    il tecnico clicca il pulsante, il report arriva ma viene
        //    scartato perché troppo vicino al precedente, e il pulsante
        //    sembra non funzionare.
        $hasSecurityFindings = collect(data_get($report['payload'], 'data.security_scan_alerts', []))->isNotEmpty();
        $wasExplicitlyRequested = $machine->full_check_requested_at !== null;
        if (! $hasSecurityFindings && ! $wasExplicitlyRequested && $this->isTooSoonAfterPreviousReport($machine, $generatedAt)) {
            // BUG REALE trovato il 14/09/2026: questo update non era protetto
            // da nessun retry. Osservato in produzione: `machines:detect-
            // offline` (ogni 15 minuti) e altre esecuzioni quasi in
            // parallelo di relay:pull-reports scrivono sulla stessa riga
            // `machines`, causando occasionalmente un vero
            // "SQLSTATE[HY000]: 1205 Lock wait timeout exceeded" di MySQL
            // (fino a 50 secondi di attesa prima di arrendersi - spiega
            // anche i run da 5+ minuti osservati nei log dello scheduler).
            // Quando succedeva, l'eccezione risaliva al catch nel loop
            // principale, il report finiva in "non importato" e NON veniva
            // mai confermato al relay: restava in coda e si ripresentava
            // identico ad ogni giro successivo, a volte per ore, sulla
            // stessa manciata di macchine sfortunate. DB::transaction()
            // con un numero di tentativi ritenta automaticamente l'intera
            // closure sui lock/deadlock transitori di MySQL invece di
            // arrendersi al primo colpo.
            DB::transaction(fn () => $machine->update([
                'status' => 'online',
                'license_valid' => true,
                'is_online' => true,
                'last_seen_at' => now(),
            ]), 3);
            Log::info('[RelayPull] report scartato: troppo vicino al precedente della stessa macchina', [
                'relay_uuid' => $queuedReport['uuid'],
                'machine_id' => $machine->machine_id,
                'generated_at' => $generatedAt->toIso8601String(),
            ]);

            return;
        }

        $pdfPath = null;
        if (filled($decoded['pdf_base64'] ?? null)) {
            $pdf = base64_decode((string) $decoded['pdf_base64'], true);
            if ($pdf === false || ! str_starts_with($pdf, '%PDF-')) {
                throw new JsonException('PDF relay non valido.');
            }
            $pdfPath = 'machine-reports/'.$queuedReport['uuid'].'.pdf';
            Storage::disk('local')->put($pdfPath, $pdf);
        }

        // BUG REALE trovato il 14/09/2026: il salvataggio del report e
        // l'aggiornamento della macchina non erano nella stessa
        // transazione. Osservato in produzione: un crash "silenzioso" (vedi
        // docs/DEBUG_GESTIONALE_TOTALE.md) capitato esattamente tra
        // MachineReport::create() e $machine->update() lasciava il report
        // salvato per sempre ma la macchina mai aggiornata (last_seen_at
        // fermo a giorni prima, status ancora offline), senza che nessuna
        // esecuzione successiva se ne accorgesse mai (la deduplicazione su
        // relay_uuid salta silenziosamente un report già presente). Ora è
        // tutto atomico: se il crash capita a metà, NESSUNA delle due
        // scritture resta, il relay ripropone lo stesso report al giro
        // dopo (mai confermato) e un'esecuzione che non crasha le salva
        // entrambe insieme.
        //
        // Il secondo argomento (3 tentativi) è la stessa rete di sicurezza
        // spiegata sopra nel ramo di scarto: un vero "Lock wait timeout
        // exceeded" di MySQL su questa riga machines (osservato in
        // produzione il 14/09/2026, causato da altri comandi schedulati che
        // scrivono sulla stessa tabella quasi in contemporanea) blocca
        // solo QUESTO tentativo - Laravel lo riconosce come errore di
        // concorrenza transitorio (vedi ConcurrencyErrorDetector) e riparte
        // da capo automaticamente invece di arrendersi, lasciando il
        // report "non importato" e destinato a ripresentarsi identico ad
        // ogni giro successivo.
        DB::transaction(function () use ($queuedReport, $report, $machine, $pdfPath, $generatedAt): void {
            MachineReport::query()->create([
                'relay_uuid' => $queuedReport['uuid'],
                'customer_id' => $machine->customer_id,
                'machine_id' => $machine->id,
                'report_type' => $report['report_type'] ?? 'periodic',
                'status' => $report['status'] ?? 'received',
                'summary' => $report['summary'] ?? [],
                'payload' => $report['payload'],
                'pdf_path' => $pdfPath,
                'severity' => $report['severity'] ?? null,
                'generated_at' => $generatedAt,
                'relay_received_at' => now(),
            ]);

            $machine->update([
                'status' => 'online',
                'license_valid' => true,
                'is_online' => true,
                'last_seen_at' => now(),
                'last_report_at' => now(),
            ]);
            // Come per l'endpoint diretto /agent/report: un report arrivato
            // dal relay è sempre la scansione completa - toglie la
            // richiesta pendente e registra il mese (Machine::
            // shouldRunFullCheck()). Il prossimo relay:sync-machines
            // porterà il flag aggiornato al proxy.
            $machine->markFullCheckCompleted($generatedAt);
        }, 3);

        Log::info('[RelayPull] report salvato', [
            'relay_uuid' => $queuedReport['uuid'] ?? null,
            'machine_id' => $machine->machine_id,
            'customer_id' => $machine->customer_id,
            'report_type' => $report['report_type'] ?? 'periodic',
        ]);
    }

    /**
     * "Troppo vicino" = arrivato a meno di metà dell'intervallo configurato
     * per il cliente (data_collection_interval_hours, default 3 ore -
     * stesso valore usato da Machine::shouldRunFullCheck()) dall'ultimo
     * report della STESSA macchina. Metà intervallo invece dell'intervallo
     * intero: lascia margine per un giro leggermente anticipato senza
     * scartare report legittimi, ma blocca comunque un flusso a raffica
     * ogni 5 minuti come quello osservato il 14/09/2026.
     */
    private function isTooSoonAfterPreviousReport(Machine $machine, Carbon $generatedAt): bool
    {
        $intervalHours = $machine->customer?->data_collection_interval_hours ?? 3;
        $previousReport = MachineReport::query()
            ->where('machine_id', $machine->id)
            ->where('generated_at', '<', $generatedAt)
            ->latest('generated_at')
            ->first();

        if ($previousReport === null) {
            return false;
        }

        return $previousReport->generated_at->diffInMinutes($generatedAt) < ($intervalHours * 60 / 2);
    }
}
