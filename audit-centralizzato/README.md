# Audit Centralizzato - Zabbix API + OSINT

Sistema di controllo centralizzato per la VM Debian di gestione, che:

- interroga le **API di Zabbix** (nessun agente extra da installare *per il bot stesso*: usa il proxy/VPN già esistente) per host, problemi attivi e metriche;
- tramite **Windows Event Forwarding** raccoglie sul server del cliente accessi/logout, blocchi/sblocchi, RDP, sospensioni/riprese e spegnimenti dei PC, calcolando ore rilevate per utente e macchina senza scambiare le autenticazioni di rete del DC per ore lavorate;
- dagli stessi agenti può analizzare anche warning, errori ed eventi critici dei registri Windows **System** e **Application**, mostrando nel report PC, registro, livello, ID evento, sorgente, orario e messaggio sintetico; il registro **Security** è escluso per impostazione predefinita perché può contenere dati sensibili;
- esegue **controlli OSINT/perimetrali passivi** direttamente dalla VM (certificati SSL/TLS, DNS/MX/SPF/DKIM/DMARC, reverse DNS + blocklist DNSBL sugli IP pubblici);
- **il bot in sé non installa nulla** sui server o PC dei clienti (usa solo quello che è già lì);
- invia dati strutturati al gestionale, che genera un solo **report HTML modificabile** e l'eventuale PDF soltanto dopo preparazione e approvazione;
- **integrato col gestionale Wi-Fire**: prima di ogni esecuzione chiede a Laravel quali moduli
  (Zabbix / OSINT) sono attivi per ciascun cliente - è la scheda cliente nel gestionale, non un
  file locale, a decidere "chi paga per cosa" - e dopo ogni report registra nel gestionale lo
  storico (quando generato, se l'email è partita, se il gestionale l'ha ricevuto).

> L'integrazione col gestionale Laravel **vive dentro il progetto Laravel stesso** - vedi
> `app/Http/Controllers/Api/AuditReportController.php`, `app/Models/AuditReport.php`,
> il middleware `VerifyAuditToken` e la migrazione `create_audit_reports_table` - non in una
> cartella separata qui dentro.

## Struttura

```
audit-centralizzato/
├── requirements.txt
├── .env.example              # credenziali Zabbix + Laravel (copia in .env)
├── config/
│   └── clients.example.yaml  # elenco clienti/domini/IP (copia in clients.yaml)
├── src/
│   ├── config.py              # caricamento .env + clients.yaml
│   ├── zabbix_client.py       # wrapper API JSON-RPC Zabbix
│   ├── osint_checks.py        # SSL, DNS/SPF/DKIM/DMARC, IP/DNSBL
│   ├── report_builder.py      # normalizzazione dei dati Zabbix
│   ├── main.py                 # orchestratore / CLI
│   └── resources/             # raccolta Windows incorporata nell'EXE
├── configure-wef-collector.ps1
└── configure-wef-client.ps1
```

## Installazione su Debian

```bash
cd /opt
git clone <questo-progetto> audit-centralizzato   # oppure copia la cartella via scp
cd audit-centralizzato
python3 -m venv venv
source venv/bin/activate
pip install -r requirements.txt
```

## Configurazione

1. `cp .env.example .env` e compila `ZABBIX_URL`, `ZABBIX_API_TOKEN` (consigliato: genera un
   token in *Amministrazione > Utenti > Token API* con permessi in sola lettura).
2. Nello stesso `.env`, compila anche `LARAVEL_API_URL` (es. `https://gestionale.tuodominio.it/api`)
   e `LARAVEL_API_TOKEN` - **deve essere identico** a `AUDIT_INGEST_TOKEN` nel `.env` del
   gestionale Laravel. Senza questi due valori il bot funziona comunque, ma ripiega sul
   comportamento "esegui tutto ciò che trovi in clients.yaml" invece di chiedere a Laravel
   cosa ogni cliente ha attivo.
