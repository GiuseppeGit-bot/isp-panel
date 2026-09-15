# Struttura del progetto per moduli

> Mappa di riferimento: cosa fa ogni modulo, dove vive nel codice, come sono
> collegati tra loro. Non è un'analisi critica dell'architettura (per quella
> vedi [`STUDIO_ARCHITETTURALE_PIATTAFORMA_WIFIRE.md`](STUDIO_ARCHITETTURALE_PIATTAFORMA_WIFIRE.md)),
> è una fotografia di com'è fatto oggi, utile per orientarsi velocemente senza
> dover rileggere tutta la cronologia chat o l'intero codice.
>
> Fonte principale usata per i confini dei moduli: `app/Support/PermissionCatalog.php`
> — è l'elenco che l'app stessa usa per i permessi (seeder + UI "Gestione
> utenti"), quindi è la definizione di "modulo" più autorevole che esiste nel
> codice, non un'interpretazione esterna.

---

## 0. I quattro pezzi del progetto

Wi-Fire Panel non è un solo eseguibile: sono **quattro pezzi separati** che si
parlano via API/file cifrati. Questo documento descrive soprattutto il primo
(è quello che vive in questo repository); gli altri tre sono riassunti per
contesto.

| Pezzo | Tecnologia | Dove gira | Ruolo |
|---|---|---|---|
| **Gestionale** (questo repo) | Laravel 12, PHP, Blade, Alpine.js, Tailwind | Server web / Docker | Fonte di verità: anagrafica, permessi, report, workflow |
| **Bot Audit Centralizzato** | Python | VM Debian con accesso a Zabbix | Pipeline *legacy*: scansiona PC/apparati via Zabbix/WMI, OSINT sicurezza dominio |
| **Demone sync Danea** | Python | PC dove gira Danea Easyfatt (Windows) | Allinea anagrafica clienti da Danea verso il gestionale |
| **WifireAgent.exe + relay** | EXE Windows + proxy cifrato | Windows Server/DC del cliente + piccola VM relay | Pipeline *attiva*: raccoglie inventario/eventi PC, manda dati cifrati |

Il gestionale è sempre quello che decide "cosa fare per questo cliente" — gli
altri pezzi eseguono e riportano, non decidono.

---

## 1. Moduli applicativi (dentro il gestionale Laravel)

Ogni riga corrisponde a un modulo di `PermissionCatalog::modules()`. Le
azioni tra parentesi sono i permessi reali che un ruolo può avere su quel
modulo (es. `work_orders.assign` ≠ `work_orders.complete` — due persone
diverse possono avere l'uno senza l'altro).

### Clienti (`clients`, `clients_credentials`)
Anagrafica cliente e sedi.
- Controller: `ClientsController`, `Auth/MapController` (mappa clienti).
- Model: `Customer`, `CustomerSite`.
- Observer: `CustomerObserver`, `CustomerSiteObserver` (geolocalizzazione
  automatica di una sede nuova, cartelle cliente create in automatico).
- Le "Credenziali PPPoE/IP" sono un permesso a parte: dati sensibili di
  accesso rete mostrati solo a chi ha `clients_credentials.view`, anche se
  vede già la scheda cliente.

### Cartelle cliente / repository documentale (non un modulo a sé nel
catalogo permessi, ma un sotto-sistema usato da più moduli)
Il "fascicolo aziendale" fisico su disco per ogni cliente.
- Controller: `CustomerFolderController`.
- Support: `CustomerFolderManager` (cartelle, nomi, conflitti, record),
  `CustomerDriveDisk` (astrazione del disco fisico), `FolderPermissionResolver`.
- Model: `CustomerFolderItem`, `CustomerFolderPermission`.
- Comandi: `EnsureCustomerFolders` (crea le cartelle mancanti), `PurgeCustomerFolderTrash`
  (cestino permanente dopo 30 giorni, schedulato giornalmente).
- È qui che finisce il **Business Insight** ufficiale (vedi sezione 3) e ogni
  altro documento cliente.

### Ordini di lavoro (`work_orders`)
- Controller: `WorkOrdersController` (+ `SystemAlertWorkOrderController` per
  trasformare un alert in un ordine di lavoro).
