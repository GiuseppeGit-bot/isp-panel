# Studio preliminare — Bot / Agente Wi-Fire

> Documento di sola analisi. Nessun codice modificato, nessun commit, nessun refactor, nessuna configurazione toccata, nessun campo aggiunto, relay e Business Insight non toccati. Data analisi: 2026-09-15.

---

## 1. Sintesi esecutiva

Il "bot" è in realtà **due eseguibili Windows** generati con PyInstaller a partire da `audit-centralizzato/src/`:

- **`WifireAgent.exe`** — l'agente vero e proprio, installato su ogni PC del cliente. Gira come **Attività Pianificata di Windows** (non come servizio) ogni 1 minuto, in modalità `--light`; solo quando il gestionale lo richiede esegue una scansione completa (`monitor-local.ps1`, o in configurazioni legacy `monitor.ps1`).
- **`WifireAgentInstaller.exe`** — installer grafico (tkinter) che incorpora l'agente, lo estrae, lo configura e registra l'attività pianificata.

L'agente comunica con Laravel in due modi possibili:
1. **Diretto**: `POST /api/agent/*` (license-check, heartbeat, report) autenticato con un token per-macchina.
2. **Tramite relay** (`relay_mode: true`): l'agente parla con un piccolo proxy Python (`wifire-relay-proxy`) installato nella rete del cliente, che mette in coda i report cifrati (RSA-OAEP + AES-256-GCM); Laravel li scarica periodicamente via comando Artisan (`relay:pull-reports`).

Esiste una **doppia pipeline di raccolta dati**: una NUOVA, self-contained, per-PC (`monitor-local.ps1`, nessuna dipendenza da Active Directory) e una LEGACY, per un'unica macchina centrale di dominio (`monitor.ps1` + `ADMonitorPro.psm1`, richiede AD/WMI/WEF). Buona parte dei dati richiesti per la Business Insight V2 (ore accensione, spegnimenti anomali, eventi Windows) **sono già raccolti oggi** dallo script NUOVO tramite `windows_activity.ps1`, ma non tutti sono ancora sfruttati lato Laravel. Altri dati (velocità/nome scheda di rete, modello CPU, tipo disco) **non vengono raccolti affatto** dalla pipeline nuova e richiederebbero una modifica al bot.

---

## 2. Architettura attuale

```
┌─────────────────────────┐
│   PC cliente (Windows)   │
│                          │
│  Scheduled Task ogni 1m  │
│  WifireAgent.exe --light │
│  --relay --script-name   │
│  monitor-local.ps1       │
│                          │
│  run_light_cycle()       │
│   → license-check        │
│   → se run_full_check:   │
│      run_cycle()         │
│      → monitor-local.ps1 │
│      → windows_activity  │
│      → Safety Scanner    │
│        (msert.exe)       │
└──────────┬───────────────┘
           │  (A) diretto, oppure (B) via relay
           │
   (A) diretto (no relay_mode)          (B) relay_mode: true
           │                                     │
           ▼                                     ▼
 POST /api/agent/report              ┌───────────────────────────┐
 (Laravel, token per-macchina)       │ wifire-relay-proxy (VM/    │
           │                         │ servizio nella rete del    │
           │                         │ cliente, Python + SQLite)  │
           │                         │                            │
           │                         │ POST /api/relay/agent/     │
           │                         │ reports → coda cifrata     │
           │                         │ (RSA-OAEP wrap + AES-256-  │
           │                         │ GCM), delivered_at=NULL    │
           │                         └─────────────┬──────────────┘
           │                                       │
           │                          Laravel: comando Artisan
           │                          relay:pull-reports (cron/
           │                          worker, Cache::lock anti-
           │                          overlap), tramite rete
           │                          privata Tailscale, control-
           │                          token separato dal token
           │                          per-macchina
           │                                       │
           ▼                                       ▼
        MachineReportObserver::created()
        → alertOnSecurityScanFindings/Status
        → UpdateMonthlyMonitoringReportJob::dispatch()
          (debounce per cliente, 300s, se coda≠sync)
        → Business Insight mensile (UpdateMonthlyMonitoringReport)
```

