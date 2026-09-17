# WiFire Agent - stato reale del progetto

Ultimo aggiornamento: 3 settembre 2026

## Obiettivo definitivo

Il sistema e composto da due elementi distinti:

- Laravel e il centro di comando: abilita la licenza, registra le macchine, distribuisce la configurazione, riceve i report e conserva lo storico.
- WiFire Agent lavora sulla macchina monitorata: prima chiede l'autorizzazione a Laravel e solo dopo raccoglie e invia i dati.

Ogni cliente puo avere piu macchine. Ogni macchina ha un token proprio, revocabile e mostrato una sola volta al momento della registrazione. Il client non decide autonomamente cliente, licenza o moduli abilitati.

## Architettura implementata

```text
Cliente Laravel
  |- licenza agente e scadenza
  |- macchina Windows A -> token A -> report A
  |- macchina Windows B -> token B -> report B
  `- macchina Linux C   -> token C -> report C

Agente -> verifica token/licenza -> legge configurazione -> raccoglie -> invia report
```

### Backend Laravel

Sono presenti:

- abilitazione e scadenza della licenza agente nella scheda cliente;
- registrazione di piu macchine per cliente;
- token casuale per singola macchina, salvato nel database soltanto come hash SHA-256;
- rigenerazione e revoca del token;
- API protette per licenza, heartbeat, configurazione e report;
- associazione del report ricavata dal token autenticato, senza fidarsi di `customer_id` o `machine_id` inviati dal client;
- stato, ultimo contatto, indirizzo IP, piattaforma e versione agente;
- storico dei report per cliente e macchina;
- pagina del report con riepilogo e payload normalizzato; HTML e PDF definitivi vengono creati solo dal report mensile del gestionale.

Endpoint dell'agente:

```text
POST /api/agent/license-check
POST /api/agent/heartbeat
GET  /api/agent/config
POST /api/agent/report
```

Il vecchio token globale dell'audit Zabbix/OSINT rimane separato e non autentica WiFire Agent.

### Agente Windows

Il runtime Python viene compilato con PyInstaller in un EXE singolo senza console. Il pacchetto incorpora:

- `ADMonitorPro.psm1`, verificato come identico al modulo originale in `C:\Users\Giusy\Desktop\ADMonitorPro`;
- lo script wrapper `monitor.ps1`;
- la logica per licenza, configurazione, retry, log e invio a Laravel.

Dopo una licenza valida, il wrapper PowerShell raccoglie tramite ADMonitorPro:

- computer Active Directory e stato online;
- utenti e password in scadenza;
- spazio disco;
- attivita utenti;
- aggiornamenti Windows disponibili e installati;
- eventi Windows centralizzati e ore rilevate per utente/PC;
- collezioni normalizzate inviate nel payload JSON.

L'installazione copia l'EXE in `C:\Program Files\WifireAgent` e crea l'attivita pianificata `Wifire ADMonitor Agent`, eseguita come `SYSTEM` all'avvio con riavvio automatico.

### Agente Linux

Linux usa lo stesso protocollo di autenticazione e report, ma non esegue PowerShell o ADMonitorPro. Raccoglie nativamente:

- hostname e sistema operativo;
- CPU;
- RAM;
- dischi;
- timestamp.

Il binario viene installato in `/opt/wifire-agent` e avviato da `systemd` con un utente dedicato non privilegiato.

### Zabbix e OSINT

Il bot Audit Centralizzato gia presente rimane un modulo distinto:

- Zabbix e OSINT sono controlli opzionali scelti dal gestionale;
- Zabbix non concede o nega la licenza dell'agente;
- WiFire Agent non dipende da Zabbix per funzionare;
- Laravel rimane sempre la source of truth.

## Sicurezza e limiti reali

La distribuzione ufficiale non contiene file `.py`, `.ps1` o `.psm1` sciolti: sono incorporati nel binario. Questo rende il codice non immediatamente visibile o modificabile, ma nessun EXE installato su un computer amministrato da terzi e matematicamente indecompilabile.

Le protezioni previste sono:

- token diverso per ogni macchina;
- token memorizzato nel backend solo come hash;
- revoca immediata dal gestionale;
- licenza verificata prima di ogni raccolta;
- HTTPS obbligatorio nell'ambiente definitivo;
- firma Authenticode richiesta dall'installer Windows, salvo `-AllowUnsigned` per soli collaudi interni;
- checksum SHA-256 verificato dall'installer Linux;
- nessuna chiave privata, password SMTP o configurazione originale ADMonitorPro inclusa nel bundle;
- nessun motore PDF o copia HTML/PDF locale dentro l'agente.

Nota: l'amministratore locale puo leggere le variabili/configurazioni della macchina. Per questo il token deve avere solo i permessi dell'agente e deve poter essere revocato, non deve mai essere una credenziale amministrativa generale.

## Procedura operativa

### 1. Preparare Laravel

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan config:cache
docker compose exec app php artisan view:cache
```