- Model: `WorkOrder`.
- Vista calendario dedicata (`work-orders.calendar`).
- 4 permessi distinti: vedere, assegnare (tecnico/data/sede), spostare stato
  (pianificato/in corso/annullato), completare — volutamente separati perché
  sono decisioni di ruoli diversi (PM vs tecnico).

### Ticket assistenza (`tickets`)
- Controller: `TicketsController`.
- Integrazione esterna: `ZammadApiService` (Zammad è il vero sistema di
  ticketing, questo modulo è un client verso la sua API).
- Comando: `CreateZammadSecretaryContacts` (crea in automatico il contatto
  Zammad di un cliente, nome = ragione sociale).

### Rapporti di intervento (`intervention_reports`)
- Controller: `InterventionReportsController`.
- Model: `InterventionReport`.
- Solo permesso `create` nel catalogo — è un modulo di sola compilazione, non
  ha un flusso di modifica/approvazione separato.

### Apparati / magazzino (`assets`)
- Controller: `AssetsController`.
- Model: `Asset`, `AssetAssignment`, `AssetProfile`.

### Fatturazione — Danea (`danea`)
Sincronizzazione con Danea Easyfatt (gestionale fatturazione esterno).
- Controller: `DaneaController` (vista), `Admin/DaneaDatabaseController`
  (pannello admin), `Api/DaneaSyncController` (endpoint che riceve i dati dal
  demone Python).
- Action: `SyncDaneaCustomers`.
- Model: `DaneaCustomerProfile`, `DaneaCustomerContact`, `DaneaSyncRun`,
  `DaneaSyncCommand`.
- **Area sotto code review attiva** (vedi `DEBUG_GESTIONALE_TOTALE.md`
  sezione 2): 1 race condition già risolta, 5 problemi aperti (gestione
  eccezioni, idempotenza non sfruttata, N+1 query, rollback totale su un
  singolo record malformato, comandi forse morti).

### Network Status (`network_status`)
- Controller: `NetworkStatusController`.

### Diagnostica di rete (`network_diagnostics`)
- Controller: `DiagnosticsController`, `CustomerSiteDiagnosticsController`,
  `CustomerSiteUcmController`.
- Integrazione: `UcmApiService` (centralino telefonico UCM per sede).

### Monitoraggio, sicurezza e report cliente (`monitoring_reports`)
Il modulo più grande del progetto — vedi sezione 3 dedicata.

### Alert cliente (`system_alerts`)
- Model: `SystemAlert`, notifica `SystemAlertNotification`.
- Generati da `MachineObserver`, `MachineReportObserver`, `AuditReportObserver`
  quando cambia uno stato rilevante (macchina offline, minaccia Safety
  Scanner, problema Zabbix).
- `AlertRecipients` decide chi li riceve (permesso `alerts.view`).
- Un alert può diventare un ordine di lavoro con un click
  (`SystemAlertWorkOrderController`).

### Mappa clienti (`customer_map`)
- Controller: `Auth/MapController` (nonostante il namespace `Auth`, non è
  autenticazione — probabilmente un residuo storico di collocazione file).
- Service: `CustomerSiteGeocoder`. Job: `GeocodeCustomerSiteJob`. Comando:
  `GeocodeCustomerSites` (rete di sicurezza giornaliera per le sedi rimaste
  indietro, la geolocalizzazione in tempo reale è già automatica).

### Impostazioni: posizioni sedi / FreeRADIUS (`settings_*`)
- Controller: `Settings/CustomerSitePositionsController`,
  `FreeRadiusSettingsController`.
- Service: `FreeRadiusService`. Model: `FreeRadiusServer`.
- FreeRADIUS è il server di autenticazione PPPoE dei clienti ISP.

### Amministrazione (non nel catalogo permessi utente — riservata a chi
gestisce l'app stessa)
- `Admin/UsersController`, `Admin/RolesController` (i "ruoli" sono azioni
  create componendo i permessi di `PermissionCatalog`),
  `Admin/SystemLogController`, `Admin/ReportMessagesController` (testi/
  formule usati nei report, vedi `ReportTextResolver`/`FormulaManager`/
  `VariableManager`).

