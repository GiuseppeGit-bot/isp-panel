# Novità 16/09/2026 (seconda parte della giornata) — riepilogo e guida al rollout del bot

> Continua da `REPORT_SESSIONE_16-09-2026.md` (prima parte della giornata). Qui: tutto il lavoro successivo su "Salute PC" e come portare i fix del bot sui PC dei clienti.

---

## 1. Novità lato Laravel (server) — già pushate, bastano `git pull` + cache clear

Nessuna richiede una migrazione database né asset frontend nuovi.

1. **Controllo incrociato CPU con Zabbix** — se la media CPU dell'agente è sotto il 25%, confronta con Zabbix per lo stesso PC e mostra il valore più alto.
2. **"Note attive" ripulita ulteriormente** — esclusi anche "Inattività prolungata"/"PC inattivo da oltre X minuti" e i servizi Updater fermi (Google Updater ecc.).
3. **Colonna "Note attive" rimossa** dalla tabella Salute PC (resta solo come dato interno).
4. **Marcatore "†" → "•"** per i PC visti solo da Zabbix, nessuna legenda/messaggio d'allarme.
5. **MAC address esposto** (agente + Zabbix) — usato per verifiche manuali di duplicati, non mostrato nel report.
6. **Confronto PC Zabbix per "Nome visualizzato"**, non più per l'identificativo tecnico `host` — risolve i doppioni quando un host Zabbix ha un nome tecnico vecchio/sbagliato (17 casi reali corretti su De Vivo).
7. **Rigenerazione report asincrona** (`RegenerateMonitoringReportJob`) — il pulsante "Rigenera dai dati più recenti" non blocca più il browser, gira in coda con un banner "in corso" sulla pagina.
8. **"Eventi Windows" separato da "Spegnimenti anomali"** — non condividono più nessun evento. Spegnimenti anomali = solo 6008 (crash veri). Eventi Windows = solo blocchi di sistema/schermo blu (Event 1001, BugCheck) — il "riavvio inatteso" (dedotto, non un vero Event ID) è stato tolto del tutto.
9. **"Non rilevato al momento della scansione"** al posto di "Dato non disponibile"/uno "0" nudo — un conteggio a zero non è la certezza che non sia mai successo nulla.
10. **CPU media solo sulle ore di uso reale** (sessioni sbloccate), non più su tutte le 24 ore.
11. **Algoritmo "ciclo regolare" riscritto due volte**:
    - prima media+deviazione standard → mediana+maggioranza (tollera qualche giorno fuori pattern);
    - poi da "tutto il PC è un blocco unico" a "solo gli eventi che fanno davvero parte del cluster" — un guasto vero isolato nello stesso mese di un ciclo GPO ora resta visibile.
12. **Rilevamento GPO ibernazione CONFERMATO, non solo dedotto** — il bot legge il timeout di ibernazione vero configurato (via `powercfg`) e Laravel lo confronta con la regolarità statistica trovata; se combaciano, il pattern diventa `gpo_hibernate` invece del generico `regular_cycle`.
13. **Velocità rete: solo la scheda fisica**, non più il valore più alto tra tutte le interfacce (comprese VPN/virtuali).
14. **Ogni riquadro del report attivabile/disattivabile singolarmente** (Dettagli tecnici, Attività PC, Safety Scanner, Confronto mensile, Trend storico, Note e disclaimer) dal pannello "Sezioni del report". Confronto mensile/Trend storico si nascondono anche da soli se non c'è abbastanza dato. Griglia centrata quando restano 3 riquadri o meno.
15. **"Periodo effettivo" non mostra più giorni non ancora accaduti** — si ferma a oggi (bozza) o al giorno vero di invio (report già inviato), non sempre a fine mese.

Comando di aggiornamento server:

```bash
cd ~/wifire-isp-panel
git pull
docker compose exec app php artisan config:clear
docker compose exec app php artisan cache:clear
docker compose exec app php artisan view:clear
docker compose restart relay-queue-worker
```

L'ultimo comando (`restart relay-queue-worker`) serve perché oggi è stato aggiunto un nuovo Job (`RegenerateMonitoringReportJob`) — il worker già avviato non vede le classi nuove finché non riparte.

---

## 2. Fatto direttamente su Zabbix (non nel repo, da rifare a mano su altri clienti se serve)