Nel gestionale:

1. aprire il cliente;
2. abilitare `Agente di monitoraggio` e, se necessario, impostare la scadenza;
3. aprire la scheda `Agenti`;
4. registrare la macchina;
5. copiare subito il token mostrato una sola volta.

### 2. Build e installazione Windows

Per un collaudo interno senza certificato:

```powershell
.\build-agent.ps1
.\install-agent.ps1 `
  -ApiUrl "https://gestionale.example.com/api" `
  -ApiToken "TOKEN_UNIVOCO_DELLA_MACCHINA" `
  -AllowUnsigned
```

Per la distribuzione ufficiale firmare durante il build:

```powershell
.\build-agent.ps1 -CertificateThumbprint "THUMBPRINT_CERTIFICATO"
.\install-agent.ps1 `
  -ApiUrl "https://gestionale.example.com/api" `
  -ApiToken "TOKEN_UNIVOCO_DELLA_MACCHINA"
```

Verifica:

```powershell
Get-ScheduledTask -TaskName "Wifire ADMonitor Agent" | Get-ScheduledTaskInfo
& "C:\Program Files\WifireAgent\WifireAgent.exe" --once
```

### 3. Build e installazione Linux

Il binario Linux deve essere costruito su Linux:

```bash
./build-agent-linux.sh
sudo ./install-agent-linux.sh \
  'https://gestionale.example.com/api' \
  'TOKEN_UNIVOCO_DELLA_MACCHINA'
```

Verifica:

```bash
systemctl status wifire-agent
journalctl -u wifire-agent -n 50
sudo /opt/wifire-agent/WifireAgent --once
```

## Stato verificato

Completato e verificato localmente:

- API Laravel per token/licenza/configurazione/report;
- gestione macchine e report nel gestionale;
- protezione contro lo spoofing di cliente e macchina;
- raccolta Linux separata da PowerShell;
- payload PowerShell con soli dati strutturati;
- suite Laravel: 138 test superati, 404 assertion;
- suite Python: 16 test superati;
- build frontend completato;
- viste Laravel compilate;
- parsing degli script PowerShell completato;
- EXE Windows generato e avvio `--help` verificato con exit code 0.

## Collaudi ancora necessari prima della produzione

- eseguire l'EXE come `SYSTEM` su una macchina realmente collegata al dominio;
- confrontare il primo report mensile del gestionale e i dati JSON con una raccolta manuale;
- verificare i permessi Active Directory e Windows Update richiesti dal task;
- provare revoca, scadenza licenza, perdita rete e ripartenza dopo riavvio;
- build e prova del binario su una distribuzione Linux supportata;
- configurare un dominio HTTPS reale e una CA attendibile;
- firmare l'EXE con un certificato Authenticode aziendale;
- definire conservazione, cancellazione e accesso ai dati raccolti.

Il progetto e quindi implementato e testato a livello di codice, ma diventa pronto per la produzione soltanto dopo questi collaudi nell'ambiente reale.