Ogni ciclo `relay:pull-reports` chiama anche, in coda, `relay:sync-machines` (via `callSilently()`): invia al relay l'elenco macchine autorizzate, il flag `run_full_check` per ciascuna e la chiave pubblica di cifratura — è così che un "manda ora i dati" dato dal tecnico nel gestionale raggiunge un agente dietro relay, senza aprire porte in ingresso verso la rete del cliente.

---

## 3. Componenti analizzati

| File | Ruolo | Stato |
|---|---|---|
| `audit-centralizzato/src/agent_runtime.py` | Runtime dell'agente: cicli light/full/service, normalizzazione report, invio (diretto o relay), cifratura relay | **Attivo** |
| `audit-centralizzato/src/installer_gui.py` | GUI installer (tkinter): enroll, scrittura config, registrazione Scheduled Task | **Attivo** |
| `audit-centralizzato/src/windows_secrets.py` | Wrapper DPAPI (CryptProtectData) per proteggere il token API su disco | **Attivo** |
| `audit-centralizzato/src/system_metrics.py` | Fallback metriche via psutil per piattaforme non Windows | **Legacy/inutilizzato** (tutti i clienti sono Windows) |
| `audit-centralizzato/src/resources/monitor-local.ps1` | Script di scansione NUOVO, per-PC, self-contained (nessuna dipendenza AD) | **Attivo — default** |
| `audit-centralizzato/src/resources/windows_activity.ps1` | Lettura Event Log (sessioni utente + eventi di sistema), condiviso da monitor-local.ps1 e monitor.ps1 | **Attivo** |
| `audit-centralizzato/src/resources/monitor.ps1` | Script di scansione LEGACY, scansione AD-wide da una macchina centrale | **Legacy** (richiede AD + WEF configurati) |
| `audit-centralizzato/src/resources/ADMonitorPro.psm1` | Modulo PowerShell con le funzioni usate solo da monitor.ps1 (AD, Zabbix, invio email, PDF) | **Legacy** (non letto riga per riga, solo catalogo funzioni) |
| `audit-centralizzato/src/resources/run-safety-scanner.ps1` | Safety Scanner LEGACY via GPO, scrive su SYSVOL | **Legacy** (sostituito da logica inline in monitor-local.ps1) |
| `audit-centralizzato/src/resources/get-idle-seconds.ps1` | Sensore idle-time per Zabbix (UserParameter) | **Legacy/indipendente**, non fa parte della pipeline WifireAgent |
| `audit-centralizzato/configure-wef-client.ps1` | Script GPO di avvio computer: configura Windows Event Forwarding e audit policy | **Legacy**, necessario solo per monitor.ps1/ForwardedEvents |
| `wifire-relay-proxy/relay_proxy.py` | Proxy Python (SQLite) per i clienti in relay_mode | **Attivo** (progetto separato, non hosted da Laravel) |
| `app/Console/Commands/PullRelayReports.php` | Importa i report dal relay verso Laravel | **Attivo** |
| `app/Console/Commands/SyncRelayMachines.php` | Sincronizza verso il relay l'elenco macchine/token/flag `run_full_check` | **Attivo** |
| `app/Http/Controllers/Api/AgentEnrollmentController.php` | Auto-enroll: token di iscrizione cliente → token per-macchina | **Attivo** |
| `app/Http/Controllers/Api/AgentLicenseController.php` | Endpoint diretti: license-check, heartbeat, config, report | **Attivo** |
| `app/Support/RelayEnvelopeCryptor.php` | Decifratura lato Laravel della busta RSA+AES dal relay | **Attivo** |
| `app/Models/Machine.php` (metodi `shouldRunFullCheck`, `requestFullCheck`, `markFullCheckCompleted`, `isAgentUsable`, `issueApiToken`) | Logica di stato macchina/licenza/scansione | **Attivo** |

---

## 4. Installazione e configurazione client

