<div class="v2-tutorial-root no-print" data-v2-tutorial>
    <button type="button" class="v2-tutorial-trigger" data-tutorial-open aria-label="Apri tutorial Business Insight">Tutorial</button>
    <div class="v2-tutorial-backdrop" data-tutorial-close></div>
    <aside class="v2-tutorial-panel" role="dialog" aria-modal="true" aria-labelledby="v2-tutorial-title" data-tutorial-panel hidden>
        <div class="v2-tutorial-head"><div><p class="v2-eyebrow">Business Insight</p><h2 id="v2-tutorial-title">Tutorial intelligente</h2></div><button type="button" class="v2-tutorial-close" data-tutorial-close aria-label="Chiudi tutorial">×</button></div>
        <p class="v2-tutorial-intro">Attiva la spiegazione, poi seleziona un dato del report. Ti spiegherò significato, calcolo, interpretazione e azioni consigliate.</p>
        <div class="v2-tutorial-menu">
            <button type="button" data-tutorial-action="activate"><strong>ⓘ Attiva Tutorial</strong><span>Clicca KPI, celle, colonne o sezioni per capirle</span></button>
            <button type="button" data-tutorial-action="reading"><strong>📖 Come leggere il report</strong><span>Il percorso in tre livelli</span></button>
            <button type="button" data-tutorial-action="indicators"><strong>📊 Spiegami gli indicatori</strong><span>Score, copertura, sicurezza e attività</span></button>
            <button type="button" data-tutorial-action="improve"><strong>💡 Come migliorare i risultati</strong><span>Azioni pratiche per i KPI</span></button>
            <button type="button" data-tutorial-action="glossary"><strong>🔤 Glossario</strong><span>Parole e misure del report</span></button>
            <button type="button" data-tutorial-action="tour"><strong>▶ Tour guidato</strong><span>Una lettura passo dopo passo</span></button>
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
        reading: '<h3>Come leggere il report</h3><p>In meno di 30 secondi guarda Digital Health Score, stato generale e raccomandazioni. In circa 5 minuti osserva KPI, confronto e trend. Il dettaglio tecnico resta disponibile nelle tabelle finali.</p>',
        indicators: '<h3>Significato degli indicatori</h3><p><strong>Digital Health Score</strong> sintetizza copertura, salute PC, sicurezza e anomalie operative. La <strong>Copertura monitoraggio</strong> è la quota di PC che comunicano correttamente. Valori bassi indicano dispositivi da verificare.</p>',
        improve: '<h3>Come migliorare i risultati</h3><p>Controlla prima criticità e PC senza dati. Verifica accensione, rete, firewall e servizio agente; poi confronta il dato con gli orari operativi reali.</p>',
        glossary: '<h3>Glossario</h3><p><strong>Inattività</strong>: tempo senza attività significativa rilevata. <strong>PC senza dati</strong>: dispositivi censiti che non hanno comunicato sufficientemente. <strong>Presenza</strong>: ore e sessioni rilevate per utente.</p>'
    };
    var explanations = {
        'Tempo senza attività rilevata': 'Indica il tempo senza attività significativa. Lo calcoliamo confrontando ore monitorate, eventi e periodi senza attività. Valori bassi o coerenti sono positivi; valori alti e ripetuti richiedono verifica di postazione, agente e orari reali.',
        'Inattività': 'Indica il tempo senza attività significativa rilevata. È una stima basata su ore monitorate ed eventi. Valori alti possono dipendere da PC acceso ma inutilizzato, agente bloccato o dati incompleti: controlla postazione e comunicazione.',
        'Copertura monitoraggio': 'Indica la percentuale di dispositivi che inviano dati corretti. Si calcola come PC comunicanti / PC monitorati × 100. Se è bassa, controlla PC spenti, rete, firewall, credenziali e servizio agente.',
        'PC senza dati': 'Sono computer censiti che non hanno inviato informazioni sufficienti. Possono essere spenti, dismessi, senza agente o isolati dalla rete. Verifica esistenza, accensione, agente e rimuovi quelli non più in uso.',
        'Digital Health Score': 'È il punteggio generale dello stato digitale. Riassume copertura, salute PC, sicurezza, anomalie e andamento storico. Un calo richiede di partire dalle criticità e dai PC senza dati.'
    };
    function openPanel() { root.classList.add('is-open'); panel.removeAttribute('hidden'); }
    function closePanel() { root.classList.remove('is-open'); panel.setAttribute('hidden', ''); }
    function showContent(html) { openPanel(); content.innerHTML = html; content.removeAttribute('hidden'); }
    root.querySelectorAll('[data-tutorial-open]').forEach(function (button) { button.addEventListener('click', openPanel); });
    root.querySelectorAll('[data-tutorial-close]').forEach(function (el) { el.addEventListener('click', closePanel); });
    root.querySelectorAll('[data-tutorial-action]').forEach(function (button) { button.addEventListener('click', function () { var action = button.dataset.tutorialAction; if (action === 'activate') { document.body.classList.add('v2-tutorial-active'); document.querySelectorAll('.v2-health-score,.v2-kpi-grid .glance-card,.presence-table th,.presence-table td,.health-table th,.health-table td,.v2-technical-section h2,.v2-technical-section h3,.chart-block h2').forEach(function (item) { item.setAttribute('data-tutorial-point', 'true'); }); showContent('<h3>Tutorial attivo</h3><p>Ora clicca un KPI, una colonna, una cella, una riga o un titolo di sezione. La spiegazione apparirà qui.</p>'); return; } if (action === 'tour') { closePanel(); startTour(); return; } if (copy[action]) showContent(copy[action]); }); });
    function explain(target) { var label = target.dataset.tutorialLabel || (target.querySelector('.lbl,.health-score-label,h3') || target).textContent.replace(/\s+/g, ' ').trim(); var key = Object.keys(explanations).find(function (item) { return label.indexOf(item) !== -1; }); var text = explanations[key] || 'È un dato rilevato nel periodo osservato. Interpretalo insieme a colore, confronto e trend; se è anomalo verifica la postazione e la comunicazione dell’agente.'; var value = (target.querySelector('.num,.health-score-number') || target).textContent.replace(/\s+/g, ' ').trim(); showContent('<h3>' + label + '</h3><p>' + text + '</p><p class="v2-tutorial-value">Valore selezionato: ' + value + '</p>'); document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); target.classList.add('v2-tutorial-selected'); }
    document.addEventListener('click', function (event) { if (!document.body.classList.contains('v2-tutorial-active')) return; var target = event.target.closest('[data-tutorial-point]'); if (!target || root.contains(target)) return; explain(target); });
    var steps = [['#overview', 'Introduzione', 'Qui trovi cliente, periodo e stato generale.'], ['.v2-executive', 'Quadro generale', 'Score, KPI e raccomandazioni mostrano cosa va bene e cosa richiede attenzione.'], ['#comparison', 'Confronto', 'Qui vedi cosa è cambiato rispetto al periodo precedente.'], ['#trend', 'Evoluzione', 'Il trend distingue un episodio da un andamento continuo.'], ['#details', 'Dettaglio tecnico', 'Tabelle e dati completi servono per l’analisi approfondita.']]; var index = 0, tour = root.querySelector('[data-v2-tour]'), tourStep = root.querySelector('[data-tour-step]');
    function renderTour() { var item = steps[index], target = document.querySelector(item[0]); if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' }); tourStep.innerHTML = '<p class="v2-eyebrow">Passo ' + (index + 1) + ' di ' + steps.length + '</p><h3>' + item[1] + '</h3><p>' + item[2] + '</p>'; root.querySelector('[data-tour-prev]').disabled = index === 0; root.querySelector('[data-tour-next]').textContent = index === steps.length - 1 ? 'Fine' : 'Avanti'; }
    function startTour() { index = 0; tour.removeAttribute('hidden'); renderTour(); }
    function endTour() { tour.setAttribute('hidden', ''); }
    root.querySelector('[data-tour-prev]').addEventListener('click', function () { if (index > 0) { index--; renderTour(); } }); root.querySelector('[data-tour-next]').addEventListener('click', function () { if (index < steps.length - 1) { index++; renderTour(); } else endTour(); }); root.querySelector('[data-tour-end]').addEventListener('click', endTour);
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { closePanel(); endTour(); document.body.classList.remove('v2-tutorial-active'); document.querySelectorAll('.v2-tutorial-selected').forEach(function (item) { item.classList.remove('v2-tutorial-selected'); }); } });
}());
</script>
