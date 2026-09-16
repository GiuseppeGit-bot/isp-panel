{{--
    Assistente contestuale del Business Insight V2 (sprint tutele/tutorial,
    11/09/2026): le spiegazioni funzionano SEMPRE, cliccando un qualsiasi
    elemento con data-insight-key - non serve più attivare nessuna
    "modalità Tutorial" (rimossa: prima un click su un dato non faceva
    nulla finché non si premeva "Attiva Tutorial", richiesto esplicitamente
    di toglierlo). Il pulsante "Tutorial" resta, ma ora apre solo una guida
    generale breve su come leggere il report - non è più un interruttore
    per le spiegazioni sui singoli dati.
--}}
<div class="v2-tutorial-root no-print" data-v2-tutorial>
    <button type="button" class="v2-tutorial-trigger" data-tutorial-open>Tutorial</button>
    <aside class="v2-insight-popover" data-insight-popover hidden role="dialog" aria-live="polite">
        <button type="button" class="v2-insight-close" data-insight-close aria-label="Chiudi spiegazione">×</button>
        <p class="v2-eyebrow">Assistente Wi-Fire</p>
        <h3 data-insight-title></h3>
        <span class="v2-insight-status" data-insight-status></span>
        <p data-insight-message></p>
        <p class="v2-tutorial-action" data-insight-action hidden></p>
        <button type="button" class="v2-insight-goto" data-insight-goto hidden></button>
    </aside>
    <aside class="v2-insight-popover v2-insight-guide" data-guide-popover hidden role="dialog" aria-live="polite">
        <button type="button" class="v2-insight-close" data-guide-close aria-label="Chiudi guida">×</button>
        <p class="v2-eyebrow">Assistente Wi-Fire</p>
        <h3>Come leggere il report</h3>
        <ul class="v2-insight-guide-list">
            <li>Clicca su un qualsiasi numero, cella o grafico per una spiegazione breve.</li>
            <li>I colori indicano lo stato: verde regolare, giallo da verificare, rosso critico.</li>
            <li>Guarda prima il Digital Health Score, poi le aree segnalate in giallo o rosso.</li>
            <li>Ogni spiegazione può avere un pulsante che porta direttamente al dettaglio.</li>
        </ul>
        <p class="v2-tutorial-support">Serve supporto? Contatta Wi-Fire.</p>
    </aside>
