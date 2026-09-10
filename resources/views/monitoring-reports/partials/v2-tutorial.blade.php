<div class="v2-tutorial-root no-print" data-v2-tutorial>
    <button type="button" class="v2-tutorial-trigger" data-tutorial-open aria-label="Apri tutorial Business Insight">Tutorial</button>
    <div class="v2-tutorial-backdrop" data-tutorial-close></div>
    <aside class="v2-tutorial-panel" role="dialog" aria-modal="true" aria-labelledby="v2-tutorial-title" data-tutorial-panel>
        <div class="v2-tutorial-head"><div><p class="v2-eyebrow">Business Insight</p><h2 id="v2-tutorial-title">Impara a leggere il report</h2></div><button type="button" class="v2-tutorial-close" data-tutorial-close aria-label="Chiudi tutorial">×</button></div>
        <p class="v2-tutorial-intro">Scegli un percorso: ti accompagniamo nella lettura senza interrompere la tua consultazione.</p>
        <div class="v2-tutorial-menu" data-tutorial-menu>
            <button type="button" data-tutorial-action="tour"><strong>▶ Tour guidato</strong><span>Una lettura passo dopo passo</span></button>
            <button type="button" data-tutorial-action="reading"><strong>📖 Come leggere questo report</strong><span>La struttura in tre livelli</span></button>
            <button type="button" data-tutorial-action="indicators"><strong>📊 Significato degli indicatori</strong><span>Cosa misurano e come interpretarli</span></button>
            <button type="button" data-tutorial-action="improve"><strong>💡 Come migliorare i risultati</strong><span>Azioni pratiche per i KPI</span></button>
            <button type="button" data-tutorial-action="point"><strong>ⓘ Punta e spiegami</strong><span>Clicca un valore per capirlo</span></button>
            <button type="button" data-tutorial-action="faq"><strong>❓ Domande frequenti</strong><span>Risposte semplici ai dubbi più comuni</span></button>
        </div>
        <div class="v2-tutorial-content" data-tutorial-content hidden></div>
    </aside>
    <div class="v2-tour" data-v2-tour hidden role="dialog" aria-live="polite"><div class="v2-tour-step" data-tour-step></div><div class="v2-tour-actions"><button type="button" data-tour-prev>Indietro</button><button type="button" data-tour-next>Avanti</button><button type="button" data-tour-end>Termina</button></div></div>
