# Business Insight V2 — Roadmap tecnica

> Documento di lavoro, non di prodotto. Aggiornalo ogni volta che una fase cambia stato — è pensato per essere letto da un altro sviluppatore o da un'altra sessione AI senza dover rileggere l'intera cronologia chat.
>
> Documento correlato (visione di prodotto, più alto livello, precedente a questo lavoro): [`Wi-Fire_Business_Insight_-_Roadmap_Completa.md`](Wi-Fire_Business_Insight_-_Roadmap_Completa.md). Log dei bug di pipeline (relay/queue/Zabbix, non specifico al Business Insight): [`DEBUG_GESTIONALE_TOTALE.md`](DEBUG_GESTIONALE_TOTALE.md).
>
> Legenda: `[x]` completato e verificato · `[ ]` da fare · `[!]` attenzione/criticità aperta.

---

## 1. Obiettivo generale

Business Insight V2 deve diventare una **dashboard interattiva stile mini web app**, non più una pagina lunga da scorrere:

- riquadri cliccabili in cima (KPI/stato sintetico per area);
- una modal grande per ogni riquadro, con dentro il dettaglio completo (tabelle, grafici, azioni consigliate);
- Assistente Wi-Fire (Tutorial contestuale) che funziona sia sui riquadri sia dentro le modal;
- terminologia sempre prudente (mai un giudizio sulla produttività/presenza delle persone).

Regola che non cambia finché non detto esplicitamente il contrario:

> **Video = dashboard interattiva a riquadri/modal.**
> **PDF/stampa = report completo tradizionale, lineare, con tutte le sezioni aperte — invariato rispetto a prima della Fase 5.**

Nessuna sezione deve sparire dalla stampa perché "dentro una modal" — il CSS `@media print` deve sempre riportare tutto a blocco statico.

---

## 2. Fasi già completate

### Fase 1 — Business Insight Engine / Repository / Report V2
`[x]` Completata (lavoro pre-esistente a questa sessione, confermato nel codice attuale)

- generazione Business Insight V2 (`BusinessInsightDocumentRenderer`, `ExecutiveDashboardBuilder`, `ExecutiveSummaryBuilder`);
- separazione dati/report/repository documentale;
- repository documentale (Cartelle cliente) come archivio ufficiale dell'HTML finale (`BusinessInsightArchiver`);
- report ufficiale HTML salvato nella cartella cliente, non più incollato nell'email;
- `print-v1.blade.php` mantenuta solo come legacy/fallback, mai più il percorso principale;
- workflow del report (bozza → preparato → approvato → inviato), branding cliente (`BrandingManager`), invio via ZIP, formule/variabili testuali (`ReportTextResolver`/`ReportMessageDefaults`/`FormulaManager`/`VariableManager`), storico report.

### Fase 2 — Analytics / Snapshot / Trend
`[x]` Completata (lavoro pre-esistente a questa sessione, confermato nel codice attuale)

- Analytics engine a sezioni indipendenti (`app/Support/Analytics/*`: `BusinessInsightSectionPipeline`, `AnalyticsContext`, `AnalyticsConfigurationResolver`);
- `AnalyticsSnapshot` (uno per cliente/mese) per confronto mensile e trend storico;
- `MonthlyComparisonSection`/`HistoricalTrendSection`/`HistoricalTrendBuilder`;
- configurazione a sezioni attivabili/disattivabili (`analytics_section_configurations`, chiavi: `executive_dashboard`, `executive_summary`, `health_score`, `monthly_comparison`, `historical_trend`, `security`, `digital_activity`, `presence` — 8 chiavi, non più 9: `network` è stata rimossa col commit `2a9ec52` insieme alla raccolta dispositivi di rete);
- Digital Health Score (media pesata trasparente, non un numero a scatola chiusa — `ExecutiveDashboardBuilder::build()`).