3. `cp config/clients.example.yaml config/clients.yaml` e personalizza clienti, gruppi host
   Zabbix, domini, IP pubblici e `laravel_client_id` (l'id del cliente nel gestionale).
4. Nel gestionale Laravel, apri la scheda di ogni cliente → sezione "Audit centralizzato" e
   attiva i moduli che ha sottoscritto (Diagnostica di rete / OSINT) - è lì che si decide
   davvero cosa viene eseguito, non nel file YAML.

### Registri eventi Windows

Gli errori applicativi/di sistema possono ancora arrivare dagli item Zabbix
`eventlog[...]`. Gli eventi di presenza, invece, arrivano dai singoli PC al Windows
Server/DC tramite WEF e finiscono nel registro `ForwardedEvents`; non vengono letti dal
Security Log del solo DC. Configurazione:

```powershell
.\configure-wef-collector.ps1
# configure-wef-client.ps1 va distribuito ai PC con una GPO di avvio Computer
```

I registri e i livelli inclusi, il numero massimo di eventi e la lunghezza dei messaggi
si configurano in `config/clients.yaml` sotto `options` usando le chiavi
`windows_event_log_names`, `windows_event_log_severities`, `windows_event_log_limit` e
`windows_event_message_max_length`. Senza un lookback esplicito viene coperto lo stesso
mese calendaristico del report. Se un host non ha item `eventlog[...]`, viene saltato
senza interrompere gli altri controlli.

`.env` e `config/clients.yaml` contengono segreti/dati clienti: **non versionarli** (sono già
pensati per stare fuori da git - aggiungi un `.gitignore` se inizializzi un repo).

## Uso

Il bot **non invia l'email da solo**: carica i dati nel gestionale. Laravel mantiene il
report mensile unico, modificabile, e gestisce invio manuale o pianificato dopo
approvazione. Serve soltanto il cron di raccolta del bot.

```bash
# verifica la configurazione senza fare chiamate di rete
python -m src.main --dry-run

# raccoglie i dati e carica una bozza sul gestionale (Zabbix + OSINT)
python -m src.main

# solo un cliente specifico
python -m src.main --only-client "Cliente Esempio SRL"

```

Un cliente senza `laravel_client_id` non ha una destinazione autorizzata: i dati non
vengono salvati né inviati. Il bot non crea anteprime HTML/PDF locali.

## Agente Windows ADMonitorPro

Il pacchetto Windows usa il modulo PowerShell ADMonitorPro originale, incorporato
nell'EXE PyInstaller. Prima di ogni ciclo l'agente verifica la licenza su Laravel;
se la licenza non è attiva non esegue la raccolta e non invia report.

Da una macchina Windows di build, nella cartella `audit-centralizzato`:

```powershell
.\build-agent.ps1
```

Il build produce il file distribuibile:

- `WifireAgentInstaller.exe` - **l'unico file da copiare sul PC del cliente**: ha
  `WifireAgent.exe` incorporato al suo interno, non serve nessun altro file accanto

### Installazione (un solo file, nessun terminale)

Copia **solo `WifireAgentInstaller.exe`** sul PC del cliente e lancialo con un doppio
click: si apre una finestra con l'hostname di quel PC (letto da Windows, utile per essere
sicuri di registrare la macchina giusta nella scheda `Agenti` del cliente), due campi da
compilare (indirizzo del gestionale e token della macchina) e un bottone "Installa" -
nessuna finestra nera del prompt compare mai, in nessun momento, e non c'è nessun secondo
file/script da lanciare. Windows chiederà la solita conferma di sicurezza (UAC, "vuoi
consentire a questo programma di modificare il dispositivo?") perché l'installazione
richiede privilegi da amministratore: è la stessa finestra che compare per qualunque
programma con questi permessi, non un prompt di comandi da usare.

Al click su "Installa", l'eseguibile estrae l'agente dal proprio interno, lo copia in
`Program Files\WifireAgent\`, imposta le variabili d'ambiente di sistema necessarie e
registra l'attività pianificata - stessi identici passaggi di `install-agent.ps1` (sotto),
solo senza PowerShell in mezzo: usa direttamente `schtasks.exe` (parte di Windows in ogni
edizione) e il registro di sistema.

### Installazione da riga di comando (per script/distribuzione automatizzata)

```powershell
.\install-agent.ps1 `
  -ApiUrl "https://gestionale.example/api" `
  -ApiToken "TOKEN_UNIVOCO_DELLA_MACCHINA"
```

Fa esattamente gli stessi passaggi dell'installer grafico - utile solo per chi deve
installare su molte macchine in automatico (es. da uno strumento di deployment aziendale);
per un'installazione singola usa `WifireAgentInstaller.exe` sopra.

Il token si genera nella scheda `Agenti` del cliente e viene mostrato una sola volta.
Non e il token globale usato dal bot Zabbix/OSINT. Per collaudi interni con un EXE non
firmato aggiungere `-AllowUnsigned` (solo da riga di comando: l'installer grafico non fa
un controllo di firma separato - la sua fiducia è nella firma Authenticode dell'intero
`WifireAgentInstaller.exe`, applicata da `build-agent.ps1` con `-CertificateThumbprint`);
la distribuzione ufficiale richiede sempre la firma.

L'installazione crea l'attività pianificata `Wifire ADMonitor Agent`, avviata al boot
come `SYSTEM`, con riavvio automatico in caso di arresto. Per rimuoverla:

```powershell
.\uninstall-agent.ps1
```

I file intermedi della raccolta vengono eliminati al termine del ciclo. L'agente non
contiene più `wkhtmltopdf` e non conserva copie HTML/PDF duplicate sul server cliente.
Il token è protetto con DPAPI e il file di configurazione è leggibile solo da SYSTEM e
Administrators.

## Automazione (cron)

```bash
crontab -e
```

Serve una riga per la raccolta. L'invio è gestito dal container scheduler di Laravel.

```
# Raccolta: ogni lunedì alle 7:00, carica una bozza sul gestionale per ogni cliente
0 7 * * 1 cd /opt/audit-centralizzato && venv/bin/python -m src.main >> /var/log/audit-centralizzato.log 2>&1

```

**Controllo giornaliero, invio mensile**: esegui la raccolta ogni giorno se vuoi dati più
freschi. Il report mensile unico viene aggiornato nel gestionale; preparazione,
approvazione e data di invio restano indipendenti dalla frequenza della raccolta.

Con questo schema, il bot copre automaticamente il mese calendaristico giusto (28, 29 -
anno bisestile -, 30 o 31 giorni, calcolato ogni volta dal calendario reale, nessun numero
fisso da configurare) per gli eventi storici. Non vengono più create copie locali del
documento finale.

Nota: il report mostra comunque la situazione Zabbix **del momento in cui gira** (problemi
ancora attivi in quell'istante), non uno storico di tutti i problemi comparsi e già
risolti durante il mese - solo la tabella "Accensioni e spegnimenti" copre davvero
l'intero periodo, in modo automatico.

## Espandere il sistema

Il progetto è pensato per crescere in modo incrementale:

- **Nuove metriche Zabbix**: usa `ZabbixClient.get_item_last_values(host_id, item_keys)`
  per aggiungere CPU/RAM/disco/uptime nel report (basta estendere `report_builder.py` e il
  template).
- **Nuovi controlli OSINT**: aggiungi funzioni in `osint_checks.py` (es. verifica versione
  software esposta via banner HTTP, controllo scadenza dominio via WHOIS, controllo header
  di sicurezza HTTP come HSTS/CSP, geolocalizzazione IP). Ogni funzione ritorna un
  `dataclass` semplice da passare al template.
- **Storicizzazione**: già presente - ogni report generato viene caricato sul gestionale
  Laravel (bozza in `audit_reports`, esplosa in una checklist `audit_report_items`),
  consultabile e rivedibile dalla scheda del cliente ("Audit & Sicurezza" → "Da rivedere").
  Chi ha il permesso "azione" `audit.edit` può togliere un PC/problema/controllo dal
  prossimo invio prima di approvarlo; un cliente con "Invio automatico" attivo (impostabile
  nella sua scheda) salta la revisione manuale ma applica comunque solo le sezioni scelte
  lì. HTML e PDF definitivi esistono solo nel flusso del gestionale.
- **Più cicli di invio**: usa `--only-client` in cron separati per SLA/frequenze diverse
  per cliente.

## Nota etica/legale

Esegui i controlli OSINT solo su domini e IP di cui il cliente è proprietario e per cui hai
un mandato di monitoraggio contrattuale in essere. Questi controlli sono passivi (letture DNS
e TLS pubbliche), non includono scansioni di porte/vulnerabilità: se in futuro vorrai
aggiungere port scanning o vulnerability scanning, verifica che rientri nel perimetro
autorizzato dal contratto prima di attivarlo.
