# Funzionamento GPO WiFire Agent

Questo documento descrive il metodo corretto per aggiornare l'agente WiFire sui PC già installati usando la GPO, evitando il metodo manuale usato nei test.

## Obiettivo

Aggiornare tutti i PC già installati con il nuovo `WifireAgent.exe`, senza rifare enrollment e senza modificare la configurazione esistente.

La catena corretta resta:

```text
PC con WifireAgent
-> invio report al proxy relay
-> Laravel scarica dal proxy
-> MachineReport viene salvato
-> Business Insight fonde i dati nel report mensile
```

## Cosa abbiamo verificato

Durante il test reale abbiamo usato un PC singolo, copiando l'installer e lanciando:

```text
WifireAgentInstaller.exe --update-only
```

Il test ha confermato che:

- l'exe dell'agente viene aggiornato;
- la Scheduled Task resta `Wifire ADMonitor Agent`;
- lo script resta `monitor-local.ps1`;
- non viene usato `monitor.ps1` come fallback;
- `config.json` resta invariato;
- il token non viene stampato né modificato;
- non viene rifatto enrollment;
- i report continuano a passare da PC -> proxy -> Laravel;
- i nuovi campi hardware/rete arrivano nel payload e vengono fusi nel Business Insight.

Il metodo manuale via task remota è servito solo per testare pochi PC. Non è il metodo da usare per il rollout generale.

## Metodo corretto per tutti i PC

Per tutti i PC va usata la GPO come meccanismo di distribuzione.

La GPO deve eseguire l'installer già presente in SYSVOL, ma sui PC già installati deve usare solo:

```text
--update-only
```

Non deve usare:

```text
--silent
--api-url
--enrollment-token
--api-token
```

Questi parametri servono alla prima installazione/enrollment. Su PC già installati non vanno riusati perché potrebbero creare confusione sulla configurazione.

## File in SYSVOL

Installer live:

```text
\\devivo.lan\SYSVOL\devivo.lan\scripts\WifireAgentInstaller.exe
```

Prima di sostituire l'installer live va sempre mantenuto un backup del vecchio file, ad esempio:

```text
\\devivo.lan\SYSVOL\devivo.lan\scripts\WifireAgentInstaller.backup-YYYYMMDD-HHMMSS.exe
```

Hash atteso dell'installer nuovo testato:

```text
7F4A672CA71297D307E3F4BA4DD656792F971FC99A67221B6A1D07247E6CD3A8
```

## Logica consigliata dello script GPO

Lo script GPO deve:

1. controllare se il PC ha già:
   - `C:\Program Files\WifireAgent\WifireAgent.exe`;
   - `C:\ProgramData\WifireAgent\config.json`;
   - Scheduled Task `Wifire ADMonitor Agent`;
2. se manca `config.json`, non deve fare update-only;
3. copiare l'installer da SYSVOL a:

```text
C:\Windows\Temp\WifireAgentInstaller.exe
```

4. eseguire:

```text
C:\Windows\Temp\WifireAgentInstaller.exe --update-only
```

5. verificare l'exit code;
6. pulire il file temporaneo se l'update è riuscito;
7. lasciare log chiaro dell'esito.

## Cosa fa `--update-only`

`--update-only` è pensato solo per PC già installati.

Il comportamento corretto è:

```text
1. legge la configurazione già presente;
2. non modifica config.json;
3. non modifica token;
4. non chiama enrollment;
5. confronta il vecchio WifireAgent.exe col bundled agent;
6. se è già aggiornato, esce con codice 0;
7. se è vecchio, ferma la task;
8. chiude eventuale WifireAgent.exe rimasto attivo;
9. copia il nuovo exe con retry/backoff;
10. verifica SHA256 post-copia;
11. ricrea la Scheduled Task;
12. usa `monitor-local.ps1` come fallback moderno;
13. esce con codice 0 solo se l'update è reale e verificato.
```

## Rollout consigliato

Non partire direttamente da tutti i PC senza controllo.

Procedura consigliata:

1. abilitare la GPO su un gruppo pilota o OU pilota;
2. verificare 5 PC;
3. controllare:
   - exit code update;
   - task `Wifire ADMonitor Agent`;
   - argomenti `--light --relay --script-name monitor-local.ps1`;
   - `config.json` invariato;
   - report arrivato in Laravel;
   - nuovi campi hardware/rete presenti;
4. estendere la GPO al resto dei PC;
5. monitorare lato Laravel quanti PC inviano report aggiornati.

## Verifiche lato gestionale

Dopo il rollout, lato Laravel si controlla che i report arrivino e che Business Insight li fonda correttamente.

Campi importanti da verificare nei payload/report:

```text
NetworkSpeedLabel
NetworkSpeedBps
CpuModel
DiskTypeLabel
LastBootUpTime
```

Nel report mensile i PC devono entrare in:

```text
pc_status_summary.details
```

e non restare solo in:

```text
source_data.sources
```

## Cosa non fare

Non usare il metodo manuale usato nei test per aggiornare tutti:

```text
admin share + task temporanea remota su ogni PC
```

Quel metodo è utile per prova singola o emergenza, ma non è il rollout corretto.

Non usare sui PC già installati:

```text
--silent
--api-url
--enrollment-token
--api-token
```

Non modificare a mano:

```text
C:\ProgramData\WifireAgent\config.json
```

Non copiare token nei comandi o nei log.

## Rollback

In caso di problema generale:

1. ripristinare in SYSVOL l'installer precedente dal backup;
2. modificare/fermare temporaneamente lo script GPO di update-only;
3. sui PC eventualmente aggiornati, usare il backup locale dell'exe solo se predisposto;
4. verificare che la Scheduled Task resti presente e punti a `monitor-local.ps1`.

Il rollback non deve modificare token o `config.json`.
