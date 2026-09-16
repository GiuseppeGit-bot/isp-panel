# Report sessione — 16/09/2026

> Riepilogo del lavoro di oggi su Business Insight V2, per chi riprende senza aver letto tutta la chat. Ogni voce rimanda ai file toccati e, dove utile, al commit/test che la copre.

---

## 1. Verifiche di partenza (nessuna modifica)

- **Analisi del "Bot Audit Centralizzato"** (`C:\Users\giuse\Desktop\bot\audit-centralizzato`): chiarito che questo bot Python parla **solo** con Zabbix (API JSON-RPC) e fa controlli OSINT (SSL/DNS/DNSBL) — **non** contiene codice WMI/WinRM. La scansione WMI/WinRM del dominio è in `monitor.ps1`, un file PowerShell separato bundlato nel progetto dell'agente Windows, non in questo bot.
- **Audit di sicurezza sui 26 commit** appena scaricati (`fa87ef8..2f11cf7`): nessuna vulnerabilità ad alta confidenza trovata (injection, auth bypass, secrets, RCE, data exposure — tutti esclusi dopo verifica).
- **Code review funzionale sugli stessi 26 commit**: 2 inefficienze trovate e poi corrette nello stesso pomeriggio (vedi §3).

## 2. Bug reali trovati e corretti

### 2.1 Media CPU mensile inaffidabile
- **Causa**: la media CPU veniva da 5 campioni istantanei (`Get-Counter`, 5 secondi) presi ogni poche ore — statisticamente una frazione minuscola (~0,05%) del periodo che dovrebbe rappresentare, facile da distorcere verso il basso su PC tipicamente idle.
- **Fix**: `monitor-local.ps1` ora legge il contatore grezzo di Windows (`Win32_PerfRawData_PerfOS_Processor`) e calcola il delta rispetto al campione salvato al ciclo precedente (`C:\ProgramData\WifireTools\last-cpu-sample.json`) — una sola lettura istantanea che dà la percentuale d'uso **esatta sull'intero intervallo trascorso**, non solo su 5 secondi campionati a caso. Stesso principio usato da Zabbix e dai tool di monitoraggio professionali. Guardia contro i riavvii (i contatori grezzi ripartono da zero).
- Nuovo campo payload `CpuMeasurementMethod` (`delta_since_last_run`/`sampled`/`instant_fallback`) per verificare quale metodo ha prodotto il dato.
- Test: `audit-centralizzato/tests/test-cpu-usage-parsing.ps1` (5 test).

