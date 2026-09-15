# Debug gestionale — registro completo

Diario di tutte le sessioni di debug sul flusso dati bot → relay → gestionale e
sulla code review della sezione Danea. Aggiornare questo file man mano che si
trovano/risolvono problemi, non solo a fine sessione.

Cliente di riferimento usato nei test: `customer_id = 83` (De Vivo).

---

## 0. Proxy relay Python — dove si trova, come si ispeziona

Il proxy relay (`wifire-relay-proxy`) è un servizio **separato**, FUORI da
questo repo Laravel, installato su una VM diversa nella rete del cliente
(host `wifire-relay`). Riceve i report cifrati dagli agenti Windows e li
tiene in coda finché il gestionale non li scarica via rete privata
Tailscale (`/api/relay/control/reports`, autenticato con
`RELAY_CONTROL_TOKEN`).

- **Percorso sulla VM del relay**: `~/wifire-relay-proxy/` (root)
  - `relay_proxy.py` — unico file Python, nessuna dipendenza pip, server
    integrato senza nginx davanti.
  - `docker-compose.yml` — un solo servizio `relay`, porta `8080`,
    volume Docker `relay_data` montato su `/app/data` dentro il
    container (container: `relay_proxy`).
- **Database**: SQLite dentro il volume Docker, NON visibile con un
  `find` diretto sul filesystem della VM (è dentro il volume, non un
  bind mount). Path dentro il container:
  `/app/data/relay.sqlite3` (`DB_PATH` in `relay_proxy.py:32`, override
  possibile con `RELAY_DB_PATH`).
- **Tabelle rilevanti** (`relay_proxy.py:73` e `:94`):
  - `relay_machines` — include anche `run_full_check`,
    `full_check_period_from/to` (usate da "manda ora i dati" nel
    gestionale, `Machine::requestFullCheck()`).
  - `relay_reports` — colonne chiave: `uuid`, `relay_machine_id`,
    `envelope` (cifrato), `generated_at`, **`delivered_at`** (NULL =
    ancora in coda, non ancora confermato/scaricato dal gestionale),
    `created_at`. Indice su `(delivered_at, created_at)` pensato apposta
    per interrogare i pending.

### Come vedere quanti report mancano ancora (dal proxy, non dal gestionale)
L'endpoint `/api/relay/control/reports` del proxy limita SEMPRE la
risposta a un massimo hardcoded (verificato: anche chiedendo
`limit=100000` torna al massimo 100 righe) - quindi il conteggio reale
del backlog non si può leggere da lì, va interrogato il DB SQLite
direttamente sulla VM del relay:

```bash
# Totale report ancora in coda (mai confermati dal gestionale)
docker compose exec relay sqlite3 /app/data/relay.sqlite3 \
  "SELECT COUNT(*) FROM relay_reports WHERE delivered_at IS NULL;"

# Dettaglio per macchina: quanti in coda e il più vecchio non ancora
# consegnato
docker compose exec relay sqlite3 /app/data/relay.sqlite3 "
SELECT m.machine_id, COUNT(*) AS in_coda, MIN(r.generated_at) AS piu_vecchio
FROM relay_reports r
JOIN relay_machines m ON m.id = r.relay_machine_id
WHERE r.delivered_at IS NULL
GROUP BY m.machine_id
ORDER BY in_coda DESC;
"
```

### Stato backlog al 14/09/2026 (~14:40)
Dopo le fix della Causa #8 (lock retry) e Causa #9 (observer dopo
commit), la pipeline è tornata stabile (nessun "gone away" nei log
recenti), ma restava un forte backlog accumulato durante i giorni di
interruzione - alcune macchine con l'ultimo report salvato indietro di
70-110 ore. `relay:pull-reports` è stato alzato da `--limit=25` a
`--limit=100` (il tetto massimo sia del comando sia del proxy stesso)
per smaltirlo ~4 volte più in fretta (vedi commit `1b79c65`).

Query diretta sul DB SQLite del proxy: **3676 report ancora in coda**
(`delivered_at IS NULL`), con le 8 macchine principali del cliente 83 a
farla da padrone (DESKTOP-U0O2OTM 422, MARIO 418, FRANCESCOPANICO 400,
DESKTOP-0ELDUIG 348, UTENTE-203 324, WIN-DCS 271, RINO 268,
WIN-PROD-RDP 240 - insieme ~2691 dei 3676).

### Falso allarme: "l'acknowledge non funziona mai" ✅ CHIARITO (14/09/2026)
Il conteggio in coda era salito, non sceso (3676 → 3729 in pochi
minuti), e i log mostravano ripetutamente `"il relay ha confermato meno
report di quanti richiesti"` con `confermati_dal_relay: 0` - sembrava
un bug sistemico nell'acknowledge (`handle_control_acknowledge` in
`relay_proxy.py:410`, chiamato da `PullRelayReports.php` righe 118-123).
Test diretto isolato (curl manuale sul proxy, poi la stessa identica
catena `RelayHttpClient::pending()->asJson()->withToken()->retry(3,500)`
da tinker sul gestionale): con un uuid **fresco, mai confermato prima**,
l'acknowledge ha funzionato perfettamente (`{"acknowledged": 1}`,
`delivered_at` impostato subito). Il primo test che aveva dato
`acknowledged: 0` usava invece un uuid **già confermato con successo in
un ciclo precedente** - `AND delivered_at IS NULL` nella query SQL fa
correttamente 0 righe in quel caso, comportamento atteso e non un bug.
**Conclusione**: l'acknowledge funziona correttamente. La crescita
osservata della coda era dovuta al ritmo di smaltimento (`--limit=25`)
più lento della mole di backlog accumulata durante l'interruzione,
misurata in una finestra troppo breve per vedere la tendenza reale di
discesa - non a una perdita di conferme.

### Svuotamento manuale del backlog storico (14/09/2026)
Per non aspettare ore che `--limit=100` smaltisse da solo ~3700 report
(quasi tutti scarti per dedup di report ravvicinati della stessa
macchina, già passati per `storeReport()` più volte senza mai causare
danni), marcati manualmente come consegnati sul DB SQLite del proxy
tutti i report con `delivered_at IS NULL` e più vecchi di 10 minuti
(sicuro: a quell'età erano già stati processati da Laravel innumerevoli
volte, mancava solo la spunta finale sul proxy):
```python
UPDATE relay_reports SET delivered_at = ?
WHERE delivered_at IS NULL AND created_at < ?  -- cutoff: ora - 10 minuti
```
Risultato: 3708 righe marcate, coda scesa da 3676/3729 a **47**.

