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
3. `[x]` **Fatto** (arrivato con i 26 commit pull-ati il 16/09/2026, non descritto qui finché non l'ho verificato oggi stesso) — `monitor-local.ps1` legge già scheda di rete + velocità (`Set-WifireNetworkAdapterMetrics`, `NetworkAdapterName`/`NetworkSpeedBps`) e `WindowsHostReportRenderer::hostFromRemoteMetrics()` la mostra nel report (`network_speed` via `NetworkSpeedFormatter`).
4. `[x]` **Fatto** (15/09/2026) — tabella Salute PC filtrabile/ordinabile/ricercabile (richiesto esplicitamente, "il cliente deve capire subito quali PC richiedono attenzione senza leggere tutta la tabella riga per riga"):
   - `App\Support\PcHealthTableSorter`: ordinamento predefinito per priorità tecnica (10 livelli, dal PC "da verificare" ai PC regolari) - un PC finisce nel primo livello che gli si applica, mai contato due volte;
   - toolbar `.no-print` sopra la tabella: riepilogo risultati, ricerca testuale (nome/IP/stato/note/descrizione), 11 filtri rapidi, intestazioni di colonna ordinabili (click = crescente/decrescente) - tutto JS vanilla offline, nessuna libreria/CDN;
   - click sulle celle continua a funzionare identico dopo filtro/ordinamento (righe nascoste/riordinate nel DOM, `data-insight-*` intatti - verificato nel browser);
   - stampa/PDF: `beforeprint`/`afterprint` azzerano filtro/ricerca/ordinamento e ripristinano l'ordine di priorità per la stampa, poi restituiscono lo stato precedente a schermo (stesso principio già usato per i grafici) - verificato nel browser;
   - test: `tests/Unit/PcHealthTableSorterTest.php` (5, algoritmo di priorità) + `tests/Feature/PcHealthTableFilteringTest.php` (4, toolbar/attributi/ordine nel report reale e in preview).

### CPU media mensile inaffidabile — corretto il 15/09/2026 (stesso giorno)
`[x]` Risolto — segnalato dall'utente dopo aver visto medie mensili sotto il 10% (una addirittura al 2%) anche su PC che sapeva essere in uso.

- causa reale: il primo fix del 15/09/2026 (5 campioni Get-Counter da 1 secondo invece dello scatto singolo di `LoadPercentage`) migliorava la precisione del singolo campione ma non risolveva il problema di fondo — 5 secondi di osservazione reale ogni poche ore tra un ciclo e l'altro restano una frazione minuscola (~0,05% su un ciclo di 3 ore) del periodo che dovrebbero rappresentare, ancora facilmente distorcibile verso il basso;
- fix vero: `monitor-local.ps1` ora legge `Win32_PerfRawData_PerfOS_Processor` (contatore grezzo `PercentProcessorTime`, tipo `PERF_100NSEC_TIMER_INV`) e calcola il delta rispetto al campione salvato al ciclo precedente (`C:\ProgramData\WifireTools\last-cpu-sample.json`, stesso pattern già usato per `last-scan-status.json`) — una singola lettura istantanea che however dà la percentuale di uso VERA sull'intero intervallo trascorso tra due cicli, non solo su una manciata di secondi campionati a caso al suo interno. Stesso principio usato dai tool di monitoraggio professionali (incluso l'agente Zabbix);
- guardia contro i riavvii: i contatori grezzi ripartono da zero ad ogni riavvio — se `LastBootUpTime` è più recente del campione salvato, il delta viene scartato (produrrebbe un numero senza senso) e si ricade sul metodo a 5 campioni, poi sullo scatto istantaneo, in cascata;
- nuovo campo `CpuMeasurementMethod` nel payload (`delta_since_last_run` / `sampled` / `instant_fallback`) — permette di verificare per ogni PC quale metodo ha prodotto il dato, invece di doversi fidare alla cieca; non ancora esposto in UI (valutare se farlo in Fase D);
- test: `audit-centralizzato/tests/test-cpu-usage-parsing.ps1` (5, formula pura delta valore/delta tempo — idle, sotto carico, timestamp fermo/all'indietro, clamping).

`[!]` **Da verificare in produzione** (non falsificabile da qui, nessun dato reale disponibile in locale): che le medie mensili risultino effettivamente più alte/plausibili sui PC segnalati dall'utente, una volta che il bot aggiornato ha accumulato almeno due cicli consecutivi (il primo ciclo dopo il deploy usa ancora il fallback a 5 campioni, non avendo un campione precedente salvato).

### Log "Licenza non attiva" ripetuto ogni minuto — corretto il 16/09/2026
`[x]` Risolto — segnalato dall'utente ("ogni minuto nei log compare licenza non attiva").

- **Non era un bug del controllo**: `run_light_cycle()` interroga `/agent/license-check` ad ogni tick del Task Scheduler (ogni minuto, **per design** — è il modo con cui l'agente scopre "è ora della scansione pesante?", vedi `Machine::shouldRunFullCheck()`). Se la licenza è davvero inattiva (`Machine::isAgentUsable()` falso: macchina disabilitata/revocata/senza token, o `Customer::hasActiveAgentLicense()` falso: cliente non attivo, modulo monitoraggio spento, o licenza scaduta), il warning veniva loggato identico **ad ogni singolo minuto**, riempiendo `agent.log` di rumore inutile;
- fix: `_log_license_transition()` in `agent_runtime.py` — logga solo quando lo stato CAMBIA rispetto all'ultimo ciclo (persistito in `%ProgramData%\WifireAgent\license-state.json`, il processo Python riparte da zero ad ogni tick), non più ad ogni controllo;
- **se il problema reale è che la licenza è davvero disattivata** (non solo il rumore nei log), verificare lato gestionale, per la macchina/cliente coinvolti: `Machine.enabled`, `Machine.revoked_at`, `Machine.api_token_hash`, e su `Customer`: `status`, `agent_monitoring_enabled`, `agent_license_expires_at` — nessuno di questi è verificabile da qui (DB locale senza dati reali, solo 1 record di test);
- test: `tests/test_agent_runtime.py::test_license_inactive_logs_only_once_per_transition` + `::test_license_state_change_is_logged_again` (2 nuovi, suite completa 18/18 verde).

### Punteggio 1-5 non oggettivo — corretto il 16/09/2026
`[x]` Risolto — segnalato dall'utente ("le note attive sono una grande stronzata, voglio una valutazione oggettiva come le grandi aziende, non da 0-100 ma da 0 a 5").

- causa reale: `WindowsHostReportRenderer::rating()` calcolava il voto 1-5 usando **solo** disco/RAM/CPU + una penalità fissa di -1 se c'erano "problemi Zabbix" (le "Note attive") — nessuno dei dati della Fase 3 (spegnimenti anomali, eventi Windows, velocità di rete) entrava mai nel voto, nonostante fossero già mostrati come colonne separate nella stessa tabella "Salute PC". Un PC con 55 spegnimenti anomali poteva risultare "REGOLARE";
- fix: la penalità sui problemi Zabbix è stata **rimossa** dal calcolo (restano solo come colonna informativa "Note attive", mai più un fattore del voto — troppo dipendenti dal template/dalla configurazione Zabbix del cliente per essere un segnale oggettivo). Al loro posto: eventi Windows da verificare (severità `critical` → -2, `medium` → -1) e velocità di rete sotto 1 Gbps (-1). Nessuno dei due penalizza un PC per cui il dato manca (mai punire l'assenza di dato, stesso principio già usato per disco/RAM/CPU);
- attenzione architetturale gestita: il punteggio viene mostrato in **due punti diversi** dello stesso report — il testo narrativo generato da `render()` (embeddato nel documento) e la tabella strutturata di `healthDetails()` (dashboard V2) — che condividevano già lo stesso payload ma NON lo stesso calcolo runtime. Per evitare che i due mostrassero un voto diverso per lo stesso PC, il nuovo segnale (`windows_events_severity`) viene iniettato **nel payload stesso**, prima che uno qualunque dei due lo legga (`UpdateMonthlyMonitoringReport::withDeviceUptimeSignals()`, stesso pattern già usato da `withMonthlyHardwareAverages()`) — un solo calcolo, una sola fonte di verità, non due;
- **bonus risolto nello stesso intervento**: la query customer-wide di `deviceUptimeSummaryFor()`/`mergedDeviceEventsPayload()` (trovata a girare fino a 3 volte per la stessa chiamata a `execute()`/`regenerate()` nella code review del 15/09/2026) ora è cachata per (cliente, periodo) — necessario comunque per iniettare il segnale nel payload senza tripliciare ulteriormente il lavoro;
- test: 3 nuovi/aggiornati in `WindowsHostReportRendererTest.php` (eventi Windows critici + rete lenta abbassano il voto; dati mancanti non lo abbassano; un problema Zabbix genuino non lo abbassa più) — suite completa **563/563 verde**.

`[!]` **Non fatto in questo intervento** (fuori scope, restano aperti): abnormal_shutdowns/eventi Windows non sono ancora raccolti per i clienti che usano SOLO Zabbix (oggi il segnale arriva solo dalla pipeline diretta via `monitor-local.ps1`/registro Security locale) — un cliente 100% Zabbix senza agente diretto continua a non avere questo fattore nel voto, non perché escluso apposta ma perché il dato sorgente non esiste per lui.

### Tre richieste sulla tabella "Salute PC" — risolte il 16/09/2026

**1. Segno per i PC "solo monitoraggio di rete"** `[x]`
- Un PC il cui dato viene solo da Zabbix (l'agente diretto non l'ha raggiunto in questo ciclo, o non è mai stato installato) ora mostra un "†" dopo il nome — mai la parola "Zabbix", il cliente non è tecnico. Legenda automatica sotto la tabella (narrativa **e** dashboard V2), mostrata solo se almeno un PC ce l'ha.
- **Attenzione tecnica importante**: il simbolo va **solo nel testo mostrato**, mai nel campo `name` usato internamente per abbinare un PC ai suoi eventi avvio/spegnimento (`DeviceUptimeAnalyzer::mergeIntoPcDetails()`) — un bug reale trovato e corretto nello stesso intervento: la prima versione metteva il segno direttamente nel nome, rompendo quell'abbinamento per **ogni** PC solo-Zabbix (spegnimenti anomali/eventi Windows sparivano per loro). Il nome resta pulito ovunque serva un confronto, il segno si aggiunge solo all'ultimo passo (rendering).
- test: `WindowsHostReportRendererTest::test_marks_a_zabbix_only_pc_but_never_a_pc_reached_directly` + `::test_marks_a_zabbix_only_pc_in_health_details_without_altering_the_matching_name`.

**2. "Note attive" ripulita dalle notifiche di aggiornamento software** `[x]`
- Rinominata `isMonitoringOnlyProblem()` → `isNoiseProblem()`, estesa a riconoscere notifiche tipo "Google Chrome: update available"/"Aggiornamento disponibile"/"Software obsoleto" per FRASE, non per nome di programma (un elenco di nomi sarebbe sempre incompleto). Filtrate sia dalle Note attive mostrate sia dal punteggio.
- test: `WindowsHostReportRendererTest::test_software_update_notices_are_excluded_from_active_notes_and_score`.

**3. Fattore "arresti anomali/conteggio ore" verificato** `[x]`
- **Causa reale del caso "55 spegnimenti anomali"**: la correlazione esistente (spegnimento 6008 + resume da sospensione entro 5 minuti) copre **solo** il caso ibernazione/sospensione pianificata — se il meccanismo che spegne il PC è un vero power-cycle (timer/presa smart), Windows non registra mai un "resume", quindi la correlazione non scattava mai;
- fix: nuovo `DeviceUptimeAnalyzer::isRegularAutomatedCycle()` — riconosce un pattern automatico dalla **regolarità statistica** degli intervalli tra gli spegnimenti (scarto ≤15% dalla media, almeno 4 eventi, media sotto le 6 ore), indipendentemente dalla causa tecnica. Il conteggio resta sempre vero e visibile (`abnormal_shutdowns`), ma la gravità (`shutdown_pattern`/`windows_events.severity`/`abnormal_shutdowns_tier`) non risulta mai "critical" per un pattern riconosciuto come automatico — resta "da monitorare", mai "ok" silenzioso (va comunque confermato che sia intenzionale);
- `PcHealthTableSorter` aggiornato in coerenza: un PC con ciclo regolare non finisce più automaticamente in cima alla tabella;
- "Ore accensione" (conteggio ore) verificato separatamente: viene dalle sessioni utente sbloccate (`summarizeUsage()`), un concetto indipendente dagli spegnimenti anomali — nessun problema trovato in quella parte;
- test: 3 nuovi in `DeviceUptimeAnalyzerTest.php` (ciclo regolare → mai critico; guasti irregolari → restano critici; troppi pochi eventi → mai declassati per prudenza).

`[!]` **Aggiornamento (16/09/2026, stesso giorno) — causa reale confermata dall'utente, diversa dall'ipotesi iniziale**: non è un timer/power-cycle esterno, è una **GPO** che fa logout dopo 10 minuti di inattività e **ibernazione** dopo 30. Il meccanismo di correlazione esisteva già (ibernazione + resume, dal caso DESKTOP-3CO4HG5) ma usava una **finestra fissa di 5 minuti** tra spegnimento e ripresa — troppo stretta per questo caso: se il PC iberna e l'utente torna solo il giorno dopo, il resume arriva ben oltre 5 minuti dopo il 6008, quindi la vecchia correlazione non scattava mai.

**Fix reale** (sostituisce, non si aggiunge al rilevamento "ciclo regolare" sopra, che resta per i casi senza alcun evento di resume): `DeviceUptimeAnalyzer::findHibernateCorrelatedShutdowns()` correla per **sequenza**, non più per finestra di tempo — un 6008 seguito, PRIMA del prossimo spegnimento regolare (6006), da un vero resume (Event ID 1) è un'ibernazione, indipendentemente da quanto tempo passa nel mezzo (minuti, ore, giorni). Un avvio (6005) da solo NON chiude più la corrispondenza: il risveglio da ibernazione può registrare un boot quasi contemporaneo al resume, trattarlo come "sessione nuova" avrebbe rotto esattamente il caso da riconoscere.

- test: `DeviceUptimeAnalyzerTest::test_a_hibernation_resumed_hours_later_is_still_recognized` (nuovo, riproduce esattamente lo scenario GPO 10min/30min con ripresa il giorno dopo) + i 2 test esistenti sulla correlazione aggiornati/confermati.
- `[!]` **Ancora da confermare con dati reali**: il rilevamento "ciclo regolare" (sezione sopra) resta comunque utile per un pattern *diverso* — spegnimenti realmente ripetuti a intervalli fissi SENZA mai un resume nel mezzo (es. un vero power-cycle esterno) — le due correzioni coprono casi complementari, non sovrapposti.

### Prossima Fase D — Layout definitivo tramite preview locale
`[ ]` Processo da seguire per ogni nuova sezione grafica (non una singola attività da chiudere una volta sola):

- lavorare nella preview locale (`/dev/business-insight-preview`, Fase 6);
- usare dati demo (estendere `BusinessInsightDemoScenarios` quando servono nuovi campi, es. per la Fase C);
- far approvare il layout prima di toccare il report reale;
- solo dopo approvazione, portare la stessa modifica sul template reale (`monitoring-reports.print` e partial).

### Prossima Fase E — Bot V2
`[!]` **In gran parte già fatta** (arrivata con i 26 commit del 16/09/2026, verificato oggi stesso leggendo il codice) - resta solo un punto:

1. `[x]` CPU model, core/thread, frequenza CPU — `Set-WifireCpuMetrics` in `monitor-local.ps1`.
2. `[x]` Tipo disco (SSD/NVMe/HDD) — `Set-WifireDiskTypeMetrics`.
3. `[x]` Nome scheda di rete, velocità scheda di rete — `Set-WifireNetworkAdapterMetrics` (vedi Fase C punto 3 sopra).
4. `[ ]` **Ultimo contatto agente (last contact), stato agente (agent status)** — ancora NON fatto: `last_seen`/`agent_status` esistono solo come nomi di chiave in un elenco di campi ammessi (`WindowsHostReportRenderer.php:1433`, `array_intersect_key`), mai valorizzati da nessuna parte. L'unico punto reale ancora aperto di questa fase.
5. `[x]` `LastBootUpTime` diretto — già in `monitor-local.ps1` (`$row.LastBootUpTime`), usato sia per l'uptime sia per la guardia anti-riavvio del delta CPU (vedi §2.1 del report di sessione).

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
