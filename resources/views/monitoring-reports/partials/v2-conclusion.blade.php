<section class="v2-conclusion v2-section v2-reveal" data-tutorial-point>
    @if (! empty($executiveSummary))
        <div class="v2-block-heading"><h2>Sintesi</h2><span>In breve</span></div>
        @foreach (array_slice($executiveSummary, 0, 4) as $paragraph)
            <p>{{ $paragraph }}</p>
        @endforeach
    @endif

    @if (! empty($dashboard['whats_changed']))
        <div class="v2-block-heading"><h3>Cosa è cambiato</h3><span>Rispetto al periodo precedente</span></div>
        <ul class="exec-changed-list">
            @foreach (array_slice($dashboard['whats_changed'], 0, 4) as $change)
                <li><span class="exec-arrow-{{ $change['arrow'] === '↑' ? 'up' : 'down' }}">{{ $change['arrow'] }}</span> {{ $change['label'] }}: {{ $change['text'] }}</li>
            @endforeach
        </ul>
    @endif

    @if (! empty($dashboard['recommended_actions']))
        <div class="v2-block-heading"><h3>Cosa consigliamo</h3><span>Prossimi passi</span></div>
        <ul class="exec-actions-list">
            @foreach (array_slice($dashboard['recommended_actions'], 0, 4) as $action)
                <li>☐ {{ $action }}</li>
            @endforeach
        </ul>
    @endif

    @if (! empty($dashboard['needs_attention']))
        <div class="v2-block-heading"><h3>Cosa richiede attenzione</h3><span>Da verificare</span></div>
        <ul class="exec-attention-list">
            @foreach (array_slice($dashboard['needs_attention'], 0, 4) as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    @endif

    <p class="exec-disclaimer">{{ ($text ?? null)?->resolve('disclaimer.activity') }}</p>
</section>