### Autenticazione
- `Auth/*` (basato su Laravel Breeze): login, registrazione via invito
  (`AcceptInviteController`), verifica email **a codice** (non link,
  `EmailVerificationCodeController`), reset password.

---

## 2. La pipeline di raccolta dati (agente → relay → gestionale)

Questa è la parte più delicata del sistema in termini di affidabilità — vedi
`DEBUG_GESTIONALE_TOTALE.md` per la storia dei 14 bug di produzione già
risolti su questo flusso.

### Pipeline attiva (quella che conta per ogni sviluppo nuovo)

```
WifireAgent.exe (sul PC/Server del cliente)
  → monitor-local.ps1 (raccolta locale: inventario, eventi Windows, Safety Scanner)
  → relay/proxy cifrato (fuori da questo repo)
  → POST /api/agent/report  →  Api\AgentLicenseController::report()
  → MachineReport (creato)
  → MachineReportObserver::created()
  → UpdateMonthlyMonitoringReportJob (in coda, non sincrono)
  → UpdateMonthlyMonitoringReport::execute()
  → MonitoringReport (il Business Insight, vedi sezione 3)
```

Il gestionale **non riceve mai connessioni dall'esterno** su questa pipeline:
è lui che contatta il relay in uscita. Comandi coinvolti:
- `relay:sync-machines` (`SyncRelayMachines`) — schedulato ogni 5 minuti.
- `relay:pull-reports` (`PullRelayReports`) — **non schedulato**, gira in
  continuo come servizio Docker dedicato (`--loop`), per non lasciare mai un
  report in coda sul relay più di qualche secondo.
- `machines:detect-offline` (`DetectOfflineMachines`) — ogni 15 minuti,
  genera l'alert quando una macchina smette di rispondere.
- `machines:reconcile-orphan-reports` (`ReconcileOrphanMachineReports`) —
  manuale, ripara i report "orfani" lasciati da un bug già risolto.
- `relay:generate-keys` (`GenerateRelayKeys`) — genera la coppia di chiavi
  per il canale cifrato (`RelayEnvelopeCryptor`, `RelayHttpClient`).
- Enrollment: `Api/AgentEnrollmentController`, `Api/AgentLicenseController`.

### Pipeline legacy (coesiste, non toccarla senza motivo esplicito)

```
monitor.ps1 (audit-centralizzato, scansione WMI/WinRM di tutto il dominio)
run-safety-scanner.ps1
  → /api/audit/*  →  Api\AuditReportController
  → AuditReport / AuditReportItem
  → AuditReportObserver
```

Confluisce comunque nello stesso `MonitoringReport` finale tramite
`UpdateMonthlyMonitoringReport` (che sa gestire sorgenti sia `MachineReport`
che `AuditReport`).

---

## 3. Il modulo Business Insight (report mensile) in dettaglio

È il cuore del "Monitoraggio, sicurezza e report cliente" — e il modulo con
più documentazione dedicata (vedi sezione 8). Riassunto architetturale:

**Pattern**: Repository Documentale come Single Source of Truth del
documento HTML finale — il database **non** è più un archivio documentale,
solo indice/workflow/indicatori (`BUSINESS_INSIGHT_V1.1_ARCHITETTURA.md`, i
6 ADR completi sono lì).

```
Sorgenti (MachineReport/AuditReport) → indicatori
        ↓
MonitoringReport (workflow + indice: bozza→preparato→approvato→inviato)
        ↓
BusinessInsightDocumentRenderer (compone: dashboard, sintesi, branding, contenuto tecnico)
        ↓
BusinessInsightArchiver (salva/legge/sostituisce nel Repository)
        ↓
CustomerFolderManager + CustomerDriveDisk
        ↓
Cartella cliente: Report/Business Insight/{anno}/BusinessInsight-{anno}-{mese}.html
```