1. Il tecnico distribuisce `WifireAgentInstaller.exe` (o via GPO come startup script per l'auto-enroll di massa).
2. L'installer estrae `WifireAgent.exe` (incorporato via PyInstaller `--add-data`) in `%ProgramData%\WifireAgent\` (o percorso analogo).
3. **Enroll**: l'agente chiama `POST /api/agent/enroll` (via `AgentEnrollmentController`) usando il **token di iscrizione del cliente** (uguale per tutti i PC, distribuito via GPO) + il proprio `hostname` come identificativo macchina. Riceve un **token per-macchina** reale (`issueApiToken()`, hash SHA-256 salvato lato Laravel come `api_token_hash`).
4. Il token per-macchina viene scritto in `%ProgramData%\WifireAgent\config.json`, protetto con **DPAPI machine-bound** (`CryptProtectData` con `CRYPTPROTECT_LOCAL_MACHINE`, tramite `windows_secrets.py`) e l'ACL del file è ristretta a SYSTEM + Administrators via `icacls.exe`.
5. L'installer registra una **Attività Pianificata** "Wifire ADMonitor Agent" (XML custom via `schtasks.exe /Create /XML`): trigger `PT1M` (ogni minuto), `MultipleInstancesPolicy=IgnoreNew` (una sola istanza alla volta), `ExecutionTimeLimit=PT2H`, eseguita come **SYSTEM** con `HighestAvailable`. Comando: `WifireAgent.exe --light --relay --script-name monitor-local.ps1` (il flag `--relay` è presente se il cliente usa relay_mode).
6. Se il cliente usa lo script legacy (`monitor.ps1`), l'installer permette di scegliere tramite radio-button nella GUI; questa modalità richiede anche `configure-wef-client.ps1` distribuito via GPO sulle altre macchine del dominio (per l'Event Forwarding) e la macchina centrale deve avere accesso WMI/CIM a tutto il dominio.

---

## 5. Pipeline dati attuale (passo-passo)

1. Ogni minuto, Scheduled Task lancia `WifireAgent.exe --light`.
2. `run_light_cycle()` chiama `get_license_status()` → `POST /api/agent/license-check` (diretto) o l'equivalente via relay.
3. Laravel risponde con `active`, `run_full_check` (da `Machine::shouldRunFullCheck()`), eventuale `full_check_period_from/to`, `security_scan_interval_hours`.
4. Se `run_full_check` è `false`: il ciclo termina qui (nessun dato raccolto/inviato in questo minuto).
5. Se `run_full_check` è `true` (per intervallo scaduto — default ogni 3h, configurabile per cliente — o per richiesta esplicita "manda ora i dati" dal tecnico): l'agente esegue `run_cycle()`, che lancia lo script PowerShell configurato (`monitor-local.ps1` di norma).
6. `monitor-local.ps1` raccoglie via CIM le metriche locali (`Get-WifireLocalMetrics`), gli eventi/sessioni Windows (`Get-WifireWindowsActivity` da `windows_activity.ps1`), esegue/legge lo stato del Safety Scanner (`Get-WifireLocalSecurityScanStatus`), e restituisce un JSON strutturato.
7. `agent_runtime.py::normalize_report()` incapsula il JSON in un payload standard (`report_type` fisso `"monthly"`, `status`, `summary`, `payload`, `severity` calcolata da `activity_alerts()`, `generated_at`, `hostname`, `platform`, `agent_version`).
8. Invio: `post_report()` (diretto, `POST /api/agent/report`) oppure `post_relay_report()` (cifra con `encrypt_relay_payload()` e invia al relay locale).
9. **Percorso diretto**: Laravel valida (`AgentReportRequest`), crea `MachineReport`, aggiorna stato macchina (`markMachineOnline`), chiama `Machine::markFullCheckCompleted()`.
10. **Percorso relay**: il proxy mette il report cifrato in coda (`relay_reports`, SQLite); Laravel lo scarica con `relay:pull-reports` (lock anti-overlap, retry, gestione fallimenti/quarantena), lo decifra (`RelayEnvelopeCryptor`), esegue la stessa logica di creazione `MachineReport` + `markFullCheckCompleted()`, poi conferma al relay (`acknowledgeOne`) e in coda esegue `relay:sync-machines`.
11. `MachineReportObserver::created()` scatta (dopo commit): controlla allarmi Safety Scanner, dispatcha `UpdateMonthlyMonitoringReportJob` (con debounce per cliente se la coda non è `sync`).
12. Il job ricalcola il Business Insight mensile del cliente rileggendo tutti i `MachineReport` del mese.