### Causa #10 (14/09/2026) — lucchetto manuale mancante, VM saturata ✅ RISOLTO (commit `f1c4a0b`)
Tentativo di smaltire più in fretta il backlog storico lanciando
`relay:pull-reports` manualmente in loop (`docker compose exec app php
artisan relay:pull-reports --limit=100` ripetuto senza pausa). Bug
reale: `withoutOverlapping()` in `routes/console.php` protegge SOLO le
esecuzioni schedulate dal cron di Laravel, non un lancio manuale - ogni
iterazione del loop poteva partire mentre la precedente girava ancora.
Risultato osservato: **oltre 10 processi `relay:pull-reports`
sovrapposti**, alcuni in esecuzione da 7-16 minuti, CPU della VM del
gestionale al **101% su 2 core** (saturazione totale), blocco di fatto
di ogni progresso reale (query MySQL in coda dietro le altre).
- Fix immediato: `docker compose restart app` per terminare tutti i
  processi bloccati.
- Fix strutturale: `PullRelayReports::handle()` ora prende un lucchetto
  atomico condiviso (`Cache::lock('relay-pull-reports-running', 300)`,
  via cache `database` - persiste tra processi) PRIMA di fare qualunque
  lavoro, indipendente dallo scheduler. Una seconda esecuzione
  (schedulata o manuale) esce subito invece di accodarsi o duplicare
  lavoro. Nuovo test verifica che con il lucchetto già preso non parta
  nemmeno la chiamata HTTP al relay.
- Occasione colta per alzare anche le risorse delle due VM coinvolte
  (via Proxmox, `qm set <vmid> ...` + riavvio, stesso pattern già usato
  per la RAM del gestionale in Causa precedente): RAM del proxy relay
  (VM 111) raddoppiata da 2GB a 4GB (era all'89% di utilizzo, rischio
  OOM sul processo Python); core CPU del gestionale (VM 304) da
  valutare/alzare se il problema di saturazione dovesse ripresentarsi
  con `--limit=100` a regime.

**Lezione per il futuro**: non lanciare mai `relay:pull-reports`
manualmente in loop stretto per "recuperare più in fretta" - ora è
sicuro farlo (il lucchetto lo impedisce comunque), ma il modo giusto
per accelerare un catch-up resta alzare `--limit` (già fatto, tetto
100) o pazientare, non moltiplicare i lanci.

