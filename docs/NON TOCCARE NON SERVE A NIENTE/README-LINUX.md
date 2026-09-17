# WiFire Agent per Linux

La versione Linux usa lo stesso backend, lo stesso token per macchina e lo stesso formato di report della versione Windows. Non esegue ADMonitorPro: raccoglie metriche Linux native in Python.

## Dati raccolti

- hostname;
- sistema operativo e versione;
- utilizzo CPU;
- RAM totale, usata e disponibile;
- filesystem e spazio disco;
- timestamp della raccolta.

La raccolta parte soltanto quando Laravel conferma che macchina e licenza cliente sono attive.

## Creazione della macchina

Nel gestionale:

1. abilitare `Agente di monitoraggio` sul cliente;
2. aprire la scheda `Agenti`;
3. registrare la macchina Linux;
4. copiare il token mostrato una sola volta.

Il token e specifico della macchina. Non usare `AUDIT_INGEST_TOKEN`, che appartiene al bot Zabbix/OSINT.

## Build

Costruire il binario su una distribuzione Linux compatibile con quella di destinazione:

```bash
cd audit-centralizzato
chmod +x build-agent-linux.sh
./build-agent-linux.sh
```

Output:

```text
dist/WifireAgent
dist/WifireAgent.sha256
```

## Installazione

```bash
chmod +x install-agent-linux.sh
sudo ./install-agent-linux.sh \
  'https://gestionale.example.com/api' \
  'TOKEN_UNIVOCO_DELLA_MACCHINA'
```

E possibile specificare anche identificativo macchina e intervallo locale iniziale:

```bash
sudo ./install-agent-linux.sh \
  'https://gestionale.example.com/api' \
  'TOKEN_UNIVOCO_DELLA_MACCHINA' \
  'server-linux-01' \
  '300'
```

Lo script:

- verifica `dist/WifireAgent.sha256`;
- crea l'utente di sistema `wifire-agent`;
- copia il binario in `/opt/wifire-agent`;
- salva la configurazione in `/etc/wifire-agent/agent.conf` con permessi `600`;
- installa e avvia `wifire-agent.service`.

## Verifica

```bash
systemctl status wifire-agent
journalctl -u wifire-agent -n 50
sudo /opt/wifire-agent/WifireAgent --once
```

Il file di configurazione contiene:

```dotenv
AGENT_API_URL=https://gestionale.example.com/api
AGENT_API_TOKEN=TOKEN_UNIVOCO_DELLA_MACCHINA
AGENT_MACHINE_ID=server-linux-01
AGENT_POLL_INTERVAL_SECONDS=300
```

Il cliente non viene configurato localmente: Laravel lo ricava in modo sicuro dal token autenticato.

## Disinstallazione

```bash
chmod +x uninstall-agent-linux.sh
sudo ./uninstall-agent-linux.sh
```

## Sicurezza

- usare HTTPS con un certificato attendibile;
- non riutilizzare il token su altre macchine;
- revocare dal gestionale una macchina dismessa o compromessa;
- non inserire il token nel pacchetto distribuito;
- il binario non espone sorgenti sciolti, ma non e una protezione assoluta dalla decompilazione;
- l'agente gira come utente non privilegiato e il servizio applica le restrizioni definite in `wifire-agent.service`.

## Problemi comuni

### Il servizio non parte

```bash
systemctl status wifire-agent
journalctl -u wifire-agent -n 100
```

### Risposta 401

Il token non esiste piu, e stato rigenerato oppure appartiene a una macchina revocata. Generare o rigenerare il token nella scheda `Agenti`.

### Risposta 403

La macchina e riconosciuta, ma la licenza agente del cliente e disabilitata o scaduta.

### Nessuna connessione

Verificare DNS, HTTPS, firewall e che `AGENT_API_URL` termini con `/api`.