**Motore Analytics** (`app/Support/Analytics/*`) — pipeline a sezioni
indipendenti e attivabili/disattivabili per cliente
(`AnalyticsSectionConfiguration`, 8 chiavi: `executive_dashboard`,
`executive_summary`, `health_score`, `monthly_comparison`,
`historical_trend`, `security`, `digital_activity`, `presence`):
`BusinessInsightSectionPipeline` orchestra, ogni sezione ha un
`*Provider`/`*Section` dedicato (es. `SecurityAnalyticsProvider` +
`SecuritySection`). `AnalyticsSnapshot` conserva uno storico mensile per
cliente per i confronti/trend.

**Dashboard V2** (screen) — griglia di riquadri cliccabili, ognuno apre una
modal con il contenuto reale (nessuna tabella riscritta, solo racchiusa).
**Regola fissa**: la stampa/PDF resta sempre il report lineare completo con
tutte le sezioni aperte, il CSS `@media print` neutralizza la UI a
riquadri/modal.

**Contenuto tecnico** (dentro le sezioni): `WindowsHostReportRenderer`
produce ancora la tabella "Salute PC" (disco/RAM/CPU/OS) e il resto dei dati
grezzi per-macchina.

**Branding**: `BrandingManager` applica colore identitario del cliente solo
agli elementi "di identità" (mai ai colori di stato ok/medio/critico, che
restano fissi per leggibilità).

**Testi**: `ReportTextResolver` + `ReportMessageDefaults`/
`ReportMessageTemplate` + `FormulaManager`/`VariableManager` compongono i
testi/formule personalizzabili da admin (`Admin/ReportMessagesController`).

**Preview locale demo**: `GET /dev/business-insight-preview` (solo
`APP_ENV=local` o `BUSINESS_INSIGHT_PREVIEW=true` esplicito),
`Dev/BusinessInsightPreviewController` + `BusinessInsightDemoDataBuilder`/
`BusinessInsightDemoScenarios` — scrive in una transazione sempre annullata,
nessuna email, nessuna traccia nel DB reale.

**Invio**: `SendMonitoringReport` Action → il documento archiviato viene
riletto dal Repository, impacchettato in uno ZIP (formato di distribuzione,
mai una seconda fonte), allegato all'email. `SendScheduledMonitoringReports`
comando, schedulato ogni 5 minuti, invia solo i report con autorizzazione
esplicita all'invio automatico.

---

## 4. Integrazioni esterne

| Servizio | A cosa serve | Dove nel codice |
|---|---|---|
| **Zabbix** | Monitoraggio CPU/RAM/disco/rete/uptime PC e apparati clienti | `ZabbixApiService` |
| **Zammad** | Sistema di ticketing assistenza | `ZammadApiService`, `TicketsController` |
| **Danea Easyfatt** | Fatturazione e anagrafica clienti (fonte esterna) | `SyncDaneaCustomers`, modelli `Danea*` |
| **FreeRADIUS** | Autenticazione PPPoE dei clienti ISP | `FreeRadiusService` |
| **UCM** | Centralino telefonico per sede | `UcmApiService` |
| **Relay cifrato** | Canale agente Windows ↔ gestionale, nessuna connessione in ingresso | `RelayEnvelopeCryptor`, `RelayHttpClient` |
| **Postmark / Resend / SES** | Invio email (report, notifiche, inviti) | `config/services.php`, `config/mail.php` |
| **Slack** | Notifiche di sistema | `config/services.php` (`slack.notifications`) |

---

## 5. Automazioni pianificate

Da `routes/console.php` (schedulate) + servizi Docker sempre attivi:

| Comando | Frequenza | Nota |
|---|---|---|
| `customers:geocode-sites` | Giornaliera | Rete di sicurezza, il grosso è già in tempo reale |
| `machines:detect-offline` | Ogni 15 min | Genera alert quando una macchina smette di rispondere |
| `relay:sync-machines` | Ogni 5 min, lock 5 min | Il lock era a 5 min per un bug reale (esecuzioni reali da 4-5 min) |
| `monitoring-reports:send-scheduled` | Ogni 5 min, lock 10 min | Solo report con invio automatico autorizzato esplicitamente |
| `customer-folders:purge-trash --days=30` | Giornaliera | Cestino cartelle cliente |
| `relay:pull-reports --loop` | **Continuo**, servizio Docker dedicato (`relay-poller`) | Non schedulato: deve stare a zero secondi di attesa sul relay |