</div>
<script>
(function () {
    var root = document.querySelector('[data-v2-tutorial]'); if (!root) return;
    var panel = root.querySelector('[data-tutorial-panel]'), content = root.querySelector('[data-tutorial-content]');
    var copy = {
        reading: '<h3>Come leggere questo report</h3><p>In meno di 30 secondi guarda lo score e le raccomandazioni. In circa 5 minuti osserva KPI, confronto e trend. Se vuoi approfondire, apri le sezioni tecniche e le tabelle finali.</p>',
        indicators: '<h3>Significato degli indicatori</h3><p><strong>Digital Health Score</strong> riassume lo stato dell’infrastruttura su 100. La copertura indica quanti sistemi sono realmente monitorati. Sicurezza e attività mostrano rispettivamente il livello di protezione e l’utilizzo rilevato.</p>',
        improve: '<h3>Come migliorare i risultati</h3><p>Parti dalle criticità rosse, poi verifica i sistemi senza dati. Riattiva gli agenti offline, controlla la connettività e completa la copertura di monitoraggio prima di intervenire sui singoli dispositivi.</p>',
        faq: '<h3>Domande frequenti</h3><p><strong>Perché alcuni PC non hanno dati?</strong><br>Perché non hanno comunicato nel periodo o non sono ancora coperti dal monitoraggio.</p><p><strong>Perché lo score è cambiato?</strong><br>Perché sono cambiati copertura, sicurezza, attività o anomalie rispetto al periodo precedente.</p>'
    };
    function openPanel() { root.classList.add('is-open'); panel.removeAttribute('hidden'); }
    function closePanel() { root.classList.remove('is-open'); panel.setAttribute('hidden', ''); content.setAttribute('hidden', ''); }
    root.querySelector('[data-tutorial-open]').addEventListener('click', openPanel);
    root.querySelectorAll('[data-tutorial-close]').forEach(function (el) { el.addEventListener('click', closePanel); });
    root.querySelectorAll('[data-tutorial-action]').forEach(function (button) { button.addEventListener('click', function () { var action = button.dataset.tutorialAction; if (action === 'tour') { closePanel(); startTour(); return; } if (action === 'point') { closePanel(); document.body.classList.add('v2-point-mode'); document.querySelectorAll('.v2-health-score,.v2-kpi-grid .glance-card,.v2-executive h3,.v2-executive li').forEach(function (el) { el.setAttribute('data-tutorial-point', 'true'); }); return; } content.innerHTML = copy[action] || ''; content.removeAttribute('hidden'); }); });
    var steps = [
        ['#overview', 'Introduzione', 'Qui trovi cliente, periodo e stato generale. È il punto di partenza per capire subito la situazione.'],
        ['.v2-executive', 'Executive overview', 'Score, KPI e raccomandazioni raccontano cosa sta andando bene e cosa richiede attenzione.'],
        ['#comparison', 'Cosa è cambiato', 'Il confronto mostra le differenze rispetto al periodo precedente, quando disponibili.'],
        ['#trend', 'Evoluzione', 'Il trend aiuta a distinguere un episodio da un andamento che continua nel tempo.'],
        ['#details', 'Dettaglio tecnico', 'Qui trovi tabelle e dati completi per l’analisi approfondita.']
    ]; var index = 0, tour = root.querySelector('[data-v2-tour]'), tourStep = root.querySelector('[data-tour-step]');
    function renderTour() { var item = steps[index], target = document.querySelector(item[0]); document.querySelectorAll('.v2-tour-target').forEach(function (el) { el.classList.remove('v2-tour-target'); }); if (target) { target.classList.add('v2-tour-target'); target.scrollIntoView({ behavior: 'smooth', block: 'center' }); } tourStep.innerHTML = '<p class="v2-eyebrow">Passo ' + (index + 1) + ' di ' + steps.length + '</p><h3>' + item[1] + '</h3><p>' + item[2] + '</p>'; root.querySelector('[data-tour-prev]').disabled = index === 0; root.querySelector('[data-tour-next]').textContent = index === steps.length - 1 ? 'Fine' : 'Avanti'; }
    function startTour() { index = 0; tour.removeAttribute('hidden'); renderTour(); }
    function endTour() { tour.setAttribute('hidden', ''); document.querySelectorAll('.v2-tour-target').forEach(function (el) { el.classList.remove('v2-tour-target'); }); }
    root.querySelector('[data-tour-prev]').addEventListener('click', function () { if (index > 0) { index--; renderTour(); } }); root.querySelector('[data-tour-next]').addEventListener('click', function () { if (index < steps.length - 1) { index++; renderTour(); } else endTour(); }); root.querySelector('[data-tour-end]').addEventListener('click', endTour);
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { closePanel(); endTour(); document.body.classList.remove('v2-point-mode'); document.querySelectorAll('.v2-explain-popover').forEach(function (el) { el.remove(); }); } });
    document.addEventListener('click', function (event) {
        if (!document.body.classList.contains('v2-point-mode')) return;
        var target = event.target.closest('[data-tutorial-point]'); if (!target || root.contains(target)) return;
        document.querySelectorAll('.v2-explain-popover').forEach(function (el) { el.remove(); });
        var popover = document.createElement('div'); popover.className = 'v2-explain-popover';
        var label = target.querySelector('.lbl,.health-score-label,h3') || target; var value = target.querySelector('.num,.health-score-number');
        popover.innerHTML = '<strong>' + (label.textContent || 'Indicatore') + '</strong><br>' + (value ? 'Valore rilevato: ' + value.textContent.trim() + '. Usa il confronto e il dettaglio tecnico per capire cause e azioni.' : 'Questo elemento evidenzia un’informazione importante del periodo.');
        document.body.appendChild(popover); var rect = target.getBoundingClientRect(); popover.style.left = Math.min(rect.left, window.innerWidth - popover.offsetWidth - 12) + 'px'; popover.style.top = Math.min(rect.bottom + 10, window.innerHeight - popover.offsetHeight - 12) + 'px';
    });
}());
</script>
