# Distribuzione WiFire Agent

Ogni installazione richiede un token creato dal gestionale per quella specifica macchina. Non usare `AUDIT_INGEST_TOKEN`: appartiene al bot Zabbix/OSINT ed e un'integrazione separata.

## Preparazione nel gestionale

1. Abilitare la licenza agente nella scheda cliente.
2. Aprire la scheda `Agenti`.
3. Registrare la macchina con un identificativo stabile, normalmente l'hostname.
4. Copiare il token visualizzato una sola volta.

Se il token viene perso, rigenerarlo dalla stessa pagina. Il token precedente smette immediatamente di funzionare.

## Windows

### Build firmato

```powershell
.\build-agent.ps1 -CertificateThumbprint "THUMBPRINT_CERTIFICATO"
```

Per il solo collaudo interno e possibile creare un EXE non firmato con `.\build-agent.ps1`, ma l'installazione richiedera esplicitamente `-AllowUnsigned`.

### Installazione

Aprire PowerShell come amministratore:

```powershell
.\install-agent.ps1 `
  -ApiUrl "https://gestionale.example.com/api" `
  -ApiToken "TOKEN_UNIVOCO_DELLA_MACCHINA"
```

Collaudo interno non firmato:

```powershell
.\install-agent.ps1 `
  -ApiUrl "https://gestionale.example.com/api" `
  -ApiToken "TOKEN_UNIVOCO_DELLA_MACCHINA" `
  -AllowUnsigned
```

L'installer copia l'eseguibile in `C:\Program Files\WifireAgent`, salva la configurazione come variabili di sistema e crea l'attivita `Wifire ADMonitor Agent` eseguita come `SYSTEM` all'avvio.

### Verifica e rimozione

```powershell
Get-ScheduledTask -TaskName "Wifire ADMonitor Agent" | Get-ScheduledTaskInfo
& "C:\Program Files\WifireAgent\WifireAgent.exe" --once
.\uninstall-agent.ps1
```

## Linux

### Build

Eseguire su una macchina Linux compatibile con quelle di destinazione:

```bash
chmod +x build-agent-linux.sh
./build-agent-linux.sh
```

Il build produce `dist/WifireAgent` e `dist/WifireAgent.sha256`.

### Installazione

```bash
sudo ./install-agent-linux.sh \
  'https://gestionale.example.com/api' \
  'TOKEN_UNIVOCO_DELLA_MACCHINA'
```

Parametri facoltativi successivi: identificativo macchina e intervallo locale iniziale.

```bash
sudo ./install-agent-linux.sh \
  'https://gestionale.example.com/api' \
  'TOKEN_UNIVOCO_DELLA_MACCHINA' \
  'server-linux-01' \
  '300'
```

L'installer verifica il checksum, crea l'utente non privilegiato `wifire-agent`, installa il binario in `/opt/wifire-agent` e abilita `wifire-agent.service`.

### Verifica e rimozione

```bash
systemctl status wifire-agent
journalctl -u wifire-agent -n 50
sudo /opt/wifire-agent/WifireAgent --once
sudo ./uninstall-agent-linux.sh
```

## Regole di sicurezza

- Usare HTTPS con certificato valido.
- Non riutilizzare token fra macchine.
- Non inserire token nei pacchetti ZIP/TAR distribuiti.
- Consegnare il token con un canale separato e sicuro.
- Revocare dal gestionale macchine dismesse o compromesse.
- Firmare l'EXE Windows per la distribuzione ufficiale.
- Il binario riduce l'esposizione del sorgente ma non equivale a cifratura o protezione assoluta dalla decompilazione.

## Collaudo minimo

1. La macchina compare online nel gestionale.
2. Il primo report appartiene al cliente e alla macchina corretti.
3. Windows produce collezioni ADMonitorPro e attività WEF; Linux produce metriche native. HTML/PDF vengono creati solo nel gestionale.
4. Revocando la macchina, il ciclo successivo viene rifiutato.
5. Disabilitando o facendo scadere la licenza cliente, nessuna nuova raccolta viene avviata.
6. Dopo un riavvio, task Windows o servizio Linux ripartono automaticamente.