- Nuovo item **"Windows: Real computer name"** (template "Windows by Zabbix agent active") — legge il vero nome del computer via WMI (`Win32_OperatingSystem.CSName`), stessa fonte del bot.
- **18 host Zabbix rinominati** su De Vivo — solo il campo **"Nome visualizzato"** (`name`), mai il campo tecnico **"Nome host"** (`host`): cambiare quest'ultimo rompe la corrispondenza con l'agente Zabbix attivo (verificato per davvero: tutti gli host rinominati sono diventati "non disponibili" finché non ripristinato).

---

## 3. Fix del bot — scritti, NON ancora distribuiti ai PC client

Quattro fix in coda, tutti già commitati:

| # | Cosa | File | Commit |
|---|---|---|---|
| 1 | CPU su intervallo reale (delta), non più uno scatto isolato | `monitor-local.ps1` | `b33295c` |
| 2 | Log licenza solo sui cambi di stato | `agent_runtime.py` | `4d73c9c` |
| 3 | Banner "spegnimenti anomali" esclude i cicli regolari | `agent_runtime.py` | `7cfb248` (parte) |
| 4 | Rilevamento schermo blu (BSOD, Event 1001) | `windows_activity.ps1` | `b5854df` |
| 5 | Timeout ibernazione letto da `powercfg` | `monitor-local.ps1` | `338a206` |

---

## 4. Come aggiornare il bot sui PC client

### 4.1 Build del nuovo installer

Sulla macchina di sviluppo (questa, dove girano già venv Python + `ADMonitorPro.psm1`):

```powershell
cd C:\Users\Giusy\Desktop\wifire-isp-panel\audit-centralizzato
.\build-agent.ps1
```

Produce `dist\WifireAgentInstaller.exe`. Segna l'hash (`Get-FileHash dist\WifireAgentInstaller.exe`) per verificarlo dopo la copia in SYSVOL.

### 4.2 Copia in SYSVOL (dal Domain Controller)

Segui `docs/FUNZIONAMENTO_GPO_WIFIRE_AGENT.md` — in sintesi:

1. Backup del vecchio installer in SYSVOL (`WifireAgentInstaller.backup-YYYYMMDD-HHMMSS.exe`).
2. Copia il nuovo `WifireAgentInstaller.exe` in `\\devivo.lan\SYSVOL\devivo.lan\scripts\` — usa `Copy-Item ... -ToSession $session` lanciato **dal DC**, mai `Invoke-Command` con un percorso SYSVOL dentro (problema del doppio salto Kerberos).
3. Verifica l'hash sul DC combaci con quello del build.

### 4.3 Rollout — pilota prima, poi tutti

1. Testa su **un PC pilota già installato** (mai il DC): `WifireAgentInstaller.exe --update-only`.
2. Verifica: hash dell'exe installato cambiato, Scheduled Task ricreata con `monitor-local.ps1`, `config.json` invariato, nessun token stampato.
3. Solo dopo, estendi la GPO che lancia questo comando a tutti i PC dell'OU.

### 4.4 "Instant task" — non aspettare il ciclo naturale per verificare

Non serve aspettare il prossimo refresh GPO (90-120 minuti di default) o il prossimo giro della Scheduled Task per controllare se l'aggiornamento ha funzionato — si può **forzare l'esecuzione immediata**:

**Forzare subito il refresh della GPO su un PC** (fa scaricare/eseguire lo script di aggiornamento senza aspettare):

```powershell
Invoke-GPUpdate -Computer "NOME-PC" -Force -RandomDelayInMinutes 0
```

**Forzare subito la Scheduled Task del bot** (fa ripartire l'agente con l'exe appena aggiornato, senza aspettare il prossimo minuto/ora pianificato):

```powershell
$session = New-PSSession -ComputerName "NOME-PC"
Invoke-Command -Session $session -ScriptBlock {
    Start-ScheduledTask -TaskName "Wifire ADMonitor Agent"
}
Remove-PSSession $session
```

Utile per verificare un aggiornamento **subito dopo** averlo fatto, invece di aspettare passivamente — esattamente il metodo già usato con successo oggi per confermare l'update su DESKTOP-3CO4HG5.

### 4.5 Dopo il rollout

- Controlla lato Laravel che i nuovi campi arrivino nei report (`CpuMeasurementMethod: delta_since_last_run`, eventi `bsod_crash` se presenti, `HibernateTimeoutMinutes` popolato sui PC con GPO di ibernazione).
- Rigenera un report di prova per vedere gli effetti tutti insieme sui dati reali.