---

## 6. Payload raccolto

| Campo | Tipo | Esempio | Origine | File/funzione | Sempre o opzionale | Usato da Business Insight |
|---|---|---|---|---|---|---|
| `hostname` | string | `PC-MARIO` | CIM/env | `agent_runtime.py::normalize_report` | Sempre | Sì (identificazione macchina) |
| `platform` | string | `windows` | costante | `agent_runtime.py` | Sempre | Sì (indiretto) |
| `agent_version` | string | `2.0.0` | costante | `agent_runtime.py` (`AGENT_VERSION`) | Sempre | No (solo diagnostica/metadata) |
| `report_type` | string | `monthly` (fisso) | costante hardcoded | `normalize_report()` | Sempre | No (etichetta statica, nessun significato operativo) |
| `severity` | string | `warning` | calcolata da `activity_alerts()` | `agent_runtime.py` | Sempre | Sì (usata per alert) |
| `payload.data.computers_all` / `remote_metrics` | array | OS, IP, CpuCores, CpuUsedPercent, RAM, Disk % | CIM (`Get-WifireLocalMetrics`) | `monitor-local.ps1` | Sempre | Sì (Salute PC) |
| `payload.data.user_activity.sessions[]` | array | Start/End/Minutes/StartReason/EndReason | Event Log Security (logon/logoff/lock) | `windows_activity.ps1` | Sempre (può essere vuoto) | Parzialmente (ore attività) |
| `payload.data.user_activity.events[]` | array | Time/Computer/Type(boot/shutdown/unexpected_shutdown)/EventId | Event Log (6005/6006/6008 + logon/logoff) | `windows_activity.ps1` | Sempre (può essere vuoto) | **No, non ancora sfruttato lato Business Insight** (dato già presente ma non letto da `UpdateMonthlyMonitoringReport`) |
| `payload.data.user_activity.daily_totals` / `totals.DailyAverageHours` | numero | 6.4 ore | aggregazione in `windows_activity.ps1` | `windows_activity.ps1` | Sempre | Parzialmente |
| `payload.data.security_scan_status` | object | `{result, last_run, threats_found}` | `msert.exe` + marker locale | `Get-WifireLocalSecurityScanStatus` | Sempre | Sì (Safety Scanner) |
| `payload.data.security_scan_alerts` | array | — | mai popolato dalla pipeline nuova | `monitor-local.ps1` | **Sempre vuoto** (`@()`) | No (bug storico, corretto lato Laravel leggendo da `security_scan_status`) |
| `payload.data.windows_updates_available/installed` | array | — | non raccolto dalla pipeline nuova | `monitor-local.ps1` | Sempre vuoto | No |
| `payload.data.password_expiry` | array | — | non raccolto dalla pipeline nuova (solo legacy AD) | `monitor-local.ps1` | Sempre vuoto | No |
| `payload.data.zabbix_hosts` / `zabbix_problems` | array | — | popolato solo se Zabbix è configurato lato Laravel (non dal bot) | n/a | Opzionale | Sì (enrichWithZabbix) |
| Velocità/nome scheda di rete | — | — | **non raccolto** | — | — | Scartato/non disponibile |
| Modello CPU, core/thread distinti, frequenza CPU | — | — | **non raccolto** (solo `CpuCores`/`CpuUsedPercent`) | — | — | Scartato/non disponibile |
| Tipo disco (SSD/HDD/NVMe) | — | — | **non raccolto** (solo spazio totale/libero) | — | — | Scartato/non disponibile |

---

## 7. Safety Scanner