</div>
<script>
(function () {
    var root = document.querySelector('[data-v2-tutorial]');
    if (!root) return;
    var popover = root.querySelector('[data-insight-popover]');
    var guidePopover = root.querySelector('[data-guide-popover]');
    var statusLabels = { ok: 'Regolare', warning: 'Da verificare', critical: 'Critico', info: 'Informativo' };

    // Linguaggio semplice, non tecnico (richiesto esplicitamente): niente
    // "produttività"/"presenza"/"controllo dipendente" - solo dati tecnici
    // delle postazioni, con un'azione consigliata quando serve.
    var rules = {
        digital_health_score: { label: 'Digital Health Score', thresholds: function (v) { return v >= 80 ? 'ok' : (v >= 60 ? 'warning' : 'critical'); }, messages: { ok: 'È un indicatore sintetico dello stato digitale rilevato. Più è alto, più i dati disponibili appaiono favorevoli.', warning: 'Il punteggio è buono ma mostra aspetti da controllare.', critical: 'Il punteggio indica criticità rilevanti da verificare.' }, actions: { ok: 'Controllare le aree segnalate in giallo o rosso.', warning: 'Controllare copertura, PC senza dati e anomalie.', critical: 'Richiedere una verifica tecnica Wi-Fire.' } },
        monitoring_coverage: { label: 'Copertura monitoraggio', thresholds: function (v) { return v >= 95 ? 'ok' : (v >= 80 ? 'warning' : 'critical'); }, messages: { ok: 'Indica quanti computer risultano comunicanti nei dati disponibili. La copertura è alta.', warning: 'Indica quanti computer risultano comunicanti nei dati disponibili. Non è ancora completa.', critical: 'Indica quanti computer risultano comunicanti nei dati disponibili. Se è bassa, il report potrebbe non rappresentare tutta l’infrastruttura.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Verificare i PC senza dati.', critical: 'Verificare i PC senza dati prima di inviare il report.' } },
        pc_without_data: { label: 'PC senza dati', thresholds: function (v) { return v > 0 ? 'warning' : 'ok'; }, messages: { ok: 'Nel periodo osservato le postazioni risultano comunicanti nei dati disponibili.', warning: 'Questi computer non risultano comunicanti nel periodo. Potrebbero essere spenti, dismessi o fuori rete.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Verificare accensione e rete prima di inviare il report.' } },
        status_pc: { label: 'Stato PC', thresholds: function (v, severity) { return v >= 5 ? 'ok' : (v === 4 ? 'warning' : (severity === 'nd' ? 'warning' : 'critical')); }, messages: { ok: 'Nei dati disponibili questa postazione risulta regolare.', warning: 'Questa postazione mostra almeno un valore da controllare.', critical: 'Questa postazione presenta elementi tecnici da verificare con priorità.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Verificare la voce evidenziata nella riga.', critical: 'Richiedere una verifica tecnica.' } },
        pc_health: { label: 'Salute PC', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Riassume lo stato tecnico delle postazioni monitorate. Nei dati disponibili questa risulta regolare.', warning: 'Riassume lo stato tecnico delle postazioni monitorate. Questa ha un valore da controllare.', critical: 'Riassume lo stato tecnico delle postazioni monitorate. I PC con valore inferiore a 5 meritano una verifica.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare la cella evidenziata.', critical: 'Controllare le righe gialle o rosse nella tabella.' } },
        {{-- Chiarimento calcolo dati hardware (richiesto esplicitamente,
             11/09/2026): RAM/CPU sono la media REALE delle rilevazioni del
             periodo (fino ad "adesso" se il mese non è ancora finito), il
             Disco resta l'ultima rilevazione - mai la parola "media" vicino
             al disco, mai "mensile" vicino a RAM/CPU se il periodo non
             copre tutto il mese. --}}
        disk_free: { label: 'Disco libero (ultima rilevazione)', thresholds: function (v) { return v > 30 ? 'ok' : (v >= 15 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Lo spazio è adeguato.', warning: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Lo spazio sta diminuendo.', critical: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Se lo spazio è basso, il PC può rallentare o avere problemi con aggiornamenti e programmi.' }, actions: { ok: 'Monitorare il valore nel tempo.', warning: 'Liberare spazio e controllare gli aggiornamenti.', critical: 'Liberare spazio o valutare un disco più grande.' } },
        ram_usage: { label: 'RAM media del periodo', thresholds: function (v) { return v < 75 ? 'ok' : (v <= 90 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. Dai dati disponibili il valore appare regolare.', warning: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. Se il valore è alto, il PC può risultare lento o avere poca memoria disponibile.', critical: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. Il valore è alto: il PC può risultare lento o avere poca memoria disponibile.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare i programmi aperti.', critical: 'Controllare programmi aperti o valutare un aumento di RAM.' } },
        cpu_usage: { label: 'CPU media del periodo', thresholds: function (v) { return v < 60 ? 'ok' : (v <= 85 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra il carico medio del processore nel periodo analizzato. Dai dati disponibili non emergono sforzi anomali.', warning: 'Mostra il carico medio del processore nel periodo analizzato. Valori alti possono indicare programmi pesanti o PC sottodimensionato.', critical: 'Mostra il carico medio del processore nel periodo analizzato. Valori alti possono indicare programmi pesanti o PC sottodimensionato.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Verificare i processi attivi.', critical: 'Verificare i processi attivi o valutare un intervento tecnico.' } },
        inactivity: { label: 'Tempo senza attività rilevata', thresholds: function (v, severity) { return severity === 'critical' || v >= 4 ? 'warning' : 'ok'; }, messages: { ok: 'Indica periodi in cui il PC non ha mostrato segnali d’uso. Dai dati disponibili il valore appare regolare.', warning: 'Indica periodi in cui il PC non ha mostrato segnali d’uso. Non misura la produttività: va letto insieme al contesto reale (assenze, riunioni, lavoro fuori postazione).' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Confrontare il dato con il contesto operativo reale.' } },
        users_with_anomalies: { label: 'Utenti con anomalie', thresholds: function () { return 'warning'; }, messages: { warning: 'Segnala utenti con attività digitale diversa dal solito. Non misura produttività: serve solo a individuare situazioni da verificare.' }, actions: { warning: 'Controllare il dettaglio attività utenti.' } },
        safety_scanner: { label: 'Safety Scanner', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Indica le rilevazioni emerse dai controlli di sicurezza disponibili. Nel periodo non risultano rilevazioni.', critical: 'Indica le rilevazioni emerse dai controlli di sicurezza disponibili. È presente una voce da verificare.' }, actions: { ok: 'Mantenere aggiornamenti e controlli attivi.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        total_hours: { label: 'Ore totali lavorate', thresholds: function () { return 'info'; }, messages: { info: 'Somma delle sessioni rilevate per l’utente nel periodo - un dato tecnico, non una misura di presenza effettiva.' }, actions: { info: 'Leggerla insieme a inattività e qualità delle sessioni.' } },
        daily_average: { label: 'Media giornaliera', thresholds: function () { return 'info'; }, messages: { info: 'Media delle ore rilevate nei giorni validi del periodo.' }, actions: { info: 'Usarla insieme a inattività e qualità delle sessioni.' } },
        quality: { label: 'Qualità sessioni', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Indica se i dati raccolti risultano coerenti. Le sessioni disponibili appaiono complete.', warning: 'Indica se i dati raccolti risultano coerenti. Una parte richiede verifica.', critical: 'Indica se i dati raccolti risultano coerenti. Se la qualità è bassa, l’analisi va letta con cautela.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Confrontare accessi e disconnessioni.', critical: 'Verificare la comunicazione del PC.' } },
        pc_status_chart: { label: 'Stato dei PC', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione sintetica dei PC in stato normale, buono, critico e senza dati.' }, actions: { info: 'Aprire Salute PC per identificare le singole macchine.' } },
        activity_chart: { label: 'Attività Windows', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione delle ore rilevate dalle sessioni Windows.' }, actions: { info: 'Usare il grafico per individuare fasce anomale.' } },
        active_problems: { label: 'Note attive', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Nei dati disponibili non risultano note attive su questa postazione.', warning: 'È presente una voce da controllare su questa postazione.', critical: 'È presente una criticità operativa da verificare su questa postazione.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Aprire la descrizione della macchina.', critical: 'Richiedere una verifica tecnica.' } },
        // Fase 3 "Nuovi controlli PC" (15/09/2026): "medium" (interno,
        // stesso vocabolario di disk_tier/ram_tier/cpu_tier) mappato su
        // 'warning' qui solo per riusare le stesse etichette/testi della
        // Tutorial (statusLabels non ha una voce "medium" a sé).
        windows_events: { label: 'Eventi Windows da verificare', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'medium' ? 'warning' : (severity === 'nd' ? 'info' : 'ok')); }, messages: { ok: 'Questa voce riepiloga eventi tecnici Windows rilevati dalla postazione (spegnimenti anomali, riavvii inattesi). Nel periodo non ne risultano.', warning: 'Questa voce riepiloga eventi tecnici Windows rilevati dalla postazione. La presenza di eventi non indica necessariamente un guasto, ma può evidenziare spegnimenti non corretti o riavvii inattesi da verificare.', critical: 'Questa voce riepiloga eventi tecnici Windows rilevati dalla postazione. Il numero di eventi nel periodo richiede una verifica prioritaria.', info: 'Il dato sugli eventi Windows non è disponibile per questa postazione nel periodo.' }, actions: { ok: 'Nessuna azione necessaria.', warning: 'Controllare alimentazione, aggiornamenti, driver, stabilità del sistema e log Windows locali.', critical: 'Controllare alimentazione, UPS, driver, aggiornamenti e log Windows locali.', info: '' } },
        // Fase 3, correzione tabella Salute PC (15/09/2026, richiesto
        // esplicitamente): ore accensione, spegnimenti anomali e velocità
        // rete diventano colonne proprie della tabella - stesso
        // meccanismo generico/specifico di active_problems e windows_events.
        uptime_hours: { label: 'Ore accensione', thresholds: function (v, severity) { return severity === 'nd' ? 'info' : 'ok'; }, messages: { ok: 'Indica per quante ore la postazione risulta davvero usata (sessione sbloccata) nel periodo analizzato, esclusi sospensione e blocco. È un dato tecnico sul dispositivo e non misura produttività, presenza o prestazione lavorativa.', info: 'Il dato sulle ore di utilizzo non è disponibile per questa postazione nel periodo.' }, actions: { ok: 'Un valore molto alto (vicino alle 24h) o molto basso rispetto all\'atteso può meritare una verifica.', info: '' } },
        abnormal_shutdowns: { label: 'Spegnimenti anomali', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'medium' ? 'warning' : (severity === 'nd' ? 'info' : 'ok')); }, messages: { ok: 'Indica quante volte la postazione risulta spenta o riavviata senza una chiusura regolare di Windows nel periodo.', warning: 'Indica quante volte la postazione risulta spenta o riavviata senza una chiusura regolare di Windows nel periodo - il numero rilevato merita attenzione.', critical: 'Indica quante volte la postazione risulta spenta o riavviata senza una chiusura regolare di Windows nel periodo - il numero rilevato richiede una verifica.', info: 'Il dato sugli spegnimenti anomali non è disponibile per questa postazione nel periodo.' }, actions: { ok: 'Nessuna azione necessaria.', warning: 'Verificare alimentazione, UPS e stabilità del sistema.', critical: 'Verificare alimentazione, UPS, stabilità Windows e log locali.', info: '' } },
        network_speed: { label: 'Velocità rete', thresholds: function (v, severity) { return severity === 'medium' ? 'warning' : (severity === 'nd' ? 'info' : 'ok'); }, messages: { ok: 'Indica la velocità di rete negoziata dalla scheda della postazione.', warning: 'Indica la velocità di rete negoziata dalla scheda della postazione - il valore rilevato è inferiore a 1 Gbps.', info: 'Il dato sulla velocità di rete non è disponibile per questa postazione nel periodo.' }, actions: { ok: 'Nessuna azione necessaria.', warning: 'Controllare cablaggio e porta switch.', info: '' } },
        status_description: { label: 'Descrizione stato', thresholds: function () { return 'info'; }, messages: { info: 'Sintesi della condizione tecnica rilevata dal monitoraggio.' }, actions: { info: 'Usarla per decidere il prossimo controllo.' } },
        recommended_action: { label: 'Prossimo controllo', thresholds: function () { return 'warning'; }, messages: { warning: 'Indicazione operativa per approfondire il dato.' }, actions: { warning: 'Verificare rete e alimentazione.' } },
        last_access: { label: 'Ultimo accesso', thresholds: function () { return 'info'; }, messages: { info: 'Ultimo momento in cui la postazione ha comunicato dati.' }, actions: { info: 'Se è vecchio, controllare alimentazione e rete.' } },
        summary: { label: 'Sintesi', thresholds: function () { return 'info'; }, messages: { info: 'Riassume ciò che merita attenzione nel periodo.' }, actions: { info: 'Usarla come punto di partenza.' } },
        comparison: { label: 'Confronto mensile', thresholds: function () { return 'info'; }, messages: { info: 'Mostra cosa è cambiato rispetto al periodo precedente.' }, actions: { info: 'Concentrarsi sulle variazioni più rilevanti.' } },
        attention: { label: 'Cosa richiede attenzione', thresholds: function () { return 'warning'; }, messages: { warning: 'Elenca gli aspetti tecnici che possono richiedere un controllo.' }, actions: { warning: 'Verificare prima le voci con impatto operativo.' } },
        executive_area: { label: 'Area infrastruttura', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Quest’area risulta regolare nei dati disponibili.', warning: 'Quest’area presenta un aspetto da controllare.', critical: 'Quest’area presenta una criticità da verificare.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Aprire i dettagli collegati.', critical: 'Pianificare una verifica tecnica.' } },
        pc_name: { label: 'Nome PC', thresholds: function () { return 'info'; }, messages: { info: 'Identifica la postazione a cui appartengono i dati.' }, actions: { info: 'Usarlo per collegare il dato alla macchina reale.' } },
        pc_ip: { label: 'IP/DNS', thresholds: function () { return 'info'; }, messages: { info: 'Indirizzo con cui la postazione è stata rilevata.' }, actions: { info: 'Verificarlo se la macchina non è raggiungibile.' } },
        session_day: { label: 'Giorno', thresholds: function () { return 'info'; }, messages: { info: 'Giorno a cui appartengono accessi e sessioni rilevate.' }, actions: { info: 'Confrontarlo con il calendario lavorativo.' } },
        session_access: { label: 'Accesso sessione', thresholds: function () { return 'info'; }, messages: { info: 'Orario di inizio o fine della sessione Windows.' }, actions: { info: 'Confrontarlo con il contesto operativo.' } },
        session_duration: { label: 'Durata sessione', thresholds: function () { return 'info'; }, messages: { info: 'Durata della singola sessione rilevata.' }, actions: { info: 'Un dato tecnico, da leggere insieme al contesto.' } },
        session_pc: { label: 'PC sessione', thresholds: function () { return 'info'; }, messages: { info: 'Macchina dalla quale è stata registrata la sessione.' }, actions: { info: 'Verificare la macchina se il dato non è atteso.' } },
        scan_day: { label: 'Giorno scansione', thresholds: function () { return 'info'; }, messages: { info: 'Data in cui è stato eseguito il controllo.' }, actions: { info: 'Confrontare la frequenza con il piano di sicurezza.' } },
        scan_time: { label: 'Orario scansione', thresholds: function () { return 'info'; }, messages: { info: 'Ora di esecuzione del controllo di sicurezza.' }, actions: { info: 'Verificare solo se la scansione manca.' } },
        scan_result: { label: 'Esito scansione', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Nei dati disponibili non risultano rilevazioni da questo controllo.', critical: 'Il controllo ha prodotto una rilevazione da verificare.' }, actions: { ok: 'Mantenere il calendario dei controlli.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        digital_activity: { label: 'Attività digitale', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Attività tecnica rilevata sulla postazione, coerente con il periodo. Non è una misura diretta della produttività.', warning: 'Attività tecnica rilevata sulla postazione, inferiore o discontinua. Non è una misura diretta della produttività.', critical: 'Attività tecnica rilevata sulla postazione, molto bassa o assente. Non è una misura diretta della produttività: va letta insieme al contesto.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Confrontare con il contesto operativo.', critical: 'Verificare rete e postazioni senza dati.' } },
        presence: { label: 'Presenza utenti', thresholds: function () { return 'info'; }, messages: { info: 'Indica quanto le sessioni rilevate coprono il periodo - un dato tecnico, non una misura di presenza effettiva.' }, actions: { info: 'Leggerla insieme a ore totali e inattività.' } },
        network_health: { label: 'Salute rete', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Quest’area risulta regolare nei dati disponibili.', warning: 'Quest’area presenta un aspetto da controllare.', critical: 'Quest’area presenta una criticità da verificare.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare apparati e raggiungibilità.', critical: 'Richiedere una verifica tecnica.' } },
        interpretation_note: { label: 'Nota sull’interpretazione dei dati', thresholds: function () { return 'info'; }, messages: { info: 'Spiega come vanno letti i dati tecnici di questo report - non sono una misura di produttività o presenza.' }, actions: { info: '' } }
    };
    rules.disk_type = { label: 'Tipo disco', thresholds: function () { return 'info'; }, messages: { info: 'SSD e NVMe usano memoria flash; un HDD usa dischi meccanici e può limitare le prestazioni.' }, actions: { info: 'Valutare il tipo di disco insieme a spazio libero e carico del PC.' } };

    // Testo del pulsante "Vai al dettaglio", per data-insight-key -
    // richiesto esplicitamente per ogni KPI con una destinazione (sezione
    // 4.1): un'etichetta specifica invece di un generico "Vai al dettaglio"
    // ovunque.
    var gotoLabels = {
        digital_health_score: 'Vai ai KPI',
        monitoring_coverage: 'Vai ai PC senza dati',
        pc_without_data: 'Mostra PC senza dati',
        users_with_anomalies: 'Mostra utenti da verificare',
        inactivity: 'Vai al dettaglio attività',
        pc_health: 'Vai alla tabella Salute PC',
        safety_scanner: 'Vai ai controlli sicurezza',
        executive_area: 'Vai al dettaglio'
    };

    function number(raw) { var match = String(raw || '').replace(',', '.').match(/-?\d+(?:\.\d+)?/); return match ? parseFloat(match[0]) : 0; }

    function closeInsight() { popover.hidden = true; document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); }
    function closeGuide() { guidePopover.hidden = true; }
    function closeAll() { closeInsight(); closeGuide(); }

    function highlightTarget(target, filterName) {
        var el = document.querySelector(target);
        if (!el) return;
        // Correzione Business Insight V2 (Step 5/8, 15/09/2026, richiesto
        // esplicitamente): il target può oggi vivere dentro una
        // .v2-modal-section chiusa (dashboard a riquadri) - va aperta
        // prima di scorrere, altrimenti resta invisibile (display:none).
        if (window.v2OpenModalContaining) window.v2OpenModalContaining(el);
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var rowsToHighlight = [el];
        if (filterName) {
            var candidateRows = el.tagName === 'TABLE' ? el.querySelectorAll('tbody tr') : el.querySelectorAll('tr');
            rowsToHighlight = [];
            candidateRows.forEach(function (row) {
                var matches = false;
                if (filterName === 'critical') {
                    matches = row.getAttribute('data-insight-severity') === 'critical' || !!row.querySelector('[data-insight-severity="critical"]');
                } else if (filterName === 'anomalies') {
                    matches = !!row.querySelector('.metric-critical[data-insight-key="quality"]');
                } else if (filterName === 'high-inactivity') {
                    var cell = row.querySelector('[data-insight-key="inactivity"]');
                    matches = !!cell && (cell.classList.contains('metric-critical') || cell.classList.contains('metric-warning'));
                }
                if (matches) rowsToHighlight.push(row);
            });
            if (rowsToHighlight.length === 0) rowsToHighlight = [el];
        }
        rowsToHighlight.forEach(function (row) {
            row.classList.add('v2-highlight-target');
            setTimeout(function () { row.classList.remove('v2-highlight-target'); }, 2000);
        });
    }

    function showInsight(target) {
        closeGuide();
        var rule = rules[target.dataset.insightKey] || { label: target.dataset.insightValue || 'Informazione', thresholds: function () { return 'info'; }, messages: { info: 'Valore informativo del report, utile per leggere il contesto operativo.' }, actions: { info: '' } };
        var severity = rule.thresholds(number(target.dataset.insightValue), target.dataset.insightSeverity);
        var context = target.dataset.insightContext || (target.closest('tr') || {}).dataset?.insightValue || '';
        popover.querySelector('[data-insight-title]').textContent = rule.label + (context && target.dataset.insightKey !== 'status_pc' ? ' · ' + context : '');
        popover.querySelector('[data-insight-status]').textContent = statusLabels[severity] || 'Informativo';
        popover.querySelector('[data-insight-status]').className = 'v2-insight-status v2-insight-status-' + severity;
        var message = rule.messages[severity] || '';
        // Correzione Fase 3 (15/09/2026, richiesto esplicitamente, "il
        // popup non deve ripetere solo il testo della cella"): prima
        // funzionava solo per "active_problems" - generalizzato a
        // qualunque cella porti un data-insight-detail (ore accensione,
        // spegnimenti anomali, eventi Windows, velocità rete, descrizione
        // stato...), col testo SPECIFICO di quella riga/PC già calcolato
        // lato Laravel (numeri, date, possibile causa, azione).
        if (target.dataset.insightDetail) {
            var detailPrefix = target.dataset.insightKey === 'active_problems' ? 'Rilevazioni: ' : '';
            message += '\n\n' + detailPrefix + target.dataset.insightDetail;
        }
        popover.querySelector('[data-insight-message]').textContent = message;
        var actionText = rule.actions[severity];
        var actionEl = popover.querySelector('[data-insight-action]');
        if (actionText) { actionEl.innerHTML = '<strong>Azione:</strong> ' + actionText; actionEl.hidden = false; } else { actionEl.hidden = true; }
        var gotoBtn = popover.querySelector('[data-insight-goto]');
        var insightTarget = target.dataset.insightTarget;
        if (insightTarget) {
            gotoBtn.hidden = false;
            gotoBtn.textContent = gotoLabels[target.dataset.insightKey] || 'Vai al dettaglio';
            gotoBtn.onclick = function () { closeInsight(); highlightTarget(insightTarget, target.dataset.insightFilter); };
        } else {
            gotoBtn.hidden = true;
            gotoBtn.onclick = null;
        }
        popover.hidden = false;
        document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); });
        target.classList.add('v2-tutorial-selected');
        var rect = target.getBoundingClientRect();
        var margin = 12;
        var popoverWidth = popover.offsetWidth || 320;
        var popoverHeight = popover.offsetHeight || 230;
        var left = Math.max(margin, Math.min(rect.left, window.innerWidth - popoverWidth - margin));
        var below = rect.bottom + 10;
        var above = rect.top - popoverHeight - 10;
        var top = below + popoverHeight + margin <= window.innerHeight
            ? below
            : Math.max(margin, above);
        if (top + popoverHeight + margin > window.innerHeight) {
            top = Math.max(margin, window.innerHeight - popoverHeight - margin);
        }
        popover.style.left = left + 'px';
        popover.style.top = top + 'px';
    }

    // Pulsante Tutorial: apre SOLO la guida generale, breve - non è più un
    // interruttore per le spiegazioni sui dati (quelle funzionano sempre).
    document.querySelectorAll('[data-tutorial-open]').forEach(function (button) {
        button.addEventListener('click', function () {
            closeInsight();
            guidePopover.hidden = !guidePopover.hidden;
        });
    });
    root.querySelector('[data-insight-close]').addEventListener('click', closeInsight);
    root.querySelector('[data-guide-close]').addEventListener('click', closeGuide);

    document.addEventListener('click', function (event) {
        if (root.contains(event.target)) return;
        var target = event.target.closest('[data-insight-key]');
        if (!target) { closeAll(); return; }
        showInsight(target);
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') closeAll(); });
}());
</script>