### 2.2 Log "Licenza non attiva" ripetuto ogni minuto
- **Causa**: non un bug del controllo (l'agente lo interroga ogni minuto per design), ma il warning veniva scritto identico ad ogni singolo minuto anche se lo stato non cambiava.
- **Fix**: `agent_runtime.py::_log_license_transition()` — logga solo quando lo stato CAMBIA, persistito in `%ProgramData%\WifireAgent\license-state.json`.
- Test: `test_license_inactive_logs_only_once_per_transition` + `test_license_state_change_is_logged_again`.

### 2.3 Punteggio 1-5 non oggettivo ("le note attive sono una stronzata")
- **Causa**: `WindowsHostReportRenderer::rating()` calcolava il voto solo da disco/RAM/CPU + un -1 fisso per "problemi Zabbix" — nessuno dei dati Fase 3 (spegnimenti anomali, eventi Windows, rete) entrava nel voto, nonostante fossero già colonne della stessa tabella. Un PC con 55 spegnimenti anomali poteva risultare "REGOLARE".
- **Fix**: rimossa la penalità sui problemi Zabbix (restano solo come colonna informativa). Aggiunte al voto: eventi Windows (`critical` → -2, `medium` → -1) e rete sotto 1 Gbps (-1). Il nuovo segnale è iniettato **nel payload condiviso** (`UpdateMonthlyMonitoringReport::withDeviceUptimeSignals()`) prima che sia il testo narrativo sia la tabella strutturata lo leggano, per evitare che i due mostrino un voto diverso per lo stesso PC.
- **Bonus**: risolta anche l'inefficienza della query customer-wide di `deviceUptimeSummaryFor()` che girava fino a 3 volte per la stessa chiamata — ora cachata per (cliente, periodo).
- Test: 3 nuovi/aggiornati in `WindowsHostReportRendererTest.php`.

### 2.4 Segno per i PC "solo monitoraggio di rete"
- Un PC il cui dato viene solo da Zabbix (non raggiunto dall'agente diretto) ora mostra "†" dopo il nome, mai la parola "Zabbix". Legenda automatica sotto la tabella, mostrata solo se serve.
- **Bug trovato e corretto nello stesso intervento**: la prima versione metteva il segno direttamente nel campo `name`, usato anche per abbinare il PC ai suoi eventi avvio/spegnimento (`DeviceUptimeAnalyzer::mergeIntoPcDetails()`) — rompeva quell'abbinamento per ogni PC solo-Zabbix. Corretto separando nome-per-abbinamento (sempre pulito) da nome-visualizzato (con il segno, aggiunto solo a rendering avvenuto).
- Test: `test_marks_a_zabbix_only_pc_but_never_a_pc_reached_directly` + `test_marks_a_zabbix_only_pc_in_health_details_without_altering_the_matching_name`.

### 2.5 "Note attive" ripulita dalle notifiche di aggiornamento software
- Filtro esteso (rinominato `isMonitoringOnlyProblem()` → `isNoiseProblem()`) per riconoscere "update available"/"aggiornamento disponibile"/"obsoleto" per **frase**, non elencando ogni nome di programma (sarebbe sempre incompleto).
- Test: `test_software_update_notices_are_excluded_from_active_notes_and_score`.

### 2.6 Spegnimenti anomali — due correzioni distinte

**a) Riconoscimento di un ciclo automatico regolare** (`DeviceUptimeAnalyzer::isRegularAutomatedCycle()`): se un PC ha spegnimenti a intervalli statisticamente regolari (scarto ≤15% dalla media, almeno 4 eventi), la gravità non risulta mai "critical" — il conteggio resta vero e visibile, ma non allarma per un pattern quasi certamente intenzionale (es. un power-cycle esterno, non correlabile a un resume perché non è mai una vera sospensione).

**b) Correlazione ibernazione riscritta da finestra-di-tempo a sequenza** — questa è la correzione che risolve il caso reale dell'utente:
- **Causa reale**: una GPO fa logout dopo 10 minuti di inattività e **ibernazione** dopo 30. La correlazione esistente (dal caso DESKTOP-3CO4HG5) escludeva un 6008 dal conteggio solo se un resume arrivava entro **5 minuti** — troppo stretto: se l'utente torna al PC il giorno dopo, il resume arriva ben oltre quella finestra, quindi ogni ibernazione veniva contata come guasto vero.
- **Fix**: `DeviceUptimeAnalyzer::findHibernateCorrelatedShutdowns()` correla per **sequenza**, non più per tempo — un 6008 seguito, prima del prossimo spegnimento regolare (6006), da un vero resume (Event ID 1) è un'ibernazione, **indipendentemente da quanto tempo passa nel mezzo** (minuti, ore, giorni). Un avvio (6005) da solo non chiude più la corrispondenza, perché il risveglio da ibernazione può registrare un boot quasi contemporaneo al resume.
- Test: `test_a_hibernation_resumed_hours_later_is_still_recognized` (nuovo, riproduce lo scenario esatto: ibernazione alle 8:30, ripresa il giorno dopo) + i test esistenti sulla correlazione, aggiornati.

**Come si spiega a parole semplici**: Windows non spegne davvero la RAM durante l'ibernazione — prima salva tutto il contenuto della RAM su disco (`hiberfil.sys`), poi si spegne per davvero. Alla riaccensione, controlla da solo se c'è un file di ibernazione da ripristinare: se sì, registra un evento di "ripresa" invece di un avvio normale. Non stiamo indovinando nulla — leggiamo un dato che Windows scrive già da solo apposta per questo.

---

## 3. Verificato, tutto passa

569 → 570 test totali del progetto, tutti verdi ad ogni intervento (nessuna regressione lasciata in sospeso). Comandi usati: `php artisan test --compact` (PHP) e `python -m unittest tests.test_agent_runtime` (Python, dopo `pip install psutil` mancante in locale) + gli script `.ps1` di test dedicati eseguiti direttamente con `powershell -File`.

---

## 4. Aperto — dubbio dell'utente non ancora risolto

**Domanda**: "fa il logout quindi non va in sospensione" — se la GPO a 10 minuti fa solo logout (non blocco schermo) e il PC non arriva mai davvero a ibernare a 30 minuti (es. perché il logout stesso resetta il timer di inattività della sessione, o la policy di ibernazione non è configurata correttamente separatamente dal logout), la correlazione sopra non si applicherebbe: quei 6008 avrebbero allora una causa diversa da verificare.

**Come verificarlo senza indovinare oltre**: serve vedere i log Windows REALI di un PC coinvolto — nello specifico, se prima di ogni 6008 c'è anche un evento "Sospensione" (Event ID 42, già raccolto dal bot come `Type: 'sleep'` ma oggi **non usato** nella correlazione, solo il resume successivo lo è). Se i 6008 non hanno mai un evento 42 associato, l'ipotesi ibernazione andrebbe scartata e servirebbe un'altra spiegazione (Fast Startup, un vero crash, un altro meccanismo automatico non ancora identificato).

**Soluzione proposta, non ancora implementata**: un comando diagnostico (`php artisan machine:events-diagnose {machine}` o simile, stesso principio di `agent:hardware-fields-report` già esistente) che stampa la sequenza grezza di eventi di un PC specifico — tipo/orario di ogni evento, senza nessuna interpretazione/filtro — così il prossimo passo si basa su dati reali invece che su un'altra ipotesi. Da costruire su richiesta.
