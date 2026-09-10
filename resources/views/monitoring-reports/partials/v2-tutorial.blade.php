<div class="v2-tutorial-root no-print" data-v2-tutorial>
    <button type="button" class="v2-tutorial-trigger" data-tutorial-toggle aria-pressed="false">Tutorial</button>
    <div class="v2-tutorial-status" data-tutorial-status hidden>
        <strong>Tutorial attivo</strong>
        <span>Clicca un dato per ricevere una spiegazione breve.</span>
        <button type="button" data-tutorial-close>Disattiva</button>
    </div>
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
    var status = root.querySelector('[data-tutorial-status]');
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
        safety_scanner: { label: 'Safety Scanner', thresholds: function () { return 'ok'; }, messages: { ok: 'Non sono state rilevate minacce nel periodo analizzato.' }, actions: { ok: 'Mantenere aggiornamenti, antivirus e controlli periodici.' } }
    };
    function number(raw) { var match = String(raw || '').replace(',', '.').match(/-?\d+(?:\.\d+)?/); return match ? parseFloat(match[0]) : 0; }
    function closeInsight() { popover.hidden = true; document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); }
    function deactivate() { active = false; document.body.classList.remove('v2-tutorial-active'); root.querySelector('[data-tutorial-toggle]').setAttribute('aria-pressed', 'false'); status.hidden = true; closeInsight(); }
    function showInsight(target) {
        var rule = rules[target.dataset.insightKey];
        if (!rule) return;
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
    root.querySelector('[data-tutorial-toggle]').addEventListener('click', function () { active ? deactivate() : (active = true, document.body.classList.add('v2-tutorial-active'), this.setAttribute('aria-pressed', 'true'), status.hidden = false); });
    root.querySelector('[data-tutorial-close]').addEventListener('click', deactivate);
    root.querySelector('[data-insight-close]').addEventListener('click', closeInsight);
    document.addEventListener('click', function (event) { if (!active || root.contains(event.target)) return; var target = event.target.closest('[data-insight-key]'); if (!target) return; document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); showInsight(target); });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') deactivate(); });
}());
</script>