### Fase 3 — Hardware nel report
`[x]` Completata (lavoro pre-esistente a questa sessione, confermato nel codice attuale)

Aggiunti/gestiti nella tabella "Salute PC" (`v2-technical-sections.blade.php`, `WindowsHostReportRenderer::healthRow()`):

- disco libero, capacità disco, RAM usata/totale, CPU, OS, architettura;
- dettaglio hardware compatto **dentro** la cella della tabella (`v2/hardware-value.blade.php`, `<small>` sotto il valore principale) — corretto dopo la richiesta esplicita di non avere più blocchi enormi separati per PC.

Regola di calcolo che resta valida e va rispettata in ogni sviluppo futuro:

- **RAM** = media reale del periodo, **solo se calcolata davvero** (altrimenti N/D, mai un valore inventato);
- **CPU** = media reale del periodo, stessa regola;
- **Disco libero** = **ultima rilevazione disponibile**, mai una media (uno storico di percentuali disco medie non ha senso: conta solo quanto spazio c'è oggi).

### Fase 4 — Terminologia prudente e disclaimer unico
`[x]` Completata (lavoro pre-esistente a questa sessione, confermato nel codice attuale — `ReportMessageDefaults.php`, commit `b78ef38` "Use cautious wording in business insight reports")

Eliminati termini assoluti/contestabili, un solo disclaimer finale (`v2-conclusion.blade.php`, sezione "Nota sull'interpretazione dei dati" — sostituito integralmente dal Disclaimer del Branding Manager se il cliente ne ha scritto uno proprio, mai mostrato due volte).

**Da evitare** (non devono comparire in nessun testo nuovo): *Perfetto, Tutto ok, Nessuno da solo, OK rating 5/5 (come giudizio assoluto), MEDIO rating 4/5 (idem), Presenze, Ore lavorate, Produttività, Dipendente inattivo.*

**Da usare**: *Regolare, Esito regolare, Non rilevate, Nessuna anomalia rilevata, Stato regolare, Da monitorare, Da verificare, Anomalie rilevate, PC con dati non disponibili, Attività digitale rilevata, Tempo senza attività rilevata.*

### Fase 5 — Dashboard a riquadri/modal
`[x]` Completata in questa sessione — commit `c4bdb93` *"Add tile dashboard with modal sections to Business Insight (screen only)"*

- dashboard video con griglia di riquadri (`.v2-tile-grid`) sempre visibile sotto hero + panoramica esecutiva;
- 6 riquadri principali, ognuno apre una modal grande (`.v2-modal-section`) con dentro il contenuto **originale, non riscritto**:
  1. Salute infrastruttura
  2. Dettagli tecnici
  3. Attività PC
  4. Confronto mensile
  5. Trend storico
  6. Note e disclaimer
- riuso al 100% dei partial esistenti (nessuna tabella riscritta da zero, solo racchiusa in un nuovo contenitore);
- JS di apertura/chiusura modal (click su riquadro, bottone ×, click su backdrop, tasto Escape);
- Tutorial/Assistente Wi-Fire non toccato — funziona invariato sia sui riquadri sia dentro le modal (il suo listener è delegato a `document`, indipendente dalla posizione nel DOM);
- nuovo blocco `@media print` dedicato che neutralizza tutta la UI a riquadri/modal e riporta ogni sezione a blocco statico normale — **stampa/PDF verificata invariata** (test manuale nel browser + `MonitoringReportWorkflowTest`).

Nella stessa area di lavoro, in una fase successiva della sessione, è stata anche implementata la **sezione "Attività utenti" disattivabile** (vedi sotto: non era ancora presente quando questo file è stato impostato per la prima volta come "prossima fase", ma **è già stata completata**):

`[x]` Completata in questa sessione — commit `5c2fe34` *"Make the digital activity/users section toggleable per customer"*

- riusa la configurazione a sezioni già esistente (`analytics_section_configurations`, chiave `digital_activity`) invece di crearne una nuova;
- quando disattivata: il riquadro "Attività PC" e la sua modal non vengono nemmeno generati (non solo nascosti via CSS), i KPI/scorecard derivati (Attività digitale media, Fascia operativa media, Inattività rilevata, Utenti con anomalie, card "Livello di Attività Digitale"/"Anomalie operative") spariscono dalla copertina sempre visibile, l'email non la cita più;
- **nessun dato cancellato**: `presence_summary`/`activity_summary` restano nel `MonitoringReport`, solo esclusi dal calcolo di quella singola resa — riattivabile immediatamente senza sviluppo;
- fallback UI minimale creata (checkbox in "Impostazioni Business Insight" → "Sezioni del report", dietro permesso `clients.edit`);
- copertura test: `BusinessInsightDigitalActivityToggleTest` (6 test).

> **Nota per chi riprende questo file**: la sezione 5 "Fasi successive" più sotto elencava in origine un "toggle Attività utenti" come lavoro ancora da fare — **è un errore di allineamento, il toggle è già stato implementato e commitato** (vedi sopra). Non rifarlo da capo: verificare prima lo stato reale nel codice/commit.

### Fase 6 — Preview locale Business Insight V2
`[x]` Completata in questa sessione — commit `e5ee885` *"Add a local dev-only preview of Business Insight V2 with demo data"*

- route locale `GET /dev/business-insight-preview?scenario=...`, fuori dal gruppo `auth` (serve a chi sviluppa il layout, non serve login);
- 4 scenari demo: `regular`, `warning`, `critical` (include una minaccia Safety Scanner simulata), `mixed` (default);
- dati interamente fittizi (`BusinessInsightDemoDataBuilder` + `BusinessInsightDemoScenarios`) — inseriti per davvero in una transazione DB **sempre annullata** (`DB::rollBack()` in un `finally`, mai un commit): nessuna traccia resta nel database, verificato con test dedicato;
- nessuna email inviata (verificato con `Mail::fake()`/`assertNothingSent()`);
- protezione: sempre attiva in `APP_ENV=local`; fuori da locale risponde 404 a meno di `BUSINESS_INSIGHT_PREVIEW=true` esplicito (`config('services.business_insight_preview')`);
- riusa al 100% la vista reale `monitoring-reports.print` — nessun secondo template.
- **Nota**: la preview oggi **non** include dati per uptime/spegnimenti anomali/velocità rete (vedi Fase C più sotto) — deliberatamente, perché quei controlli non hanno ancora un posto nel template reale: aggiungerli alla preview prima che esistano nel report vero avrebbe creato un pezzo di UI scollegato.

---

## 3. Problemi tecnici individuati

### Pipeline attuale dell'agente

Pipeline **attiva** (quella che conta per ogni sviluppo nuovo):

```
WifireAgent.exe
  → monitor-local.ps1
  → relay/proxy
  → POST /api/agent/report (AgentLicenseController::report)
  → MachineReport (creato)
  → MachineReportObserver::created()
  → UpdateMonthlyMonitoringReportJob (coda) → UpdateMonthlyMonitoringReport::execute()
  → MonitoringReport (Business Insight)
```

Pipeline **legacy** (da Domain Controller/WEF, coesiste ma non è più quella principale per i PC):

- `monitor.ps1` (audit-centralizzato, scansione via WMI/WinRM di tutto il dominio);
- `run-safety-scanner.ps1`;
- `/api/audit/*`, `AuditReport`, `AuditReportItem`.

`[!]` **Non toccare la pipeline legacy** finché non viene decisa esplicitamente una pulizia separata — resta storico/di transizione.

### Safety Scanner — alert mancante da `security_scan_status`
`[x]` Risolto in questa sessione — commit `7f31a31` *"Create a critical alert from security_scan_status.result too"*

- `monitor-local.ps1` manda sempre `security_scan_status` (stato per-PC ad ogni esecuzione), ma **non manda mai `security_scan_alerts` popolato** (è sempre `@()` nella pipeline nuova — verificato leggendo il file);
- `MachineReportObserver` generava l'alert critico "Minaccia rilevata" **solo** leggendo `security_scan_alerts`: con la pipeline nuova, una minaccia reale (`security_scan_status.result = "threat"`) non produceva mai un alert;
- corretto con un nuovo metodo `alertOnSecurityScanStatusThreats()`, stessa chiave di deduplica (`source_type`/`source_id`) del percorso esistente, nessun doppione, nessuna modifica alla pipeline legacy;
- 5 test nuovi in `AlertNotificationsTest`.

### Out of memory / queue (`UpdateMonthlyMonitoringReportJob`, `relay:pull-reports`)
`[x]` Risolto (commit `0580922` *"Fix report queue memory limits"*, **non fatto in questa sessione** — comparso sul repository dopo il push precedente, verificato leggendo il diff, non verificato personalmente a runtime in questa sessione)

Sintomi documentati (coerenti con quanto già visto e risolto una volta per il percorso *web* "Rigenera" in `docs/DEBUG_GESTIONALE_TOTALE.md`, Causa #12 — questa è la stessa classe di problema ma sul percorso **queue**, non web):

- `UpdateMonthlyMonitoringReportJob` poteva fallire con `Allowed memory size of 134217728 bytes exhausted` (limite PHP CLI/queue di default, 128 MB);
- errori di `max_execution_time` di 30 secondi sulla stessa coda;
- job finiti in `failed_jobs` dopo 3 tentativi (`--tries=3`).

Il commit `0580922` interviene su:
1. `UpdateMonthlyMonitoringReportJob::handle()` — `ini_set('memory_limit', '1024M')` e `ini_set('max_execution_time', '0')` a inizio job;
2. `docker-compose.yml` — sia `relay-poller` sia `relay-queue-worker` avviati con `php -d memory_limit=1024M -d max_execution_time=0` e il worker con `--timeout=300`; `relay:pull-reports` passato da `--limit=100` a `--limit=25` (lotti più piccoli);
3. `UpdateMonthlyMonitoringReport::mergedUserActivityPayload()` — non carica più l'intera colonna `payload` di ogni report storico (poteva pesare centinaia di KB l'uno, con decine/centinaia di report per macchina), ma legge solo `data.user_activity.sessions` via `JSON_EXTRACT` lato MySQL, con `cursor()` invece di `get()` (stesso principio già applicato altrove per lo stesso tipo di problema, vedi Causa #12).

`[!]` **Da verificare** (non fatto in questa sessione, solo documentazione): che questi limiti alzati siano sufficienti in produzione con i volumi reali attuali, e che `failed_jobs` sia stato ripulito **solo dopo** aver confermato il fix (mai prima — un job fallito per un bug reale va capito, non solo scartato).

---

## 4. Fasi successive da fare

### Prossima Fase A — Stabilizzazione tecnica
`[x]` **In gran parte già coperta** dal commit `0580922` (vedi sopra) — verificare solo quanto segue prima di considerarla chiusa:

1. `[x]` memory_limit PHP CLI/queue alzato (`1024M`, sia job che worker/poller);
2. `[x]` max_execution_time per CLI rimosso (`0`);
3. `[x]` queue worker con timeout esplicito (`--timeout=300`);
4. `[ ]` verificare in produzione che `relay:pull-reports --limit=25 --loop` non abbia introdotto un collo di bottiglia (lotti più piccoli = più cicli, da confermare che la coda resti comunque a 0 come richiesto in precedenza);
5. `[ ]` confermare che i dati arrivino regolarmente nel gestionale dopo il deploy di `0580922` (monitoraggio, non solo lettura codice);
6. `[ ]` confermare che `UpdateMonthlyMonitoringReportJob` non fallisca più su clienti con storico grande;
7. `[ ]` pulire `failed_jobs` **solo dopo** aver confermato quanto sopra, mai prima.

### Prossima Fase B — Toggle Attività utenti
`[x]` **Già completata** — vedi Fase 5 sopra (commit `5c2fe34`). Non è più una fase futura: se serve altro lavoro su questo toggle (es. UI di configurazione più ricca, toggle anche per `presence` separatamente da `digital_activity`), va aperta come una nuova voce, non riaprendo questa.

### Prossima Fase C — Nuovi controlli PC
`[!]` **In corso** — sotto-fase 1 (aggregazione Laravel di uptime/spegnimenti anomali, nessuna modifica al bot) completata; sotto-fasi 2-3 (velocità rete, bot) non ancora iniziate. Riassunto dell'analisi originale per chi non ce l'ha:

| Controllo | Stato dati | Nota |
|---|---|---|
| Ore medie di accensione PC | `[!]` parziale — solo via Zabbix (`ZabbixApiService::findActivityHoursForGroup()`), non applicabile alla pipeline nuova | ricavabile dagli eventi Windows `6005`/`6006`/`6008` già raccolti da `windows_activity.ps1` per ogni PC con agente — serve solo aggregazione lato Laravel, **nessuna modifica al bot** |
| Spegnimenti anomali | `[!]` eventi grezzi già presenti (`EventId 6008`, `Type: 'unexpected_shutdown'`) dentro `data.user_activity.events[]`, ma **nessun codice Laravel li legge/aggrega** | serve solo aggregazione lato Laravel, **nessuna modifica al bot** |
| Velocità scheda di rete | `[!]` disponibile parzialmente via Zabbix (`net.if.speed[...]`) ma **oggi scartata** prima di arrivare alla vista (`WindowsHostReportRenderer::healthRow()` non la include); **assente del tutto** nella pipeline nuova | serve modifica **sia** al bot (`monitor-local.ps1` → aggiungere lettura `Win32_NetworkAdapter`/`Get-NetAdapter`) **sia** a Laravel (includere il campo, correggere la formattazione forzata in Gbps per distinguere 1 Gbps/100 Mbps) |

Stato dei passi:
1. `[x]` **Fatto** (15/09/2026) — aggregazione eventi 6005/6006/6008 lato Laravel, nessuna modifica al bot:
   - nuova classe `App\Support\DeviceUptimeAnalyzer` (accoppia avvio→spegnimento per PC, stesso principio di `Add-WifireClosedSession` in `windows_activity.ps1` ma applicato al dispositivo invece che alla sessione utente; conta gli spegnimenti anomali anche senza un avvio noto nella finestra osservata);
   - nuova colonna `monitoring_reports.device_uptime_summary` (json, migrazione `2026_09_15_070513_...`), stesso pattern fisso di `pc_status_summary`/`presence_summary` (mai dentro l'HTML modificabile);
   - `UpdateMonthlyMonitoringReport::deviceUptimeSummaryFor()` + `mergedDeviceEventsPayload()` (merge degli eventi di TUTTE le macchine del cliente nel periodo, stesso principio già usato per le sessioni utente - `JSON_EXTRACT`+`cursor()`, stessa ottimizzazione già applicata dopo il fix memoria);
   - **deliberatamente NON dietro `presence_tracking_enabled`**: è un dato di dispositivo, non di persona - un cliente può volerlo anche con "controllo ore" disattivato;
   - test: `tests/Feature/DeviceUptimeAnalyzerTest.php` (13, algoritmo puro) + `tests/Feature/DeviceUptimeSummaryTest.php` (4, wiring end-to-end via `MachineReport`).
1bis. `[x]` **Fatto** (15/09/2026, aggiunta alla stessa fase) — "Eventi Windows da verificare" (spegnimenti anomali + riavvii inattesi, terminologia prudente, MAI "PC guasto"): stesso principio di `deviceUptimeSummaryFor()`, nessun nuovo Event ID, nessuna modifica al bot.
   - `DeviceUptimeAnalyzer::windowsEventsSummary()` unisce spegnimenti anomali (6008) e riavvii inattesi (inferiti, non un Event ID diretto) in `device_uptime_summary['details'][]['windows_events']` (count/severità ok-medium-critical/ultimo evento/descrizione/azione consigliata) - stessa colonna già creata al passo 1, nessuna nuova migrazione;
   - testi in `ReportMessageDefaults` (chiavi `windows_events.*`), personalizzabili dal gestionale come tutto il resto (`ReportTextResolver`);
   - **Event ID valutati per Bot V2, non ancora raccolti da nessuna pipeline**: Kernel-Power 41, BugCheck 1001, Disk 7/51/55/153, Ntfs 55, Service Control Manager 7000/7001/7031/7034, WHEA-Logger 17/18/19, Windows Error Reporting 1000/1001 - se servono, vanno aggiunti a `windows_activity.ps1` (stesso file che già legge 6005/6006/6008), non un nuovo script.

   **Correzione (15/09/2026, stesso giorno)**: la vista iniziale (partial `windows-events-summary.blade.php` a sé) è stata **rifatta** subito dopo, su richiesta esplicita ("non voglio mille sezioni nuove separate") - il file è stato cancellato e i dati confluiti come colonne compatte nella tabella "Salute PC" stessa. Vedi passo 1ter.
1ter. `[x]` **Fatto** (15/09/2026) — correzione: ore accensione/spegnimenti anomali/eventi Windows/velocità rete **dentro** la tabella "Salute PC" (colonne compatte + popup), non più sezioni separate.
   - `DeviceUptimeAnalyzer::mergeIntoPcDetails()` abbina ogni riga PC (per nome, case-insensitive) ai dati calcolati - usato sia da `UpdateMonthlyMonitoringReport` sia da `BusinessInsightDemoDataBuilder` (stessa classe, un solo punto di merge);
   - `WindowsHostReportRenderer::healthRow()` espone anche `network_speed`/`network_speed_tier` (dato Zabbix già calcolato ma prima scartato) e una `statusDescription()` riscritta con il testo esatto richiesto per punteggio 5/4/3-o-meno (parla solo di disco/RAM/CPU/dati mancanti, mai di sospensioni/inattività/presenza);
   - `ZabbixApiService::formatNetworkSpeed()` distingue davvero 1 Gbps da 100 Mbps (prima sempre forzato in Gbps, illeggibile sotto 1 Gbps);
   - cella "Descrizione stato" compattata (via `.v2-cell-detail-btn`, niente più hover-tooltip) - il popup Assistente Wi-Fire ora allega il `data-insight-detail` di QUALUNQUE cella (`v2-tutorial.blade.php::showInsight()`, prima solo per "Note attive");
   - test: `tests/Feature/WindowsEventsInReportTest.php` riscritto (7) per la tabella unificata.
2. `[x]` **Fatto** (15/09/2026, dentro il passo 1ter) — `network_speed` non più scartato, formattazione Gbps/Mbps corretta (solo per clienti con Zabbix - vedi passo 3).
3. `[ ]` aggiungere lettura velocità/nome scheda di rete a `monitor-local.ps1` per la pipeline nuova (bot non ancora toccato).
4. `[x]` **Fatto** (15/09/2026) — tabella Salute PC filtrabile/ordinabile/ricercabile (richiesto esplicitamente, "il cliente deve capire subito quali PC richiedono attenzione senza leggere tutta la tabella riga per riga"):
   - `App\Support\PcHealthTableSorter`: ordinamento predefinito per priorità tecnica (10 livelli, dal PC "da verificare" ai PC regolari) - un PC finisce nel primo livello che gli si applica, mai contato due volte;
   - toolbar `.no-print` sopra la tabella: riepilogo risultati, ricerca testuale (nome/IP/stato/note/descrizione), 11 filtri rapidi, intestazioni di colonna ordinabili (click = crescente/decrescente) - tutto JS vanilla offline, nessuna libreria/CDN;
   - click sulle celle continua a funzionare identico dopo filtro/ordinamento (righe nascoste/riordinate nel DOM, `data-insight-*` intatti - verificato nel browser);
   - stampa/PDF: `beforeprint`/`afterprint` azzerano filtro/ricerca/ordinamento e ripristinano l'ordine di priorità per la stampa, poi restituiscono lo stato precedente a schermo (stesso principio già usato per i grafici) - verificato nel browser;
   - test: `tests/Unit/PcHealthTableSorterTest.php` (5, algoritmo di priorità) + `tests/Feature/PcHealthTableFilteringTest.php` (4, toolbar/attributi/ordine nel report reale e in preview).

### Prossima Fase D — Layout definitivo tramite preview locale
`[ ]` Processo da seguire per ogni nuova sezione grafica (non una singola attività da chiudere una volta sola):

- lavorare nella preview locale (`/dev/business-insight-preview`, Fase 6);
- usare dati demo (estendere `BusinessInsightDemoScenarios` quando servono nuovi campi, es. per la Fase C);
- far approvare il layout prima di toccare il report reale;
- solo dopo approvazione, portare la stessa modifica sul template reale (`monitoring-reports.print` e partial).

### Prossima Fase E — Bot V2
`[ ]` Da fare, solo dopo stabilizzazione del report (dipende dalla Fase A confermata e, in parte, dalla Fase C):

- CPU model, core/thread, frequenza CPU;
- tipo disco (SSD/NVMe/HDD);
- nome scheda di rete, velocità scheda di rete (vedi Fase C, potrebbe essere anticipata insieme a quella);
- ultimo contatto agente (last contact), stato agente (agent status);
- eventuale `LastBootUpTime` diretto (alternativa/complemento alla derivazione da eventi 6005/6006/6008).

---

## 5. Priorità attuale

Ordine corretto, da rispettare per non disperdere lavoro su funzioni nuove mentre il flusso dati non è confermato stabile:

1. **Stabilizzare ricezione dati / relay / queue / memory** (Fase A — in gran parte già fatta con `0580922`, resta da *verificare* in produzione, non da riscrivere);
2. **Questo documento** (completato con questa attività);
3. **Preview locale per ogni nuovo layout** (Fase D — processo continuo, già disponibile da Fase 6);
4. ~~Toggle attività utenti~~ — già fatto (Fase 5/B), rimosso dalla coda;
5. **Nuovi controlli PC** (Fase C — analisi fatta, implementazione da autorizzare);
6. **Bot V2** (Fase E — dopo la Fase C, dove si sovrappongono);
7. Ulteriori sezioni future (non ancora definite).

`[!]` **Non implementare nuove sezioni del Business Insight se prima il flusso dati (relay/queue/memory, Fase A) non è confermato stabile in produzione** — un layout nuovo sopra dati che arrivano in modo inaffidabile produce solo altro lavoro da rifare.

---

## 6. Come usare questo documento

- Prima di iniziare una nuova fase, controlla qui se è già `[x]` — questa sessione ha già trovato un caso (Fase B) in cui il lavoro era stato richiesto come "prossimo" mentre era già stato fatto poco prima nella stessa conversazione.
- Aggiorna lo stato (`[x]`/`[ ]`/`[!]`) e aggiungi il commit reale non appena una fase è completata — mai lasciare una fase "in corso" senza una nota su cosa manca esattamente.
- Se una fase viene scoperta già fatta da un commit non descritto qui (come `0580922` in questa stessa versione del documento), aggiungi una riga che lo dice esplicitamente invece di ripeterne l'analisi da zero.