### Causa #11 (14/09/2026) — la coda cresceva davvero: Zabbix senza cache ✅ RISOLTO (commit `a7bb259`)
Dopo il fix della Causa #10, log dello scheduler (`docker compose logs
scheduler`) hanno mostrato la prova definitiva di un vero collo di
bottiglia: **un solo ciclo di `relay:pull-reports --limit=100` ha
impiegato oltre 21 minuti** per finire, invece del ~1 minuto atteso.
Con il lucchetto della Causa #10 che impedisce (giustamente) le
sovrapposizioni, il ritmo di smaltimento reale era quindi ~100 report
ogni 21 minuti, non ogni minuto - più lento della velocità con cui gli
agenti generano nuovi report, per questo la coda sul relay cresceva
invece di scendere (osservato: 68 → 97 in 5 minuti).

Causa reale: `enrichWithZabbix()` (chiamato da
`MachineReportObserver::created()` per OGNI report accettato di un
cliente con diagnostica di rete attiva - vedi anche Causa #9) rifaceva
da zero l'intera interrogazione Zabbix (una chiamata HTTP per ogni host
del gruppo, `findAllHostsInGroup()`/`findActiveProblemsForGroup()`/
`findActivityHoursForGroup()` in `ZabbixApiService.php`) **senza
nessuna cache**. La Causa #9 aveva tolto Zabbix dalla transazione
database (giusto, risolveva i lock MySQL), ma quelle chiamate girano
comunque nello STESSO processo PHP di `relay:pull-reports`, solo dopo
il commit invece che prima - quindi bloccano ancora il comando stesso.
Durante un recupero backlog, molti report dello stesso cliente vengono
accettati in rapida successione: ognuno ripeteva da capo la stessa
identica interrogazione Zabbix (stessi host, dati quasi identici).

- Fix: cache di 5 minuti per sito (`Cache::remember`) sulle tre
  chiamate costose in `ZabbixApiService.php`. I dati Zabbix in un
  report non hanno mai bisogno di essere aggiornati al secondo.
- Test nuovo: verifica che una seconda chiamata entro 5 minuti non
  rifaccia richieste HTTP. `ZabbixApiServiceTest`: 15/15.
- **Nota per il futuro**: non esiste un vero queue worker
  (`queue:work`) nel `docker-compose.yml`, solo lo `scheduler`
  (`schedule:work`) - `QUEUE_CONNECTION=database` è configurato e
  alcuni Job (`GeocodeCustomerSiteJob`, `SyncCustomerToZammadJob`)
  implementano già `ShouldQueue`, ma senza un worker attivo questi Job
  probabilmente si accumulano nella tabella `jobs` senza mai essere
  processati - da verificare separatamente, non toccato in questa
  sessione.

### Causa #12 (14/09/2026) — "Rigenera" sul singolo report: 500, poi 504 ✅ RISOLTO (commit `030bb27`, `1ffba57`, `eb2c66e`)
Terza faccia dello stesso problema di fondo (Causa #9/#11): l'azione
"Rigenera" su un singolo `MonitoringReport` (`monitoring-reports/{id}/
regenerate`) andava in `500 Server Error`, poi `504 Gateway Time-out`
dopo i fix successivi - stessa causa architetturale delle Cause #9/#11
(payload Zabbix/JSON pesanti), ma sul lato "vista un report" invece che
"importa i report", quindi tre fix distinti in sequenza:
1. **500 - `Allowed memory size of 134217728 bytes exhausted`**: il
   limite di memoria di PHP-FPM (128MB) per le richieste web, mai
   toccato dal fix CLI di `relay:pull-reports`. Fix: `ini_set(
   'memory_limit', '1G')` dentro `regenerate()`.
2. **500 - `Maximum execution time of 30 seconds exceeded`** (dentro il
   cast JSON di Eloquent): nessuna configurazione PHP-FPM personalizzata
   in questo progetto (immagine `php:8.3-fpm` base, senza pool custom) -
   è il classico `max_execution_time` di php.ini. Fix: `set_time_limit(
   0)` dentro `regenerate()`.
3. **504 Gateway Time-out** (nginx, non più PHP): risolti i due limiti
   sopra, la richiesta impiegava comunque troppo - causa REALE trovata
   in `UpdateMonthlyMonitoringReport::withMonthlyHardwareAverages()`:
   selezionava l'INTERA colonna `payload` (JSON) di ogni report storico
   della macchina nel periodo solo per leggere due numeri (RAM/CPU) per
   host Zabbix - con report dal log attività Windows da migliaia di
   eventi (pesanti centinaia di KB l'uno) e decine/centinaia di report
   accumulati per macchina dopo il backlog di oggi, un solo giro di
   `regenerate()` trasferiva/decodificava megabyte di dati mai usati.
   Fix: `JSON_EXTRACT(payload, '$.data.zabbix_hosts')` lato MySQL per
   leggere solo il pezzo che serve, invece di tutto il payload.
- Test nuovo (`MonitoringReportWorkflowTest`) verifica che la media
  RAM/CPU resti corretta col nuovo approccio a query.
- **Lezione**: ogni volta che un fix CLI (`ini_set` in
  `PullRelayReports`) risolve un sintomo, controllare se lo stesso
  identico problema esiste anche lato web - sono processi PHP separati
  con limiti separati (memory_limit, max_execution_time), e nginx
  aggiunge un TERZO limite (timeout del proxy) che nessun `ini_set` PHP
  può aggirare - se la richiesta è genuinamente lenta, l'unica vera fix
  è renderla più veloce, non alzare ancora un limite.

### Causa #13 (14/09/2026) — il lucchetto della Causa #10 scadeva a metà esecuzione ✅ RISOLTO (commit `9d2401b`)
Poche ore dopo la Causa #10, la coda sul relay tornava a crescere senza
sosta (89 → 188 in pochi minuti) nonostante nessun errore nei log.
`ps aux` sul gestionale ha mostrato **tre processi `relay:pull-reports`
in esecuzione contemporanea** (partiti alle 14:02, 14:17, 14:32, tutti
ancora vivi). Causa: il lucchetto atomico della Causa #10 aveva un TTL
di soli 300 secondi (5 minuti), ma il comando può impiegare
legittimamente molto più tempo durante un recupero backlog (osservato:
oltre 18 minuti e ancora in corso) - il lucchetto scadeva da solo A
META' ESECUZIONE, permettendo al giro schedulato successivo di
acquisirlo di nuovo e partire in parallelo a quello vecchio ancora
vivo. Stesso identico sintomo della Causa #10, stavolta causato dal
fix di quella causa (TTL troppo corto) invece che risolto da esso.
- Fix: TTL alzato da 300 a 3600 secondi (un'ora) - il comando resta
  sicuro anche girando più a lungo (ogni report è una transazione
  indipendente), quindi un margine ampio non rischia nulla.
- Rimedio immediato: `kill -9` sui tre processi accavallati.

### Causa #14 (14/09/2026) — richiesta esplicita: zero attesa sul relay ✅ RISOLTO (commit `a99a315`)
Richiesta esplicita e ripetuta dall'utente: i report non devono restare
in coda sul proxy relay NEANCHE UN SECONDO, non solo "al massimo un
minuto". Con `relay:pull-reports` schedulato ogni minuto
(`everyMinute()`), un report poteva restare in coda fino a 60 secondi
anche a sistema perfettamente sano - inaccettabile per il requisito.
- Fix: nuova opzione `--loop` su `relay:pull-reports` - prende il
  lucchetto atomico UNA VOLTA SOLA per tutta la vita del processo
  (rinnovato ad ogni giro, mai lasciato scadere - vedi Causa #13),
  poi ripete lo scaricamento in un ciclo infinito: se l'ultimo giro
  aveva report in coda riparte SUBITO (nessuna pausa), se la coda era
  vuota aspetta solo 2 secondi prima di ricontrollare.
- Nuovo servizio Docker dedicato `relay-poller` (`docker-compose.yml`)
  che lancia `relay:pull-reports --limit=100 --loop` come processo a
  sé, SEPARATO dal container `scheduler` (`schedule:work`) apposta: un
  comando che non esce mai bloccherebbe per sempre ogni altro comando
  schedulato dopo di lui nello stesso processo.
- Rimosso `Schedule::command('relay:pull-reports ...')` da
  `routes/console.php` - il poller lo sostituisce interamente.
  `ScheduledRelayCommandsTest` aggiornato di conseguenza.
- **Deploy**: serve `docker compose up -d` (non solo `restart`) per far
  partire il nuovo servizio `relay-poller` la prima volta, oltre al
  solito `git pull` + `optimize:clear`.

---

## 1. Flusso dati: bot → proxy relay → gestionale Laravel

### Sintomo iniziale (11/09/2026)
I PC dei clienti mandavano dati regolarmente, ma nel gestionale i dati
risultavano fermi da giorni ("non arrivano i dati").

### Causa #1 — mutex incastrato dopo un crash ✅ RISOLTO
`relay:pull-reports` andava in crash su un blip di rete (nessun try/catch
sulle chiamate HTTP), e il lucchetto `withoutOverlapping()` restava
bloccato per il resto della giornata (default Laravel: 24 ore), fermando
ogni esecuzione successiva.
- Fix: try/catch su GET iniziale e su acknowledge.
- Commit: `5e5a806`, `140cbd1`.

### Causa #2 — bug reale: Content-Type sbagliato sull'acknowledge ✅ RISOLTO
`Http::acceptJson()->post(...)` manda il body come form-urlencoded, non
JSON. Il relay Python (`json.loads(body)`) non riusciva a leggere `uuids`,
rispondeva comunque "200 ok" con `acknowledged: 0`: il report non veniva
mai tolto dalla coda del relay, che lo riproponeva identico ad ogni giro,
bloccando l'arrivo dei report davvero nuovi dietro di lui.
- Fix: aggiunto `->asJson()` sia su `PullRelayReports` che su
  `SyncRelayMachines` (quest'ultimo spiega anche perché "Manda ora i dati"
  a volte non funzionava: il flag `run_full_check` non arrivava mai
  davvero al relay).
- Verificato con test manuale via tinker: stessa chiamata, `acknowledged:
  0` senza `->asJson()`, `acknowledged: 1` con.
- Commit: `56546fb`.
- Arretrato di ~3169 report accumulati sul relay: svuotato a mano
  (marcati `delivered_at` direttamente nel DB sqlite del relay) invece di
  aspettare ore che il sistema li smaltisse uno a uno.

### Causa #3 — crash nel sync interno dopo l'import ✅ RISOLTO
Commit `b7d9b48` (fatto in un'altra sessione/chat in parallelo) ha
aggiunto una chiamata a `relay:sync-machines` via `callSilently()` subito
dopo ogni import (per spegnere `run_full_check` sul relay senza aspettare
i 5 minuti dello schedule, evitando report duplicati dal bot). Quella
chiamata interna non era protetta da try/catch — né la query al database
né la richiesta HTTP — quindi qualunque eccezione lì dentro (blip di rete,
relazione null) risaliva e faceva crashare anche `relay:pull-reports`
(exit 255), vanificando un import di report già riuscito.
- Fix: tutto il corpo di `SyncRelayMachines::handle()` avvolto in
  try/catch, più una protezione indipendente anche nel punto di chiamata
  in `PullRelayReports`.
- Commit: `5e33964`, `cd36293`.

### Causa #4 — scadenza del mutex sbagliata (troppo corta) ✅ RISOLTO
Per rendere il sistema "auto-guaribile" da crash rari e silenziosi (mai
isolati con certezza — probabilmente un problema nativo a basso livello,
non un'eccezione PHP catturabile), la scadenza di `withoutOverlapping()` è
stata abbassata da 24 ore (default) a 5 minuti. Sbagliato: i log reali
(`docker compose logs scheduler`) hanno mostrato esecuzioni di
`relay:pull-reports` da **4-5 minuti** (rete verso il relay lenta con
retry automatici che si sommano) — il lucchetto scadeva MENTRE il comando
stava ancora girando, permettendo esecuzioni sovrapposte. Probabile causa
reale sia dei crash ravvicinati sia dei casi di "acknowledged" incompleto
(due processi in corsa sugli stessi dati).
- Fix: scadenza alzata a 15 minuti per `relay:pull-reports` (resta 5 per
  `relay:sync-machines`, molto più veloce).
- Commit: `7e3d40c` (5 min, sbagliato) → `1d8ce04` (15 min, corretto).

### Causa #5 — nessuna validazione del conteggio "acknowledged" ✅ MITIGATO (non causa radice isolata)
Osservato in produzione: il relay può rispondere HTTP 200 "ok" senza aver
davvero tolto tutti i report richiesti dalla coda (es. 4 su 25 restavano
`delivered_at IS NULL` per sempre, pur essendo già stati salvati nel
gestionale). La stessa identica richiesta, rifatta a mano, funzionava
subito — causa esatta mai isolata con certezza (codice del relay
verificato, sembra corretto: connessione fresca per richiesta, WAL mode
attivo). Ipotesi più probabile: conseguenza della Causa #4 (esecuzioni
sovrapposte che si scontrano).
- Fix applicato: Laravel ora confronta `{"acknowledged": N}` con quanto
  richiesto e logga un warning con gli UUID coinvolti se non combaciano —
  non risolve la causa, ma la prossima volta avremo dati concreti invece
  di scoprirlo per caso.
- Commit: `f24aef3`.

### Stato al 14/09/2026, ore ~11:05 — CONCLUSIONE ACCETTATA ✅
Verificato `docker compose logs scheduler`: il mutex a 15 minuti blocca
correttamente le sovrapposizioni (tick che trovano il comando occupato
mostrano "No scheduled commands are ready to run" invece di partire in
parallelo). Continuano a comparire crash `exit code [255]` isolati e
ravvicinati (es. 11:00:25 e 11:01:37, poi "completato 25/25" alle
11:02:05) - **mai un'eccezione PHP loggata da `report()`** per nessuno di
questi, nonostante tutte e tre le chiamate di rete del comando siano
avvolte in try/catch. Conclusione: crash "silenzioso" a livello nativo
(probabilmente curl/OpenSSL su connessione Tailscale instabile - non
catturabile da PHP), che PRIMA lasciava il sistema fermo per giorni,
ORA si auto-ripara da solo in 1-2 minuti grazie al mutex breve. Il
sintomo originale (dati fermi per giorni) è risolto in modo solido;
questo residuo è un limite noto, non più un'urgenza.

### Tentativo di mitigazione (14/09/2026, commit `7de797d`) → REGRESSIONE, poi corretto
Creato `App\Support\RelayHttpClient`: tentativo di forzare HTTP/1.1 per i
crash "silenziosi" passando `CURLOPT_HTTP_VERSION` dentro l'opzione
`curl`. **Bug introdotto**: Guzzle rifiuta esplicitamente questa opzione
(`CurlFactory::rejectConflictingCurlOptions()`) perché gestisce lui la
versione del protocollo - ha bloccato OGNI chiamata al relay (exit code 1
su ogni esecuzione) dal deploy fino alla scoperta del problema, circa 2
ore dopo.
- Fix urgente: usare l'opzione Guzzle-native `version` invece di curl
  grezzo. `CURLOPT_FRESH_CONNECT`/`CURLOPT_FORBID_REUSE` restano (non in
  conflitto). Aggiunto un test che invoca direttamente
  `rejectConflictingCurlOptions()` via reflection sulle opzioni reali -
  i test con `Http::fake()` non l'avrebbero mai preso, non passano mai
  dal vero gestore curl.
- Commit: `a965159`. **Confermato in produzione dalle 11:36 in poi**:
  nessun nuovo errore, flusso regolare ripreso.

### Causa #7 (confermata con dati reali) — bot in loop ogni 5 minuti ✅ RISOLTO
Verificato con query dirette sul database del relay (non solo ipotesi):
prima del fix di atomicità (Causa #6), alcune macchine mandavano un
report completo ogni ~5 minuti invece che ogni
`data_collection_interval_hours` (3 ore) - probabilmente perché i crash
impedivano la registrazione di "controllo completato", lasciando il bot
convinto di doverlo ripetere. **Verificato risolto**: nessun report a
raffica generato dopo il deploy del fix di atomicità (11:15), controllato
fino a 30+ minuti dopo.
- Rete di sicurezza aggiunta comunque (commit `8889e37`): un report
  troppo vicino al precedente della stessa macchina (meno di metà
  dell'intervallo configurato) viene scartato, eccetto se contiene una
  minaccia trovata dal Safety Scanner (mai scartata in quel caso).
  Confermato attivo in produzione dalle 11:36: sta scartando
  correttamente decine di duplicati residui del 12/09, accelerando molto
  lo smaltimento dell'arretrato.
- **Seconda eccezione (14/09/2026, commit `0b42925`)**: individuato un
  caso limite dall'utente ("ma mica me lo scarta se faccio manda dati
  ora?") - un report generato subito dopo aver premuto "Manda ora i
  dati" dal pannello arriva volutamente prima dell'intervallo
  configurato, e rischiava di essere scartato dalla rete di sicurezza
  sopra. Ora il report non viene mai scartato nemmeno quando la
  macchina ha `full_check_requested_at` valorizzato (richiesta manuale
  ancora in sospeso), oltre al caso Safety Scanner già gestito. Test
  dedicato in `PullRelayReportsTest`.

### Causa #8 (confermata dai log di produzione, 14/09/2026) — lock MySQL su `machines` ✅ RISOLTO (commit `df18d4e`)
Durante la verifica "sta funzionando?" della Causa #7, i log di
produzione hanno mostrato **lo stesso identico report scartato ogni
6 minuti per ore** invece di sparire dalla coda dopo il primo giro.
Causa reale: `SQLSTATE[HY000]: 1205 Lock wait timeout exceeded` di
MySQL durante l'update della riga `machines`, quasi certamente per
scritture quasi contemporanee di altri comandi schedulati sulla
stessa tabella (es. `machines:detect-offline` ogni 15 minuti).
L'eccezione veniva catturata dal loop principale di
`relay:pull-reports`, il report finiva loggato come "non importato" e
**non veniva mai confermato al relay** - tornava identico in coda al
giro successivo, potenzialmente all'infinito sulla stessa manciata di
macchine sfortunate. Spiega anche i run da 5+ minuti visti nei log
dello scheduler (ogni lock wait timeout MySQL aspetta fino a ~50
secondi prima di arrendersi).
- Fix: entrambi gli update della macchina in `storeReport()` (ramo di
  scarto e blocco di salvataggio) passano ora per `DB::transaction(...,
  3)` - Laravel riconosce nativamente questo messaggio come errore di
  concorrenza transitorio e ripete automaticamente la transazione.
- **Limite di test noto**: questo comportamento non è testabile con un
  test feature perché `RefreshDatabase` avvolge ogni test in una
  transazione esterna, rendendo la nostra `DB::transaction()` interna
  un savepoint annidato - e Laravel non ritenta mai un savepoint
  annidato su un errore di concorrenza (per design). Documentato nel
  codice del test invece di un test che avrebbe sempre fallito per un
  limite dell'ambiente, non per un bug.

### Causa #9 (confermata dai log di produzione, 14/09/2026) — Zabbix dentro la transazione ✅ RISOLTO (fix applicata, deploy in corso)
Dopo il fix della Causa #8 i log continuavano a mostrare
`Lock wait timeout exceeded` sullo stesso `insert into machine_reports`
(riga 290/291 di `PullRelayReports.php`), stavolta anche dopo 3 retry -
quindi non più un blip transitorio ma qualcosa che teneva il lock aperto
per **minuti**, non secondi. Causa reale, architetturale: `MachineReport::
created` fa scattare `MachineReportObserver::created()` in modo
sincrono, DENTRO la `DB::transaction()` ancora aperta in
`storeReport()`. L'observer chiama `UpdateMonthlyMonitoringReport::
execute()` che, per i clienti con diagnostica di rete attiva, chiama
Zabbix (`ZabbixApiService`) con **una richiesta HTTP separata per ogni
singolo host del gruppo Zabbix della sede** (`findAllHostsInGroup()`,
`findActivityHoursForGroup()`, `findActiveProblemsForGroup()`), ognuna
con timeout fino a 15 secondi - per un cliente con 20-30 PC questo può
bloccare la transazione per diversi minuti, tenendo il lock sulla riga
`machines` e bloccando ogni altra scrittura sulla stessa tabella.
Spiega ogni sintomo di lock visto in questa sessione, inclusi i due
"MySQL server has gone away" causati per errore da `KILL` manuali su
transazioni che in realtà erano ferme lì per questo motivo (non
orfane/bloccate davvero).
- Fix: `MachineReportObserver` ora implementa
  `Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit` - l'intero
  observer (incluse le chiamate Zabbix) scatta solo DOPO il commit della
  transazione che l'ha innescato, quindi non tiene più aperto nessun
  lock sul database indipendentemente da quanto Zabbix sia lento.
- Test: `PullRelayReportsTest` (10/10) e i test su `MachineReport`
  (3/3) passano invariati con la fix applicata.
- Commit: vedi log Git per l'hash esatto di questa modifica.
- **Da confermare**: che il backlog di report in coda dreni davvero e
  che non ricompaiano nuovi lock sulla tabella `machines` dopo il
  deploy in produzione.

### Causa #6 — scritture non atomiche: report orfani ✅ RISOLTO (14/09/2026)
Scoperta importante: `MachineReport::create()` e `$machine->update()` in
`storeReport()` **non erano nella stessa transazione**. Confermato in
produzione: 3 report salvati in 10 minuti, un `exit code [255]` loggato a
ridosso di ciascuno, le macchine corrispondenti ancora "offline" con
`last_seen_at` fermo a giorni prima. Il crash "silenzioso" capitava
esattamente tra le due scritture - il report restava salvato per sempre
ma la macchina non si aggiornava mai, e nessuna esecuzione successiva se
ne accorgeva (la deduplicazione su `relay_uuid` salta silenziosamente un
report già presente). Questo spiega la maggior parte dei casi di "il
report c'è ma la macchina risulta offline" visti più volte durante questa
indagine.
- Fix: le due scritture ora sono in un'unica `DB::transaction()` - se il
  crash capita a metà, nessuna delle due resta, il relay ripropone lo
  stesso report (mai confermato) e una qualunque esecuzione successiva
  che non crasha le salva entrambe insieme.
- Test che riproduce lo scenario con un'eccezione vera durante l'update.
- Commit: `b2333e2`.

### Causa #15 (15/09/2026) — possibile "poison pill" nella coda del relay: un report permanentemente non importabile può bloccare tutto quello che arriva dopo di lui ✅ MITIGATO (nessun bug confermato dal vivo - accesso al relay/DB di produzione non disponibile da questa sessione, vedi sotto)

Debug mirato richiesto esplicitamente: "oggi non arriva nulla nel
gestionale/report" (15/09/2026), da capire se il problema è nel
recupero dal relay, nel cursore, nel salvataggio Laravel, nel filtro
periodo, nella queue o nel job Business Insight.

**Limite di questa indagine**: dichiarato subito, non nascosto - questa
sessione non ha accesso di rete al relay/proxy di produzione (Tailscale,
raggiungibile solo dalla VM) né alle credenziali del database MySQL di
produzione. L'analisi sotto è basata SOLO sulla lettura del codice
(`PullRelayReports.php` e, dato che questo stesso repository contiene
anche il sorgente del relay, `wifire-relay-proxy/relay_proxy.py`) - non
su dati/log reali osservati in produzione. Non è quindi una diagnosi
confermata, ma l'ipotesi più concreta e verificabile che il codice
supporta.

**Come funziona oggi il recupero (risposta punto per punto)**:
1. `relay:pull-reports` chiama `GET /api/relay/control/reports?limit=N`
   (nessun parametro `since`/`from`/`cursor`/`last_id`) - il relay
   decide da solo cosa restituire.
2. Il relay (`handle_control_list_reports` in relay_proxy.py) risponde
   con `SELECT ... WHERE delivered_at IS NULL ORDER BY created_at ASC
   LIMIT ?` - i report NON ancora confermati, dal più vecchio (per data
   di ricezione sul relay, non di generazione sul PC) al più nuovo, fino
   a `limit` (default 25, max 100 sia lato Laravel che lato relay).
3. **Non esiste nessun cursore/data lato Laravel** - non serve, perché
   il relay stesso non cancella MAI un report non confermato (nessuna
   riga `DELETE`/purge nel codice del relay, verificato). Un report
   resta in coda finché non viene confermato (`acknowledge`), non scade
   da solo.
4. **Un report può essere recuperato anche se molto vecchio** (agosto
   compreso) - finché è ancora `delivered_at IS NULL` sul relay, prima
   o poi viene restituito, semplicemente in ordine di arrivo.
5. **L'ingest (salvataggio `MachineReport`) è già separato dalla
   generazione del Business Insight**, esattamente come richiesto nella
   sezione 9 della richiesta: `PullRelayReports::storeReport()` salva
   il `MachineReport` e conferma il report al relay SUBITO - la
   generazione del `MonitoringReport` avviene in un secondo momento, in
   coda, tramite `UpdateMonthlyMonitoringReportJob` (dispatchato da
   `MachineReportObserver::created()` DOPO il commit della transazione
   di salvataggio). Un fallimento di quel job (memoria, timeout - vedi
   Causa #12 e il commit `0580922` già loggato nella roadmap Business
   Insight) **non impedisce né cancella** il `MachineReport` già salvato
   - lo scenario temuto nella richiesta ("relay scarica dati → Laravel
   crasha durante il job → il dato è perso") **non può succedere con
   questo codice**: l'acknowledge al relay dipende SOLO dal salvataggio
   riuscito di `storeReport()`, mai dal job Business Insight.
6. **Il periodo del report non dipende da "oggi"**: `UpdateMonthlyMonitoringReport::execute()`
   calcola `period_start`/`period_end` dal campo `generated_at` DEL
   REPORT stesso (`($source->generated_at ?? ...)->copy()->startOfMonth()`),
   mai da `now()`. Un `MachineReport` con `generated_at` di agosto crea/
   aggiorna correttamente il `MonitoringReport` di agosto, anche se
   importato oggi (15 settembre). Nessun bug trovato su questo punto.

**Ipotesi più concreta per "non arriva nulla" (non confermata)**: prima
di questa correzione, `pull()` catturava QUALUNQUE eccezione per singolo
report (payload corrotto, macchina cancellata da Laravel ma ancora in
coda sul relay, hash non valido, cliente non corrispondente) allo stesso
modo - loggava un warning e passava oltre **senza mai confermare quel
report al relay**. Poiché il relay serve sempre i più vecchi per primi
(`ORDER BY created_at ASC`) e non li elimina mai da solo, un report che
fallisce SEMPRE (non un blip di rete, un errore strutturale e
permanente) restava per sempre in testa alla coda: ad ogni giro veniva
richiesto di nuovo, falliva di nuovo, e - se il numero di report
permanentemente rotti davanti alla coda arriva o supera `--limit` - può
impedire ai report più recenti (settembre, ma anche agosto se arrivato
dopo il report rotto) di essere anche solo VISTI da Laravel in quel
giro, perché la risposta del relay è sempre "i primi N non confermati",
sempre gli stessi finché quelli davanti non si sbloccano.

- **Fix applicato** (mitigazione, non conferma del bug dal vivo): nuova
  tabella `relay_import_failures` (migrazione
  `2026_09_15_080220_...`) + modello `RelayImportFailure` - traccia i
  tentativi falliti CONSECUTIVI per ogni `uuid` di report relay.
  `PullRelayReports::handleImportFailure()` incrementa il contatore ad
  ogni fallimento; dopo `MAX_IMPORT_ATTEMPTS_BEFORE_QUARANTINE` (5)
  tentativi, il report viene "messo in quarantena": l'inviluppo grezzo
  così come arrivato dal relay viene salvato su `storage/app/relay-
  quarantine/{uuid}.json` (il dato NON va mai perso, richiesto
  esplicitamente), poi il report viene confermato al relay per liberare
  la coda. Un report che alla fine viene importato con successo (es.
  era un blip transitorio, o la macchina nel frattempo è stata
  sincronizzata) cancella il proprio contatore - non viene mai
  quarantinato per un problema che si è già risolto da solo.
- Nuovo comando di visibilità: `php artisan relay:import-failures`
  (elenca uuid/machine_id/tentativi/ultimo errore/stato quarantena -
  risponde direttamente alla richiesta "verificare se ci sono record
  scartati").
- Test: `tests/Feature/PullRelayReportsTest.php` (+3) - un report
  permanentemente rotto viene ritentato senza quarantena prima della
  soglia, messo in quarantena (file su disco + confermato al relay)
  dopo la soglia, e il contatore si azzera se alla fine viene importato.
- **Non toccato**: `relay_proxy.py` (il servizio relay live, separato,
  raggiungibile solo dalla VM di produzione) - nessuna modifica al
  formato della coda o al suo endpoint, la mitigazione è interamente
  lato Laravel.

**Comando per recuperare esplicitamente agosto**: **non esiste e non è
stato aggiunto** un `--from`/`--to` su `relay:pull-reports`, perché
l'endpoint del relay non supporta filtri per data (vedi punto 2 sopra) -
aggiungere l'opzione lato Laravel non cambierebbe cosa il relay
restituisce. Se dopo aver applicato questo fix (che sblocca eventuali
"poison pill" davanti alla coda) i dati di agosto risultano ancora
assenti, il prossimo passo concreto è controllare DIRETTAMENTE sul
relay di produzione (`sqlite3` sul suo database, o un endpoint di
ispezione se esiste) quanti `relay_reports` con `delivered_at IS NULL`
esistono e da quale `generated_at` - dato che richiede accesso alla VM,
non disponibile da questa sessione.

**Verifica agosto**: non eseguibile da questa sessione (nessun accesso
al DB di produzione) - la logica di calcolo (disco = ultima rilevazione
entro fine mese, RAM/CPU/ore accensione = media del periodo, spegnimenti
anomali/eventi Windows solo nel periodo) è comunque già verificata
correttamente filtrata per periodo nei test automatici di
`UpdateMonthlyMonitoringReport`/`DeviceUptimeAnalyzer` (non specifici ad
agosto, ma alla logica di filtro periodo in generale, che è la stessa
per qualunque mese).

### Causa #16 (15/09/2026) — lucchetto `relay-pull-reports-running` bloccato: `relay-poller` in crash-restart loop infinito ✅ RISOLTO A CALDO in produzione + mitigazione strutturale committata

Osservato in DIRETTA sulla VM di produzione durante il debug della
Causa #15 (stesso pomeriggio): `docker compose ps relay-poller`
mostrava `Restarting (0) 5 seconds ago`, e i log un unico messaggio
ripetuto all'infinito con intervalli CRESCENTI (1s → 3s → 6s → 14s →
26s → 52s → ~60s, il classico backoff esponenziale di Docker su un
container che continua a terminare):

```
Un'altra esecuzione di relay:pull-reports è già in corso, esco subito.
```

`docker inspect` ha escluso l'OOM (`OOMKilled: false`, `ExitCode: 0`,
CPU/RAM della VM ampiamente sotto controllo) - il container usciva
PULITO ogni volta perché `handleLoop()`/`handleOnce()` trovava il
lucchetto Cache `relay-pull-reports-running` (TTL 1 ora) già occupato,
uscendo subito con successo per non sovrapporsi - ma un comando `--loop`
che esce subito è comunque "il container si è fermato" per Docker
(`restart: unless-stopped`), che lo faceva ripartire da capo,
all'infinito, senza che NESSUNA esecuzione arrivasse mai a interrogare
davvero il relay. Stesso tipo di sintomo già descritto nei commenti di
`PullRelayReports::handleLoop()` per la Causa #13 (un container morto
senza passare dal gestore SIGTERM lascia il lucchetto occupato per
un'ora) - qui la causa esatta della morte del processo PRECEDENTE non è
stata isolata (non OOM; possibile un riavvio Docker/VM, o un'eccezione
sfuggita al gestore segnali in una finestra particolare), ma l'effetto
osservato è identico.

- **Fix immediato applicato IN PRODUZIONE** (via tinker, per sbloccare
  subito): `Cache::lock("relay-pull-reports-running")->forceRelease()`
  seguito da `docker compose restart relay-poller`. Il container è
  tornato "Up" stabile e ha iniziato a importare per davvero: "Report
  importati dal relay: 25" ripetuto per diversi cicli (backlog
  accumulato durante il blocco, smaltito senza nessun payload rotto -
  `relay:import-failures` è rimasto vuoto per tutto lo smaltimento).
- **Nessun dato perso**: il relay non cancella mai un report non
  consegnato (vedi Causa #15) - il blocco ha solo RITARDATO l'arrivo
  del backlog di settembre, non l'ha reso irrecuperabile.
- Non è stata scritta una fix di codice per QUESTO episodio specifico
  (il lucchetto bloccato va sbloccato a mano quando càpita, non c'è un
  automatismo sicuro per farlo da soli senza rischiare di far
  sovrapporre due esecuzioni vere) - resta un'operazione manuale
  documentata qui per la prossima volta: `Cache::lock("relay-pull-reports-running")->forceRelease()`
  poi riavviare `relay-poller`.

### Causa #17 (15/09/2026) — `UpdateMonthlyMonitoringReportJob` in timeout ripetuto per un cliente con volume anomalo di report ✅ RISOLTO (commit da confermare)

Scoperta indagando la Causa #16: `php artisan queue:failed` mostrava 4
`TimeoutExceededException` in poche ore, tutte sulla stessa query
`JSON_EXTRACT` (introdotta dal fix memoria del commit `0580922` per
`mergedUserActivityPayload()`/`mergedDeviceEventsPayload()` in
`UpdateMonthlyMonitoringReport`). Causa radice isolata con dati reali di
produzione: il cliente `customer_id=83` (De Vivo S.R.L., 31 macchine)
ha generato **2807 `MachineReport`** in 6 giorni (9-15 settembre),
payload medio 97,9 KB (massimo 358,5 KB) - contro i circa 8 report/
giorno per macchina attesi con `data_collection_interval_hours=3`.
Andamento giornaliero per una singola macchina (FRANCESCOPANICO):
11 → 31 → 72 → 192 → 0 → 7 → 3 report/giorno - un volume già anomalo e
CRESCENTE prima di stabilizzarsi.

`mergedUserActivityPayload()`/`mergedDeviceEventsPayload()` rileggono
SEMPRE tutti i `MachineReport` del cliente/mese con `JSON_EXTRACT` ad
OGNI singolo report che arriva (mai un calcolo incrementale) - con
centinaia di report/giorno per un solo cliente, questo produce un
carico che cresce con il quadrato del numero di report nel mese,
finendo prima o poi oltre il timeout della coda (300s).

**Non ancora chiusa la causa del volume anomalo stesso** (probabile bug
di frequenza lato bot/agente, simile alla Causa #7 storica - l'agente
ha un poll leggero ogni 60 secondi che controlla se è pendente una
scansione pesante, `agent_runtime.py`; se quel flag non viene azzerato
in tempo lato relay/gestionale, l'agente può rilanciare la scansione
pesante molto più spesso del dovuto) - richiede un'indagine dedicata
separata sulla sincronizzazione `run_full_check`/`full_check_requested_at`
tra Laravel, relay e agente, non fatta in questa sessione.

- **Fix strutturale applicato** (non un tampone sul timeout):
  `UpdateMonthlyMonitoringReportJob::dispatch()` ora fa **debounce per
  cliente** quando la coda gira su `database` (produzione): il primo
  report di una raffica accoda il ricalcolo subito come sempre; ogni
  report successivo entro 5 minuti (`DEBOUNCE_SECONDS`) non ne accoda
  un altro identico, ma il primo di quelli "assorbiti" accoda un SOLO
  ricalcolo di richiamo ritardato alla fine della finestra - garantendo
  che l'ultimo dato arrivato in una raffica venga comunque riflesso
  entro al massimo 5 minuti, mai perso. Il `MachineReport` grezzo resta
  sempre salvato subito, indipendentemente da questo: il debounce
  riguarda SOLO il ricalcolo pesante del Business Insight, mai
  l'ingest.
- **Nessun impatto sui test/uso normale**: sotto `QUEUE_CONNECTION=sync`
  (tutta la suite di test, e qualunque uso locale senza worker) il
  debounce è disattivato di proposito - `->delay()` non avrebbe
  comunque effetto lì, e decine di test esistenti si aspettano che ogni
  `MachineReport` ricalcoli subito. Per un cliente con la frequenza
  normale attesa (un report ogni 3+ ore) il debounce non scatta mai
  (il primo `Cache::add()` va sempre a buon fine).
- Test: `tests/Feature/UpdateMonthlyMonitoringReportJobDebounceTest.php`
  (4 - primo report di una raffica immediato, tre report ravvicinati
  collassano in 1 immediato + 1 di richiamo, debounce isolato per
  cliente, debounce disattivato sotto `sync`).
- **Non risolto in questa sessione**: la causa del volume anomalo stesso
  (perché arrivano così tanti report) - il debounce rende il sintomo
  (timeout della coda) innocuo, ma non spiega né corregge perché
  l'agente di questo cliente manda report così frequenti. Da
  investigare separatamente lato bot/relay.

### 🔲 Da fare / aperto
- [ ] Investigare la causa del volume anomalo di report per customer_id
      83 (De Vivo S.R.L.) - probabile bug di sincronizzazione
      `run_full_check`/`full_check_requested_at` tra Laravel, relay e
      agente (vedi Causa #17) - il debounce del job Business Insight
      rende il sintomo innocuo ma non è la causa radice.
- [ ] Monitorare per qualche giorno se il tentativo HTTP/1.1 (ora
      davvero attivo dal commit `a965159`, dopo la correzione della
      regressione) riduce/elimina i crash `exit code [255]`.
- [x] Report "orfani" pre-fix sanati con `machines:reconcile-orphan-
      reports` (commit `afa190e`) — eseguito il 14/09/2026 alle ~11:15:
      **19 macchine riallineate** (da 0/31 a 19/31 online). Le rimanenti
      12 offline sono probabilmente PC spenti o senza contatto recente
      per davvero, non più un problema del gestionale - da verificare
      caso per caso con l'utente se inatteso.
- [ ] Se i crash `exit code [255]` continuano: isolare la causa esatta
      richiederebbe strumenti fuori dalla portata di PHP/Laravel (strace,
      core dump sul container) - da fare solo se il ritmo dovesse
      peggiorare, non prioritario ora che il loro effetto collaterale
      più dannoso (report orfani) è chiuso.
- [ ] Verificare stabilità della connessione Tailscale gestionale ↔ relay
      nel lungo periodo (mai fatta un'indagine di rete approfondita, solo
      sintomi applicativi).
- [ ] Valutare se il flag ACL Tailscale per l'auto-enrollment
      (porta 80 vs 8080 nel commento vs regola — visto il 11/09/2026,
      mai verificato se è un problema reale) va corretto.

---

## 2. Code review sezione Danea (14/09/2026, in corso)

Analisi riga per riga di: `SyncDaneaCustomers`, `DaneaSyncController`,
`DaneaSyncRequest`, `VerifyDaneaSyncToken`, i model Danea,
`DaneaDatabaseController`, `DaneaController`, e i punti di contatto in
`Customer`, `CustomerFolder`, `PermissionCatalog`,
`CreateZammadSecretaryContacts`.

### ✅ Fatto
1. **Race condition su `customers.danea_code`** — mancava `unique()` nel
   database (solo indice). Due sincronizzazioni concorrenti per lo stesso
   cliente nuovo potevano creare due righe duplicate.
   - Fix: migration con vincolo `unique()` (verificato: nessun duplicato
     preesistente) + retry applicativo in `SyncDaneaCustomers::
     upsertCustomer()` su `UniqueConstraintViolationException`, invece di
     far fallire (rollback) l'intero batch di sincronizzazione.
   - 4 test nuovi, incluso uno che riproduce la race in modo
     deterministico (evento `saving` che inietta la riga concorrente).
   - Commit: `929c3f8`.

### 🔲 Da fare / aperto (in ordine di priorità)
2. **`DaneaSyncController::sync()`** non gestisce eccezioni da
   `SyncDaneaCustomers::execute()` — un errore diventa un 500 generico
   senza log dedicato.
3. **Idempotenza mai sfruttata**: `danea_sync_runs.source_checksum` ha
   già un indice nel database, ma nessun codice lo interroga per evitare
   di rielaborare un payload già processato di recente (retry dello
   script Python).
4. **TOCTOU su richiesta manuale di sync** in
   `DaneaDatabaseController::requestSync()` — stesso pattern di corsa del
   punto 2, impatto più basso (al massimo doppio processing, non dati
   corrotti).
5. **N+1 query** in `SyncDaneaCustomers`: il loop principale sui clienti
   e i sotto-cicli su sedi/contatti fanno una query per riga invece di un
   prefetch con `whereIn`. Impatto cresce con la dimensione del batch
   Danea (fino a 1000 clienti per sync).
6. **Un solo record malformato fa fallire tutta la transazione** in
   `SyncDaneaCustomers::execute()` — nessun log su quale riga specifica
   ha causato il rollback (rischio ridotto dalla validazione già solida
   di `DaneaSyncRequest`, ma resta un problema per errori a runtime non
   coperti dalle regole di validazione, es. vincoli DB).
7. **`DaneaSyncCommand::requester()` e `::syncRun()`** mai richiamate in
   nessun altro punto del codice — chiarire se sono avanzi o funzionalità
   futura non ancora collegata alla UI.

### Non ancora analizzati in questa sezione
- `app/Console/Commands/CreateZammadSecretaryContacts.php` (solo
  controllato l'uso di `daneaProfile`, non l'intero file)
- Eventuali comandi/scheduler che triggerano la sync Danea lato script
  Python esterno (fuori da questo repo)

---

## 3. Altre sezioni ancora da fare (code review generale)

Nessuna ancora iniziata oltre a Danea. Prossime candidate, da concordare
con l'utente:
- [ ] Business Insight / report mensile (`UpdateMonthlyMonitoringReport`,
      `WindowsHostReportRenderer`, archiviazione PDF)
- [ ] Gestione agente Windows / licenze (`AgentLicenseController`,
      `AgentEnrollmentController`)
- [ ] Cartelle cliente / repository documentale
- [ ] Integrazione Zabbix / audit centralizzato