- **Pipeline nuova** (`monitor-local.ps1`): `Get-WifireLocalSecurityScanStatus` lancia `C:\ProgramData\WifireTools\msert.exe /Q` (Microsoft Safety Scanner), auto-limitato a una esecuzione ogni `security_scan_interval_hours` (configurabile per cliente, default gestito da un marker locale `last-scan-status.json`). Il risultato viene scritto **inline** nel payload come `data.security_scan_status` (`result`, `last_run`, eventuali minacce). Il campo `data.security_scan_alerts` **non viene mai popolato** da questa pipeline — è sempre un array vuoto.
- **Differenza status vs alerts**: `security_scan_status` è lo **stato dell'ultima scansione** (anche "pulito"), sempre presente; `security_scan_alerts` era pensato come lista di **minacce rilevate**, ma nella pipeline nuova non viene mai scritto. Il fix già applicato lato Laravel (commit `7f31a31`, "Create a critical alert from security_scan_status.result too") **compensa** questo, generando un allarme critico leggendo direttamente da `security_scan_status.result` quando indica una minaccia — quindi il comportamento visibile è corretto, ma il campo `alerts` resta strutturalmente inutilizzato.
- **Pipeline legacy** (`run-safety-scanner.ps1`, via GPO ogni 90-120 minuti, auto-limitata a 1/giorno tramite marker file): scrive lo stato **sempre** su una share SYSVOL (`safety-scanner-status\{hostname}.json`) e copia il log delle minacce in `safety-scanner-alerts\` **solo se trovate**. Questo meccanismo popola effettivamente un "alerts" separato, ma è indipendente dal payload dell'agente ed è letto (se letto) da `monitor.ps1`, non dalla pipeline nuova.
- **Limiti**: nessuna delle due pipeline invia il log completo della scansione a Laravel — solo un riassunto/stato. Non c'è quarantena/azione automatica sulle minacce, solo segnalazione.

---

## 8. Eventi Windows raccolti

Tutti letti da `windows_activity.ps1::Get-WifireWindowsActivity`, da `LogName='Security'` (pipeline nuova, locale) o `LogName='ForwardedEvents'` (pipeline legacy, richiede Windows Event Forwarding via `configure-wef-client.ps1`):

| Event ID | Significato | Uso nella funzione |
|---|---|---|
| 4624 (LogonType filtrati) | Login riuscito | Inizio sessione (`login`) |
| 4801 | Sblocco workstation | Inizio sessione (`unlock`) |
| 4778 | Riconnessione sessione RDP | Inizio sessione (`rdp_reconnect`) |
| 4625 | Login fallito | Evento singolo (`login_failed`), non genera sessione |
| 4647 | Logout utente | Fine sessione (`logout`) |
| 4634 | Fine sessione (logoff generico) | Fine sessione (`session_end`) |
| 4779 | Disconnessione RDP | Fine sessione (`rdp_disconnect`) |
| 4800 | Blocco workstation | Fine sessione (`lock`) |
| 42 (Power-Troubleshooter) | Ingresso in sospensione | `sleep` |
| 1 (Power-Troubleshooter) | Ripresa da sospensione | `resume` |
| **6005** | **Avvio del sistema (boot)** | Evento singolo `boot` |
| **6006** | **Arresto pulito del sistema (shutdown)** | Evento singolo `shutdown` |
| **6008** | **Arresto anomalo/imprevisto** | Evento singolo `unexpected_shutdown` — è la base per "Spegnimenti anomali rilevati" |

Gli eventi di login/logout vengono anche **accoppiati** in `sessions[]` (Start/End/Minutes/Complete) per calcolare ore di attività; tutti gli eventi (incluso 6005/6006/6008) restano anche disponibili come lista piatta `events[]`, già consumata lato Laravel da `DeviceUptimeAnalyzer` per un uso separato dalla Business Insight mensile completa (introdotto in questa stessa sessione di lavoro, non ancora collegato a `UpdateMonthlyMonitoringReport` per il calcolo mensile ufficiale — da verificare in dettaglio).

**Nota importante**: nella pipeline legacy questi eventi funzionano solo se `configure-wef-client.ps1` ha attivato le audit subcategory (`auditpol.exe`) sul PC di origine — senza quel passaggio GPO, il log Security potrebbe non contenere affatto gli eventi di logon/logoff (i System-log 6005/6006/6008 non richiedono invece audit policy). Nella pipeline nuova (locale, `LogName='Security'`), va verificato se l'audit policy di default di Windows è sufficiente o se serve comunque un'attivazione esplicita — **punto non chiarito da questa sola lettura del codice**.

---

## 9. Relay e ritrasmissione

- **URL**: `services.relay.url` (config Laravel) → `wifire-relay-proxy` installato nella rete del cliente, raggiunto via **rete privata Tailscale** (non esposto pubblicamente).
- **Autenticazione**: due token distinti — uno per-macchina (agente → relay, generato da enroll) e uno "control token" separato (Laravel → relay, per `relay:pull-reports`/`relay:sync-machines`), configurato in `services.relay.control_token`.
- **Cifratura**: busta `{version, wrapped_key, nonce, ciphertext}` — chiave AES-256 casuale che cifra il payload (AES-256-GCM), a sua volta la chiave AES è cifrata con RSA-OAEP (SHA1/MGF1) usando la chiave pubblica del cliente (distribuita via `relay:sync-machines`). Laravel decifra con la chiave privata (`services.relay.private_key_path`, opzionalmente protetta da passphrase) tramite `RelayEnvelopeCryptor`.
- **Retry/timeout**: `SyncRelayMachines` usa `connectTimeout(5)->timeout(20)->retry(3, 500)`; l'intero corpo è avvolto in try/catch per non far crashare `relay:pull-reports` (bug reale corretto l'11/09-14/09/2026, vedi commenti nel codice).
- **Coda lato relay**: tabella SQLite `relay_reports`, nessun filtro per data, nessuna politica di retention/purge esplicita osservata in `handle_control_list_reports` (semplice `WHERE delivered_at IS NULL ORDER BY created_at ASC`).
- **Cache/lock lato Laravel**: `Cache::lock('relay-pull-reports-running', 3600)` protegge da esecuzioni sovrapposte del comando di import (causa di un incidente reale in produzione questa settimana, risolto con `forceRelease()` manuale).
- **Gestione fallimenti**: `RelayImportFailuresReport`/tabella `relay_import_failures` tracciano tentativi falliti ripetuti, con quarantena su disco del payload grezzo oltre una soglia (introdotta in questa sessione, commit `348fae8`).

---

## 10. Dati già disponibili per Business Insight V2

| Dato richiesto | Stato | Note |
|---|---|---|
| Ore medie di accensione PC | **Parzialmente disponibile** | `daily_totals`/`totals.DailyAverageHours` calcolati da `windows_activity.ps1` sulle *sessioni utente* (login/logout), non sull'uptime del sistema (boot→shutdown). Per "ore di accensione" vero e proprio serve incrociare gli eventi 6005/6006, già presenti in `events[]` ma non ancora aggregati in questo modo lato Laravel per il report mensile ufficiale (solo via `DeviceUptimeAnalyzer`, introdotto in sessione ma di portata/uso da confermare). |
| Spegnimenti anomali | **Già disponibile lato dato grezzo, richiede solo modifica Laravel** | Evento 6008 già raccolto in `events[]`; serve solo aggregarlo/mostrarlo nel report mensile ufficiale se non già fatto in `UpdateMonthlyMonitoringReport`. |
| Eventi Windows da verificare | **Già disponibile** | Lista `events[]` completa con Type/EventId/Time già nel payload. |
| Velocità scheda di rete | **Non disponibile — richiede modifica bot** | `Get-WifireLocalMetrics` non raccoglie la velocità del NIC. |
| Nome scheda di rete | **Non disponibile — richiede modifica bot** | Idem, non raccolto. |
| Modello CPU | **Non disponibile — richiede modifica bot** | Solo `CpuCores`/`CpuUsedPercent` raccolti, non il modello (`Win32_Processor.Name`). |
| Core/thread distinti | **Non disponibile — richiede modifica bot** | Solo `CpuCores` (probabilmente core logici totali, da confermare); nessuna distinzione fisici/logici. |
| Frequenza CPU | **Non disponibile — richiede modifica bot** | Non raccolta. |
| Tipo disco SSD/HDD/NVMe | **Non disponibile — richiede modifica bot** | Solo spazio totale/libero (`DiskTotalBytes`/`DiskFreeBytes`), nessun tipo di media. |
| Stato agente | **Già disponibile** | `Machine.status`/`is_online`/`license_valid`, aggiornati ad ogni chiamata license-check/heartbeat/report. |
| Ultimo contatto agente | **Già disponibile** | `Machine.last_seen_at`/`last_heartbeat_at`/`last_report_at`. |
| LastBootUpTime | **Disponibile ma non usata direttamente come campo singolo** | Deducibile dall'ultimo evento `boot` (6005) in `events[]`; non risulta un campo CIM diretto tipo `Win32_OperatingSystem.LastBootUpTime` raccolto esplicitamente in `Get-WifireLocalMetrics` — da verificare puntualmente rileggendo la lista completa dei campi restituiti da quella funzione, che non è stata trascritta per intero in questa analisi. |

---

## 11. Dati mancanti che richiedono modifica bot

- Velocità e nome della scheda di rete (richiede `Get-NetAdapter` o `Win32_NetworkAdapter` in `Get-WifireLocalMetrics`).
- Modello CPU, frequenza, distinzione core fisici/logici (richiede `Win32_Processor` via CIM).
- Tipo disco (SSD/HDD/NVMe) — richiede `Win32_DiskDrive.MediaType` o `MSFT_PhysicalDisk.MediaType` (quest'ultimo più affidabile ma richiede modulo Storage).
- Conferma esplicita di `LastBootUpTime` come campo diretto, se si vuole evitare di dedurlo dagli eventi.
- Aggiornamenti Windows disponibili/installati e scadenza password: i campi esistono già nella struttura payload ma restano sempre vuoti nella pipeline nuova (funzionalità presente solo in `ADMonitorPro.psm1`/legacy) — andrebbero riportate in `monitor-local.ps1` se si vuole averle anche fuori dal contesto AD.

---

## 12. Rischi e punti delicati (cosa non toccare alla cieca)

- **`MultipleInstancesPolicy=IgnoreNew`** nella Scheduled Task: rimuoverlo o alterarlo riaprirebbe il bug storico delle esecuzioni parallele (6 processi contemporanei osservato in produzione).
- **Debounce/lock lato Laravel** (`Cache::lock('relay-pull-reports-running')`, debounce `UpdateMonthlyMonitoringReportJob`): qualunque modifica al ciclo di import o al job deve preservare questi meccanismi, altrimenti si ripresentano i timeout di coda già visti in produzione.
- **`shouldRunFullCheck()`/`markFullCheckCompleted()`**: la logica di "quando far girare la scansione pesante" è delicata — un bug qui può causare sia mancata raccolta dati sia volumi eccessivi di report (come nell'anomalia cliente 83 osservata prima di questa sessione, causa non ancora determinata con certezza).
- **DPAPI machine-bound**: il token dell'agente è cifrato per-macchina; spostare `config.json` su un'altra macchina lo rende illeggibile — non è un bug, è per design.
- **`report_type: "monthly"`**: è una stringa statica, NON riflette la frequenza reale di invio — non usarla per diagnosticare problemi di frequenza.
- **`security_scan_alerts` sempre vuoto** nella pipeline nuova: è comportamento noto/compensato lato Laravel, non un errore da "correggere" nel bot senza prima capire l'impatto sul fix già applicato in `MachineReportObserver`.
- **Pipeline legacy (`monitor.ps1`/`ADMonitorPro.psm1`/WEF)**: ancora in uso da almeno un cliente presumibilmente configurato in modalità dominio — una modifica a `windows_activity.ps1` (condiviso da entrambe le pipeline) impatta anche questi clienti, non solo quelli su `monitor-local.ps1`.
- **Relay**: coda SQLite senza retention esplicita — un volume anomalo di report (come già visto) può accumularsi senza limiti se l'import lato Laravel si blocca di nuovo.

---

## 13. Proposta fasi successive

1. **Usare i dati già presenti lato Laravel**: aggregare/esporre "Spegnimenti anomali rilevati" ed "Eventi Windows da verificare" nel report mensile ufficiale leggendo `events[]` già raccolto (nessuna modifica al bot necessaria). Confermare se `DeviceUptimeAnalyzer` è già collegato a questo flusso o va integrato.
2. **Modificare il bot solo per i campi davvero mancanti**: aggiungere a `Get-WifireLocalMetrics` in `monitor-local.ps1` la raccolta di velocità/nome NIC, modello/frequenza/core CPU, tipo disco — cambio contenuto/minimamente invasivo (stessa funzione, nuovi campi nello stesso JSON), da testare su un PC pilota prima del rollout.
3. **Aggiornare il report Business Insight** per mostrare i nuovi campi una volta disponibili, seguendo la terminologia già concordata (Regolare/Da monitorare/Da verificare/ecc.), senza reintrodurre linguaggio di produttività/presenza.

---

## Chiusura

**Cosa ho letto**: `agent_runtime.py`, `installer_gui.py`, `system_metrics.py`, `windows_secrets.py`, `monitor-local.ps1`, `windows_activity.ps1`, `monitor.ps1` (legacy), `run-safety-scanner.ps1` (legacy), `get-idle-seconds.ps1`, `configure-wef-client.ps1`, catalogo funzioni di `ADMonitorPro.psm1` (non il contenuto integrale), `relay_proxy.py`, `PullRelayReports.php`, `SyncRelayMachines.php`, `AgentEnrollmentController.php`, `AgentLicenseController.php` (completo), `AgentReportRequest.php`, `RelayEnvelopeCryptor.php`, metodi rilevanti di `Machine.php`, routes/api.php.

**Cosa è chiaro**: l'intero percorso dati PC → (relay) → Laravel → Business Insight; il meccanismo `--light`/full-check; la differenza tra le due pipeline (nuova vs legacy); come funziona il Safety Scanner e perché `security_scan_alerts` è vuoto; quali Event ID vengono raccolti e cosa significano; come funziona l'enroll di massa via GPO; la cifratura relay end-to-end.

**Cosa non è chiaro** (richiederebbe ulteriore lettura, non fatta per restare nei limiti di questa analisi):
- Il contenuto completo di `Get-WifireLocalMetrics` (elenco esatto di tutti i campi restituiti, incluso se `LastBootUpTime` è già tra questi) — ho ricostruito la lista dai riferimenti letti in sessioni precedenti, non da una rilettura integrale in questa sessione.
- Se e come esattamente `DeviceUptimeAnalyzer`/`events[]` sono oggi collegati (o no) al calcolo ufficiale mensile in `UpdateMonthlyMonitoringReport::execute()` — necessita di rileggere quel metodo con questo obiettivo specifico.
- Se l'audit policy di default di Windows è sufficiente perché gli eventi Security (4624/4625/ecc.) vengano registrati nella pipeline nuova (locale) senza il passaggio GPO `configure-wef-client.ps1` (che è pensato per la pipeline legacy/ForwardedEvents).
- Il contenuto integrale di `ADMonitorPro.psm1` (letto solo l'elenco delle 25 funzioni, non l'implementazione).
- Il contenuto dei file `.spec` di PyInstaller (non letti).

**File fondamentali** per qualunque intervento futuro sul bot: `agent_runtime.py`, `monitor-local.ps1`, `windows_activity.ps1`, `installer_gui.py`; lato Laravel: `AgentLicenseController.php`, `Machine.php`, `PullRelayReports.php`, `MachineReportObserver.php`, `UpdateMonthlyMonitoringReport.php`.

**Prossimo intervento più sicuro**: Fase 1 della sezione 13 — sfruttare `events[]` (già raccolto, zero rischio per il bot/relay) per "Spegnimenti anomali rilevati" ed "Eventi Windows da verificare" nel report mensile ufficiale, verificando prima con precisione se `UpdateMonthlyMonitoringReport::execute()` già li legge oppure no.
