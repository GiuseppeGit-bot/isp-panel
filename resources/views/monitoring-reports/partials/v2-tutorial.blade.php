<div class="v2-tutorial-root no-print" data-v2-tutorial>
    <button type="button" class="v2-tutorial-trigger" data-tutorial-toggle aria-pressed="false">Tutorial</button>
    <aside class="v2-insight-popover" data-insight-popover hidden role="dialog" aria-live="polite">
        <button type="button" class="v2-insight-close" data-insight-close aria-label="Chiudi spiegazione">×</button>
        <p class="v2-eyebrow">Assistente Wi-Fire</p>
        <h3 data-insight-title></h3>
        <p data-insight-message></p>
        <p class="v2-tutorial-action" data-insight-action></p>
        <p class="v2-tutorial-support" data-insight-support>Serve supporto? Contatta Wi-Fire.</p>
    </aside>
</div>
<script>
(function () {
    var root = document.querySelector('[data-v2-tutorial]');
    if (!root) return;
    var popover = root.querySelector('[data-insight-popover]');
    var active = false;
    var rules = {
        digital_health_score: { label: 'Digital Health Score', thresholds: function (v) { return v >= 80 ? 'ok' : (v >= 60 ? 'warning' : 'critical'); }, messages: { ok: 'L’infrastruttura è complessivamente sotto controllo.', warning: 'Il punteggio è buono ma mostra aspetti da controllare.', critical: 'Il punteggio indica criticità rilevanti.' }, actions: { ok: 'Verificare solo le aree segnalate.', warning: 'Controllare copertura, PC senza dati e anomalie.', critical: 'Richiedere una verifica tecnica Wi-Fire.' } },
        monitoring_coverage: { label: 'Copertura monitoraggio', thresholds: function (v) { return v >= 95 ? 'ok' : (v >= 80 ? 'warning' : 'critical'); }, messages: { ok: 'La copertura è alta: quasi tutte le postazioni inviano dati utili.', warning: 'La copertura non è completa.', critical: 'La copertura è bassa e può rendere il report incompleto.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare PC spenti, agente, rete o firewall.', critical: 'Verificare le postazioni senza dati.' } },
        pc_without_data: { label: 'PC senza dati', thresholds: function (v) { return v > 0 ? 'warning' : 'ok'; }, messages: { ok: 'Tutte le postazioni stanno inviando dati utili.', warning: 'Alcuni PC possono essere spenti, fuori rete o avere l’agente bloccato.', critical: 'Alcuni PC non stanno inviando dati utili.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Verificare accensione, rete, firewall e servizio agente.', critical: 'Richiedere verifica tecnica Wi-Fire.' } },
        status_pc: { label: 'Stato PC', thresholds: function (v, severity) { return v >= 5 ? 'ok' : (v === 4 ? 'warning' : (severity === 'nd' ? 'warning' : 'critical')); }, messages: { ok: 'Questa postazione non presenta criticità operative.', warning: 'Questa postazione funziona, ma mostra almeno un valore da controllare.', critical: 'Questa postazione presenta criticità operative.' }, actions: { ok: 'Nessun intervento immediato.', warning: 'Verificare la voce evidenziata.', critical: 'Richiedere una verifica tecnica.' } },
        disk_free: { label: 'Spazio disco disponibile', thresholds: function (v) { return v > 30 ? 'ok' : (v >= 15 ? 'warning' : 'critical'); }, messages: { ok: 'Lo spazio disco è adeguato.', warning: 'Lo spazio disco sta diminuendo.', critical: 'Lo spazio disco è ridotto e può causare rallentamenti o errori.' }, actions: { ok: 'Monitorare il valore.', warning: 'Liberare spazio e controllare gli aggiornamenti.', critical: 'Liberare spazio o pianificare un ampliamento.' } },
        ram_usage: { label: 'Utilizzo RAM', thresholds: function (v) { return v < 75 ? 'ok' : (v <= 90 ? 'warning' : 'critical'); }, messages: { ok: 'La RAM è utilizzata nella norma.', warning: 'La RAM è molto utilizzata.', critical: 'La RAM è quasi satura e può causare rallentamenti.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Verificare programmi aperti.', critical: 'Valutare processi attivi o upgrade memoria.' } },
        cpu_usage: { label: 'Utilizzo CPU', thresholds: function (v) { return v < 60 ? 'ok' : (v <= 85 ? 'warning' : 'critical'); }, messages: { ok: 'Il carico CPU è regolare.', warning: 'Il carico CPU è sostenuto.', critical: 'Il carico CPU è elevato e può indicare processi pesanti.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Controllare i processi attivi.', critical: 'Richiedere verifica tecnica Wi-Fire.' } },
        inactivity: { label: 'Tempo senza attività rilevata', thresholds: function (v, severity) { return severity === 'critical' || v >= 4 ? 'warning' : 'ok'; }, messages: { ok: 'Il tempo senza attività è nella norma.', warning: 'Indica periodi senza segnali d’uso sulla postazione.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Confrontare il dato con gli orari reali e controllare l’agente.' } },
        safety_scanner: { label: 'Safety Scanner', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Il controllo non ha rilevato minacce nel periodo analizzato.', critical: 'Il controllo ha trovato una rilevazione da verificare.' }, actions: { ok: 'Mantenere aggiornamenti e controlli periodici.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        total_hours: { label: 'Ore totali lavorate', thresholds: function () { return 'info'; }, messages: { info: 'Somma delle sessioni rilevate per l’utente nel periodo.' }, actions: { info: 'Confrontare il valore con il ruolo e gli orari abituali.' } },
        daily_average: { label: 'Media giornaliera', thresholds: function () { return 'info'; }, messages: { info: 'Media delle ore rilevate nei giorni validi del periodo.' }, actions: { info: 'Usarla insieme a inattività e qualità delle sessioni.' } },
        quality: { label: 'Qualità sessioni', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Le sessioni sono complete e coerenti.', warning: 'Una parte delle sessioni richiede verifica.', critical: 'Ci sono sessioni incomplete o anomale.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Confrontare accessi e disconnessioni.', critical: 'Verificare agente e connettività.' } },
        pc_status_chart: { label: 'Stato dei PC', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione sintetica dei PC in stato normale, buono, critico e senza dati.' }, actions: { info: 'Aprire Salute PC per identificare le singole macchine.' } },
        activity_chart: { label: 'Attività Windows', thresholds: function () { return 'info'; }, messages: { info: 'Distribuzione delle ore rilevate dalle sessioni Windows.' }, actions: { info: 'Usare il grafico per individuare fasce anomale.' } },
        active_problems: { label: 'Problemi attivi', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Non risultano problemi attivi.', warning: 'È presente una voce da controllare.', critical: 'È presente una criticità operativa.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Aprire la descrizione della macchina.', critical: 'Richiedere una verifica tecnica.' } },
        status_description: { label: 'Descrizione stato', thresholds: function () { return 'info'; }, messages: { info: 'Sintesi della condizione rilevata dal monitoraggio.' }, actions: { info: 'Usarla per decidere il prossimo controllo.' } },
        recommended_action: { label: 'Prossimo controllo', thresholds: function () { return 'warning'; }, messages: { warning: 'Indicazione operativa per approfondire il dato.' }, actions: { warning: 'Verificare rete.' } },
        last_access: { label: 'Ultimo accesso', thresholds: function () { return 'info'; }, messages: { info: 'Ultimo momento in cui la postazione ha comunicato dati.' }, actions: { info: 'Se è vecchio, controllare alimentazione e rete.' } },
        summary: { label: 'Sintesi', thresholds: function () { return 'info'; }, messages: { info: 'Riassume ciò che merita attenzione nel periodo.' }, actions: { info: 'Usarla come punto di partenza.' } },
        comparison: { label: 'Confronto mensile', thresholds: function () { return 'info'; }, messages: { info: 'Mostra cosa è cambiato rispetto al periodo precedente.' }, actions: { info: 'Concentrarsi sulle variazioni più rilevanti.' } },
        attention: { label: 'Cosa richiede attenzione', thresholds: function () { return 'warning'; }, messages: { warning: 'Elenca gli aspetti che possono richiedere un controllo.' }, actions: { warning: 'Verificare prima le voci con impatto operativo.' } },
        executive_area: { label: 'Area infrastruttura', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'Quest’area risulta regolare.', warning: 'Quest’area presenta un aspetto da controllare.', critical: 'Quest’area presenta una criticità.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Aprire i dettagli collegati.', critical: 'Pianificare una verifica tecnica.' } },
        pc_name: { label: 'Nome PC', thresholds: function () { return 'info'; }, messages: { info: 'Identifica la postazione a cui appartengono i dati.' }, actions: { info: 'Usarlo per collegare il dato alla macchina reale.' } },
        pc_ip: { label: 'IP/DNS', thresholds: function () { return 'info'; }, messages: { info: 'Indirizzo con cui la postazione è stata rilevata.' }, actions: { info: 'Verificarlo se la macchina non è raggiungibile.' } },
        session_day: { label: 'Giorno', thresholds: function () { return 'info'; }, messages: { info: 'Giorno a cui appartengono accessi e sessioni rilevate.' }, actions: { info: 'Confrontarlo con il calendario lavorativo.' } },
        session_access: { label: 'Accesso sessione', thresholds: function () { return 'info'; }, messages: { info: 'Orario di inizio o fine della sessione Windows.' }, actions: { info: 'Confrontarlo con l’orario reale di lavoro.' } },
        session_duration: { label: 'Durata sessione', thresholds: function () { return 'info'; }, messages: { info: 'Durata della singola sessione rilevata.' }, actions: { info: 'Usarla per approfondire la presenza dell’utente.' } },
        session_pc: { label: 'PC sessione', thresholds: function () { return 'info'; }, messages: { info: 'Macchina dalla quale è stata registrata la sessione.' }, actions: { info: 'Verificare la macchina se il dato non è atteso.' } },
        scan_day: { label: 'Giorno scansione', thresholds: function () { return 'info'; }, messages: { info: 'Data in cui è stato eseguito il controllo.' }, actions: { info: 'Confrontare la frequenza con il piano di sicurezza.' } },
        scan_time: { label: 'Orario scansione', thresholds: function () { return 'info'; }, messages: { info: 'Ora di esecuzione del controllo di sicurezza.' }, actions: { info: 'Verificare solo se la scansione manca.' } },
        scan_result: { label: 'Esito scansione', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : 'ok'; }, messages: { ok: 'Il controllo si è concluso senza rilevazioni.', critical: 'Il controllo ha prodotto una rilevazione.' }, actions: { ok: 'Mantenere il calendario dei controlli.', critical: 'Aprire il dettaglio e gestire la rilevazione.' } },
        digital_activity: { label: 'Attività digitale', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'L’attività rilevata è coerente con il periodo.', warning: 'L’attività è inferiore o discontinua.', critical: 'L’attività è molto bassa o assente.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Confrontare con gli orari operativi.', critical: 'Verificare agenti e postazioni senza dati.' } },
        presence: { label: 'Presenza utenti', thresholds: function () { return 'info'; }, messages: { info: 'Indica quanto le sessioni rilevate coprono il periodo di lavoro.' }, actions: { info: 'Leggerla insieme a ore totali e inattività.' } },
        network_health: { label: 'Salute rete', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'La rete risulta regolare nei dati disponibili.', warning: 'La rete presenta un aspetto da controllare.', critical: 'La rete presenta una criticità.' }, actions: { ok: 'Continuare il monitoraggio.', warning: 'Controllare apparati e raggiungibilità.', critical: 'Richiedere una verifica tecnica.' } },
        pc_health: { label: 'Salute PC', thresholds: function (v, severity) { return severity === 'critical' ? 'critical' : (severity === 'warning' ? 'warning' : 'ok'); }, messages: { ok: 'La postazione è regolare.', warning: 'La postazione ha un valore da controllare.', critical: 'La postazione presenta una criticità.' }, actions: { ok: 'Nessuna azione immediata.', warning: 'Controllare la cella evidenziata.', critical: 'Richiedere una verifica tecnica.' } }
    };
    rules.disk_type = { label: 'Tipo disco', thresholds: function () { return 'info'; }, messages: { info: 'SSD e NVMe usano memoria flash; un HDD usa dischi meccanici e può limitare le prestazioni.' }, actions: { info: 'Valutare il tipo di disco insieme a spazio libero e carico del PC.' } };
    rules.disk_free.label = 'Disco: spazio libero e capacità';
    rules.ram_usage.label = 'RAM: utilizzo e capacità';
    rules.cpu_usage.label = 'CPU: carico e modello disponibile';
    function number(raw) { var match = String(raw || '').replace(',', '.').match(/-?\d+(?:\.\d+)?/); return match ? parseFloat(match[0]) : 0; }
    function closeInsight() { popover.hidden = true; document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); }
    function deactivate() { active = false; document.body.classList.remove('v2-tutorial-active'); document.querySelectorAll('[data-tutorial-toggle], [data-tutorial-open]').forEach(function (button) { button.setAttribute('aria-pressed', 'false'); button.textContent = button.dataset.tutorialOpen !== undefined ? 'Tutorial' : 'Tutorial'; }); closeInsight(); }
    function showInsight(target) {
        var rule = rules[target.dataset.insightKey] || { label: target.dataset.insightValue || 'Informazione', thresholds: function () { return 'info'; }, messages: { info: 'Valore informativo del report, utile per leggere il contesto operativo.' }, actions: { info: 'Confrontare il dato con il periodo e con il contesto aziendale.' } };
        var severity = rule.thresholds(number(target.dataset.insightValue), target.dataset.insightSeverity);
        var context = target.dataset.insightContext || (target.closest('tr') || {}).dataset?.insightValue || '';
        root.querySelector('[data-insight-title]').textContent = rule.label + (context && target.dataset.insightKey !== 'status_pc' ? ' · ' + context : '');
        root.querySelector('[data-insight-message]').textContent = rule.messages[severity];
        root.querySelector('[data-insight-action]').innerHTML = '<strong>Azione:</strong> ' + rule.actions[severity];
        popover.hidden = false;
        target.classList.add('v2-tutorial-selected');
        var rect = target.getBoundingClientRect();
        popover.style.left = Math.max(12, Math.min(rect.left, window.innerWidth - 340)) + 'px';
        popover.style.top = Math.min(window.innerHeight - 210, Math.max(12, rect.bottom + 10)) + 'px';
    }
    function toggleTutorial() {
        if (active) { deactivate(); return; }
        active = true;
        document.body.classList.add('v2-tutorial-active');
        document.querySelectorAll('[data-tutorial-toggle], [data-tutorial-open]').forEach(function (button) { button.setAttribute('aria-pressed', 'true'); button.textContent = button.dataset.tutorialOpen !== undefined ? 'Esci dal tutorial' : 'Chiudi tutorial'; });
    }
    document.querySelectorAll('[data-tutorial-toggle], [data-tutorial-open]').forEach(function (button) { button.addEventListener('click', toggleTutorial); });
    root.querySelector('[data-insight-close]').addEventListener('click', closeInsight);
    document.addEventListener('click', function (event) { if (!active || root.contains(event.target)) return; var target = event.target.closest('[data-insight-key]'); if (!target) { closeInsight(); return; } document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); showInsight(target); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') deactivate(); });
}());
</script>