---

## 6. Modelli dati principali

Raggruppati per area (elenco completo in `app/Models/`):

- **Cliente**: `Customer`, `CustomerSite`, `SiteAssignment`.
- **Documenti/Cartelle**: `CustomerFolderItem`, `CustomerFolderPermission`, `Document`.
- **Monitoraggio**: `Machine`, `MachineReport`, `MachineSecurityScanDay`, `MonitoringReport`, `AuditReport`, `AuditReportItem`.
- **Analytics**: `AnalyticsSnapshot`, `AnalyticsSectionConfiguration`.
- **Danea**: `DaneaCustomerProfile`, `DaneaCustomerContact`, `DaneaSyncRun`, `DaneaSyncCommand`.
- **Rete**: `IpAddress`, `IpAssignment`, `IpBlock`, `IpSubnet`, `FreeRadiusServer`, `UcmExtension`.
- **Operativo**: `WorkOrder`, `InterventionReport`, `SystemAlert`, `Asset`/`AssetAssignment`/`AssetProfile`.
- **Report/Testi**: `CustomerReportTemplate`, `ReportMessageTemplate`, `ProvisioningStatusHistory`.
- **Utenti**: `User` (+ ruoli/permessi via `spatie/laravel-permission`, non un model proprio).

---

## 7. Permessi e ruoli

- Libreria: `spatie/laravel-permission`.
- Fonte unica dei moduli/azioni possibili: `PermissionCatalog::modules()` —
  usata sia dal seeder sia dalla UI "Gestione utenti → Ruoli", i due posti
  non possono andare fuori sincrono per costruzione.
- Un "ruolo" nell'app è semplicemente un nome + un sottoinsieme di permessi
  `{modulo}.{azione}` scelti da questo catalogo.

---

## 8. Dove approfondire (altri documenti in `docs/`)

| Documento | Cosa contiene |
|---|---|
| [`GUIDA_COMPLETA.md`](GUIDA_COMPLETA.md) | Guida operativa: deploy, installazione, come funziona ogni pezzo passo-passo |
| [`BUSINESS_INSIGHT_V1.1_ARCHITETTURA.md`](BUSINESS_INSIGHT_V1.1_ARCHITETTURA.md) | I 6 ADR del Repository Documentale, vincoli architetturali |
| [`business-insight-v2-roadmap.md`](business-insight-v2-roadmap.md) | Stato fase-per-fase del Business Insight V2 (dashboard a riquadri), cosa resta da fare |
| [`Wi-Fire_Business_Insight_-_Roadmap_Completa.md`](Wi-Fire_Business_Insight_-_Roadmap_Completa.md) | Visione di prodotto, più alto livello, precedente alla V2 |
| [`STUDIO_ARCHITETTURALE_PIATTAFORMA_WIFIRE.md`](STUDIO_ARCHITETTURALE_PIATTAFORMA_WIFIRE.md) | Valutazione critica dell'architettura, confronto con progetti open source (Mayan EDMS, Paperless-ngx, GLPI, Snipe-IT) |
| [`DEBUG_GESTIONALE_TOTALE.md`](DEBUG_GESTIONALE_TOTALE.md) | Registro bug di produzione (pipeline relay/coda, Danea) — causa, fix, commit |
| [`PIANO_CARTELLE_CLIENTE.md`](PIANO_CARTELLE_CLIENTE.md) | Piano del repository documentale per cliente |
| [`PIANO_INTEGRAZIONE_VOICE_AI.md`](PIANO_INTEGRAZIONE_VOICE_AI.md) | Piano non ancora implementato per un assistente vocale |
| `UX/` | Materiale di design/interfaccia |

Questo file (`STRUTTURA_MODULI.md`) va aggiornato quando cambiano i confini
di un modulo (nuovo permesso in `PermissionCatalog`, nuovo controller
top-level) — non per ogni singolo bugfix, per quelli restano i documenti
sopra.
