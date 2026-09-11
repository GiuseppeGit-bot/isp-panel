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
    var statusLabels = { ok: 'OK', warning: 'Da verificare', critical: 'Critico', info: 'Informativo' };

    // Linguaggio semplice, non tecnico (richiesto esplicitamente): niente
    // "produttività"/"presenza"/"controllo dipendente" - solo dati tecnici
    // delle postazioni, con un'azione consigliata quando serve.
    var rules = {
        digital_health_score: { label: 'Digital Health Score', thresholds: function (v) { return v >= 80 ? 'ok' : (v >= 60 ? 'warning' : 'critical'); }, messages: { ok: 'È il voto generale dello stato digitale dell’azienda. Più è alto, più i sistemi risultano sotto controllo.', warning: 'Il punteggio è buono ma mostra aspetti da controllare.', critical: 'Il punteggio indica criticità rilevanti da verificare.' }, actions: { ok: 'Controllare solo le aree segnalate in giallo o rosso.', warning: 'Controllare copertura, PC senza dati e anomalie.', critical: 'Richiedere una verifica tecnica Wi-Fire.' } },
        monitoring_coverage: { label: 'Copertura monitoraggio', thresholds: function (v) { return v >= 95 ? 'ok' : (v >= 80 ? 'warning' : 'critical'); }, messages: { ok: 'Indica quanti computer stanno inviando dati corretti. La copertura è alta.', warning: 'Indica quanti computer stanno inviando dati corretti. Non è ancora completa.', critical: 'Indica quanti computer stanno inviando dati corretti. Se è bassa, il report potrebbe non vedere tutta l’infrastruttura.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Verificare i PC senza dati.', critical: 'Verificare i PC senza dati prima di inviare il report.' } },
        pc_without_data: { label: 'PC senza dati', thresholds: function (v) { return v > 0 ? 'warning' : 'ok'; }, messages: { ok: 'Tutte le postazioni hanno inviato informazioni utili nel periodo.', warning: 'Questi computer non hanno inviato informazioni utili nel periodo. Potrebbero essere spenti, dismessi, fuori rete o con l’agente fermo.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Verificare accensione, rete e agente prima di inviare il report.' } },
        status_pc: { label: 'Stato PC', thresholds: function (v, severity) { return v >= 5 ? 'ok' : (v === 4 ? 'warning' : (severity === 'nd' ? 'warning' : 'critical')); }, messages: { ok: 'Questa postazione non presenta criticità operative.', warning: 'Questa postazione funziona, ma mostra almeno un valore da controllare.', critical: 'Questa postazione presenta criticità operative.' }, actions: { ok: 'Nessun intervento immediato.', warning: 'Verificare la voce evidenziata nella riga.', critical: 'Richiedere una verifica tecnica.' } },
        pc_health: { label: 'Salute PC', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Riassume lo stato tecnico delle postazioni monitorate. Questa è regolare.', warning: 'Riassume lo stato tecnico delle postazioni monitorate. Questa ha un valore da controllare.', critical: 'Riassume lo stato tecnico delle postazioni monitorate. I PC con valore inferiore a 5 meritano una verifica.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Controllare la cella evidenziata.', critical: 'Controllare le righe gialle o rosse nella tabella.' } },
        {{-- Chiarimento calcolo dati hardware (richiesto esplicitamente,
             11/09/2026): RAM/CPU sono la media REALE delle rilevazioni del
             periodo (fino ad "adesso" se il mese non è ancora finito), il
             Disco resta l'ultima rilevazione - mai la parola "media" vicino
             al disco, mai "mensile" vicino a RAM/CPU se il periodo non
             copre tutto il mese. --}}
        disk_free: { label: 'Disco libero (ultima rilevazione)', thresholds: function (v) { return v > 30 ? 'ok' : (v >= 15 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Lo spazio è adeguato.', warning: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Lo spazio sta diminuendo.', critical: 'Mostra lo spazio libero rilevato all’ultimo aggiornamento disponibile. Se lo spazio è basso, il PC può rallentare o avere problemi con aggiornamenti e programmi.' }, actions: { ok: 'Monitorare il valore nel tempo.', warning: 'Liberare spazio e controllare gli aggiornamenti.', critical: 'Liberare spazio o valutare un disco più grande.' } },
        ram_usage: { label: 'RAM media del periodo', thresholds: function (v) { return v < 75 ? 'ok' : (v <= 90 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. È nella norma.', warning: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. Se il valore è alto, il PC può risultare lento o avere poca memoria disponibile.', critical: 'Mostra l’utilizzo medio della memoria nel periodo analizzato. Il valore è alto: il PC può risultare lento o avere poca memoria disponibile.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Controllare i programmi aperti.', critical: 'Controllare programmi aperti o valutare un aumento di RAM.' } },
        cpu_usage: { label: 'CPU media del periodo', thresholds: function (v) { return v < 60 ? 'ok' : (v <= 85 ? 'warning' : 'critical'); }, messages: { ok: 'Mostra il carico medio del processore nel periodo analizzato. Il computer non mostra sforzi anomali.', warning: 'Mostra il carico medio del processore nel periodo analizzato. Valori alti possono indicare programmi pesanti o PC sottodimensionato.', critical: 'Mostra il carico medio del processore nel periodo analizzato. Valori alti possono indicare programmi pesanti o PC sottodimensionato.' }, actions: { ok: 'Non sono richiesti interventi.', warning: 'Verificare i processi attivi.', critical: 'Verificare i processi attivi o valutare un intervento tecnico.' } },
        inactivity: { label: 'Tempo senza attività rilevata', thresholds: function (v, severity) { return severity === 'critical' || v >= 4 ? 'warning' : 'ok'; }, messages: { ok: 'Indica periodi in cui il PC non ha mostrato segnali d’uso. È nella norma.', warning: 'Indica periodi in cui il PC non ha mostrato segnali d’uso. Non misura la produttività: va letto insieme al contesto reale (assenze, riunioni, lavoro fuori postazione).' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Confrontare il dato con il contesto operativo reale.' } },
        users_with_anomalies: { label: 'Utenti con anomalie', thresholds: function () { return 'warning'; }, messages: { warning: 'Segnala utenti con attività digitale diversa dal solito. Non misura produttività: serve solo a individuare situazioni da verificare.' }, actions: { warning: 'Controllare il dettaglio attività utenti.' } },
        safety_scanner: { label: 'Safety Scanner', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Indica se sono state rilevate minacce nei controlli di sicurezza. Nel periodo non sono emerse minacce.', critical: 'Indica se sono state rilevate minacce nei controlli di sicurezza. È stata trovata una rilevazione da verificare.' }, actions: { ok: 'Mantenere aggiornamenti e controlli attivi.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        total_hours: { label: 'Ore totali lavorate', thresholds: function () { return 'info'; }, messages: { info: 'Somma delle sessioni rilevate per l’utente nel periodo - un dato tecnico, non una misura di presenza effettiva.' }, actions: { info: 'Leggerla insieme a inattività e qualità delle sessioni.' } },
        daily_average: { label: 'Media giornaliera', thresholds: function () { return 'info'; }, messages: { info: 'Media delle ore rilevate nei giorni validi del periodo.' }, actions: { info: 'Usarla insieme a inattività e qualità delle sessioni.' } },
        quality: { label: 'Qualità sessioni', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Indica se i dati raccolti sono completi. Le sessioni sono coerenti.', warning: 'Indica se i dati raccolti sono completi. Una parte richiede verifica.', critical: 'Indica se i dati raccolti sono completi. Se la qualità è bassa, l’analisi va letta con cautela.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Confrontare accessi e disconnessioni.', critical: 'Verificare agente e comunicazione del PC.' } },
        pc_status_chart: { label: 'Stato dei PC', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione sintetica dei PC in stato normale, buono, critico e senza dati.' }, actions: { info: 'Aprire Salute PC per identificare le singole macchine.' } },
        activity_chart: { label: 'Attività Windows', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione delle ore rilevate dalle sessioni Windows.' }, actions: { info: 'Usare il grafico per individuare fasce anomale.' } },
        active_problems: { label: 'Problemi attivi', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Non risultano problemi attivi su questa postazione.', warning: 'È presente una voce da controllare su questa postazione.', critical: 'È presente una criticità operativa su questa postazione.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Aprire la descrizione della macchina.', critical: 'Richiedere una verifica tecnica.' } },
        status_description: { label: 'Descrizione stato', thresholds: function () { return 'info'; }, messages: { info: 'Sintesi della condizione tecnica rilevata dal monitoraggio.' }, actions: { info: 'Usarla per decidere il prossimo controllo.' } },
        recommended_action: { label: 'Prossimo controllo', thresholds: function () { return 'warning'; }, messages: { warning: 'Indicazione operativa per approfondire il dato.' }, actions: { warning: 'Verificare rete, alimentazione e agente.' } },
        last_access: { label: 'Ultimo accesso', thresholds: function () { return 'info'; }, messages: { info: 'Ultimo momento in cui la postazione ha comunicato dati.' }, actions: { info: 'Se è vecchio, controllare alimentazione e rete.' } },
        summary: { label: 'Sintesi', thresholds: function () { return 'info'; }, messages: { info: 'Riassume ciò che merita attenzione nel periodo.' }, actions: { info: 'Usarla come punto di partenza.' } },
        comparison: { label: 'Confronto mensile', thresholds: function () { return 'info'; }, messages: { info: 'Mostra cosa è cambiato rispetto al periodo precedente.' }, actions: { info: 'Concentrarsi sulle variazioni più rilevanti.' } },
        attention: { label: 'Cosa richiede attenzione', thresholds: function () { return 'warning'; }, messages: { warning: 'Elenca gli aspetti tecnici che possono richiedere un controllo.' }, actions: { warning: 'Verificare prima le voci con impatto operativo.' } },
        executive_area: { label: 'Area infrastruttura', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Quest’area risulta regolare.', warning: 'Quest’area presenta un aspetto da controllare.', critical: 'Quest’area presenta una criticità.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Aprire i dettagli collegati.', critical: 'Pianificare una verifica tecnica.' } },
        pc_name: { label: 'Nome PC', thresholds: function () { return 'info'; }, messages: { info: 'Identifica la postazione a cui appartengono i dati.' }, actions: { info: 'Usarlo per collegare il dato alla macchina reale.' } },
        pc_ip: { label: 'IP/DNS', thresholds: function () { return 'info'; }, messages: { info: 'Indirizzo con cui la postazione è stata rilevata.' }, actions: { info: 'Verificarlo se la macchina non è raggiungibile.' } },
        session_day: { label: 'Giorno', thresholds: function () { return 'info'; }, messages: { info: 'Giorno a cui appartengono accessi e sessioni rilevate.' }, actions: { info: 'Confrontarlo con il calendario lavorativo.' } },
        session_access: { label: 'Accesso sessione', thresholds: function () { return 'info'; }, messages: { info: 'Orario di inizio o fine della sessione Windows.' }, actions: { info: 'Confrontarlo con il contesto operativo.' } },
        session_duration: { label: 'Durata sessione', thresholds: function () { return 'info'; }, messages: { info: 'Durata della singola sessione rilevata.' }, actions: { info: 'Un dato tecnico, da leggere insieme al contesto.' } },
        session_pc: { label: 'PC sessione', thresholds: function () { return 'info'; }, messages: { info: 'Macchina dalla quale è stata registrata la sessione.' }, actions: { info: 'Verificare la macchina se il dato non è atteso.' } },
        scan_day: { label: 'Giorno scansione', thresholds: function () { return 'info'; }, messages: { info: 'Data in cui è stato eseguito il controllo.' }, actions: { info: 'Confrontare la frequenza con il piano di sicurezza.' } },
        scan_time: { label: 'Orario scansione', thresholds: function () { return 'info'; }, messages: { info: 'Ora di esecuzione del controllo di sicurezza.' }, actions: { info: 'Verificare solo se la scansione manca.' } },
        scan_result: { label: 'Esito scansione', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Il controllo si è concluso senza rilevazioni.', critical: 'Il controllo ha prodotto una rilevazione da verificare.' }, actions: { ok: 'Mantenere il calendario dei controlli.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        digital_activity: { label: 'Attività digitale', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Attività tecnica rilevata sulla postazione, coerente con il periodo. Non è una misura diretta della produttività.', warning: 'Attività tecnica rilevata sulla postazione, inferiore o discontinua. Non è una misura diretta della produttività.', critical: 'Attività tecnica rilevata sulla postazione, molto bassa o assente. Non è una misura diretta della produttività: va letta insieme al contesto.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Confrontare con il contesto operativo.', critical: 'Verificare agenti e postazioni senza dati.' } },
        presence: { label: 'Presenza utenti', thresholds: function () { return 'info'; }, messages: { info: 'Indica quanto le sessioni rilevate coprono il periodo - un dato tecnico, non una misura di presenza effettiva.' }, actions: { info: 'Leggerla insieme a ore totali e inattività.' } },
        network_health: { label: 'Salute rete', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Quest’area risulta regolare nei dati disponibili.', warning: 'Quest’area presenta un aspetto da controllare.', critical: 'Quest’area presenta una criticità.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare apparati e raggiungibilità.', critical: 'Richiedere una verifica tecnica.' } },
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
        popover.querySelector('[data-insight-message]').textContent = rule.messages[severity] || '';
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
        popover.style.left = Math.max(12, Math.min(rect.left, window.innerWidth - 340)) + 'px';
        popover.style.top = Math.min(window.innerHeight - 230, Math.max(12, rect.bottom + 10)) + 'px';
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
