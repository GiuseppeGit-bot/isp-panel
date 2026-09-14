# Debug gestionale — registro completo

Diario di tutte le sessioni di debug sul flusso dati bot → relay → gestionale e
sulla code review della sezione Danea. Aggiornare questo file man mano che si
trovano/risolvono problemi, non solo a fine sessione.

Cliente di riferimento usato nei test: `customer_id = 83` (De Vivo).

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

### Stato al 14/09/2026, ore ~11:00
Verificato `docker compose logs scheduler` nella finestra 08:51-09:02
(dopo il deploy di `1d8ce04`): il pattern è quello giusto — tick che
trovano il comando ancora occupato mostrano "No scheduled commands are
ready to run" (il mutex a 15 minuti blocca correttamente le
sovrapposizioni) invece di partire comunque in parallelo, ed è comparsa
un'esecuzione da soli 4 secondi (segno che la coda si sta svuotando). I 2
crash delle 10:55/10:56 restano non spiegati con certezza — probabilmente
precedenti alla stabilizzazione del nuovo comportamento, o il crash raro
"silenzioso" mai isolato del tutto. In osservazione: confermare se
continuano a comparire ORA che il pattern sano è confermato attivo.

### 🔲 Da fare / aperto
- [ ] Monitorare se `exit code [255]` continua a comparire ORA che il
      pattern di non-sovrapposizione a 15 minuti è confermato attivo
      (verificato `docker compose logs scheduler` 08:51-09:02: corretto).
- [ ] Se persistono: indagare più a fondo la causa dei crash "silenziosi"
      exit 255 (nessuna eccezione PHP loggata neanche con `report()`) —
      ipotesi non ancora verificate: crash nativo in curl/OpenSSL su
      connessione Tailscale instabile, o problema di risorse sul
      container/VM.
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
