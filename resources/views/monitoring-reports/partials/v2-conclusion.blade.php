<section class="v2-conclusion v2-section v2-reveal" data-tutorial-point>
    @if (! empty($executiveSummary))
        <div class="v2-block-heading" data-insight-key="summary" data-insight-value="Sintesi"><h2>Sintesi</h2><span>In breve</span></div>
        @foreach (array_slice($executiveSummary, 0, 4) as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
    @endif

    @if (! empty($dashboard['whats_changed']))
        <div class="v2-block-heading" data-insight-key="comparison" data-insight-value="Cosa è cambiato"><h3>Cosa è cambiato</h3><span>Rispetto al periodo precedente</span></div>
        <ul class="exec-changed-list">
            @foreach (array_slice($dashboard['whats_changed'], 0, 4) as $change)
                <li><span class="exec-arrow-{{ $change['arrow'] === '↑' ? 'up' : 'down' }}">{{ $change['arrow'] }}</span> {{ $change['label'] }}: {{ $change['text'] }}</li>
            @endforeach
        </ul>
    @endif

    @if (! empty($dashboard['recommended_actions']))
        <div class="v2-block-heading" data-insight-key="recommended_action" data-insight-value="Cosa consigliamo"><h3>Cosa consigliamo</h3><span>Prossimi passi</span></div>
        <ul class="exec-actions-list">
            @foreach (array_slice($dashboard['recommended_actions'], 0, 4) as $action)
                <li>☐ {{ $action }}</li>
            @endforeach
        </ul>
    @endif

    @if (! empty($dashboard['needs_attention']))
        <div class="v2-block-heading" data-insight-key="attention" data-insight-value="Cosa richiede attenzione"><h3>Cosa richiede attenzione</h3><span>Da verificare</span></div>
        <ul class="exec-attention-list">
            @foreach (array_slice($dashboard['needs_attention'], 0, 4) as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    @endif

    <p class="exec-disclaimer">{{ ($text ?? null)?->resolve('disclaimer.activity') }}</p>

    {{--
        "Nota sull'interpretazione dei dati" (richiesto esplicitamente,
        sprint tutele/tutorial V2, 11/09/2026) - sezione finale distinta dal
        breve promemoria sopra: qui il testo completo su finalità del
        Business Insight, anomalie da leggere nel contesto reale, privacy e
        controlli a distanza. Il Disclaimer del Branding Manager
        ($branding['disclaimer_text']), se il cliente ne ha scritto uno
        proprio, sostituisce integralmente questo testo predefinito - non
        viene mai mostrato due volte (vedi print.blade.php, footer).
    --}}
    <section class="v2-interpretation-note" data-insight-key="interpretation_note" data-insight-value="Nota sull'interpretazione dei dati">
        <h3>{{ ($text ?? null)?->resolve('disclaimer.final_title') ?? "Nota sull'interpretazione dei dati" }}</h3>
        @php($interpretationText = ($branding['disclaimer_text'] ?? null) ?: (($text ?? null)?->resolve('disclaimer.final') ?? ''))
        @foreach (array_filter(explode("\n", $interpretationText)) as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
    </section>
</section>
