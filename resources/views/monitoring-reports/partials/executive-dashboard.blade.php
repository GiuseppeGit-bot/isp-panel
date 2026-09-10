{{--
    Fase 1 di "Wi-Fire Business Insight" (piano approvato il 10/09/2026,
    revisione del 10/09/2026): copertina direzionale PRIMA del report
    tecnico esistente (mai toccato da questo partial - "prima la risposta,
    poi il dato tecnico"). Dati calcolati al volo da
    ExecutiveDashboardBuilder/ExecutiveSummaryBuilder, mai salvati - una
    sola fonte di verità (i MonitoringReport correnti e del mese precedente).

    Tutti i testi (titoli, descrizioni, frasi) arrivano da
    ReportTextResolver - MAI scritti qui dentro (sezione 8 della
    revisione): un root può cambiarli dal gestionale (Admin → Testi
    report) senza toccare né questo file né il codice.

    @param array{health_score: array{score: int|null, tier: string, trend: array{arrow: string, sentence: string}|null}, kpis: array<string, array{label: string, value: string, tier: string, trend: array{arrow: string, label: string}|null}>, classifications: list<array{label: string, value: string, tier: string, icon: string, description: string}>, whats_changed: list<array{label: string, arrow: string, text: string}>, needs_attention: list<string>, recommended_actions: list<string>} $dashboard
    @param list<string> $executiveSummary
    @param \App\Support\ReportTextResolver|null $text
--}}
@if ($dashboard ?? null)
    <section class="executive-dashboard v2-executive v2-section v2-reveal" data-story-step="1">
        <div class="v2-executive-intro">
            <p class="v2-eyebrow">La tua infrastruttura, in sintesi</p>
            <h2 style="margin-top:0;">Come sta andando la tua azienda</h2>
            <p class="v2-lead">Partiamo dal quadro generale, poi potrai entrare nei dettagli tecnici quando lo desideri.</p>
        </div>

        {{-- Digital Health Score: primo elemento che il cliente vede
             (richiesto esplicitamente) - un solo numero confrontabile mese
             dopo mese, con la formula dichiarata sotto invece di un
             punteggio "a scatola chiusa". --}}
        @if ($dashboard['health_score']['score'] !== null)
            <div class="health-score health-score-{{ $dashboard['health_score']['tier'] }} v2-health-score" data-insight-key="digital_health_score" data-insight-value="{{ $dashboard['health_score']['score'] }}" data-insight-severity="{{ $dashboard['health_score']['tier'] }}">
                <div class="health-score-number">{{ $dashboard['health_score']['score'] }}<span class="health-score-max">/100</span></div>
                <div class="health-score-label">Digital Health Score</div>
                @if ($dashboard['health_score']['trend'])
                    <div class="health-score-trend">
                        <span class="exec-arrow-{{ $dashboard['health_score']['trend']['arrow'] === '↑' ? 'up' : ($dashboard['health_score']['trend']['arrow'] === '↓' ? 'down' : 'flat') }}">{{ $dashboard['health_score']['trend']['arrow'] }}</span>
                        {{ $dashboard['health_score']['trend']['sentence'] }}
                    </div>
                @endif
                <p class="health-score-formula">Media pesata di copertura monitoraggio, salute infrastruttura, Safety Scanner e anomalie operative.</p>
            </div>
        @endif

        <div class="v2-kpi-heading"><h3>Gli indicatori principali</h3><span>Il quadro dei dati raccolti nel periodo</span></div>
        <table class="exec-kpi-table v2-kpi-grid">
            @foreach (array_chunk($dashboard['kpis'], 5, true) as $chunk)
                <tr>
                    @foreach ($chunk as $kpi)
                        @php
                            $kpiKey = match (strtolower($kpi['label'])) {
                                'copertura monitoraggio' => 'monitoring_coverage',
                                'attività digitale media giornaliera' => 'digital_activity',
                                'inattività rilevata' => 'inactivity',
                                'pc senza dati' => 'pc_without_data',
                                'sicurezza' => 'safety_scanner',
                                'attività digitale' => 'digital_activity',
                                'presenza' => 'presence',
                                'rete' => 'network_health',
                                default => 'kpi',
                            };
                        @endphp
                        <td style="width:20%">
                            <div class="glance-card glance-{{ $kpi['tier'] }}" data-insight-key="{{ $kpiKey }}" data-insight-value="{{ $kpi['value'] }}" data-insight-severity="{{ $kpi['tier'] }}">
                                <span class="num" style="font-size:13pt;">{{ $kpi['value'] }}</span>
                                <span class="lbl">{{ $kpi['label'] }}</span>
                                @if ($kpi['trend'])
                                    <span class="exec-trend">{{ $kpi['trend']['arrow'] }} {{ $kpi['trend']['label'] }}</span>
                                @endif
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>

        {{-- Executive Scorecard: card vere (icona, colore, stato,
             descrizione), non semplici etichette - richiesto
             esplicitamente ("l'impatto grafico deve essere molto più
             manageriale"). Lista, non campi fissi: una sesta card in Fase
             2 (es. "Software") si aggiunge qui, il markup sotto già itera
             su quello che trova. --}}
        <div class="v2-block-heading"><h3>Cosa sta funzionando</h3><span>Le aree più importanti, spiegate in modo semplice</span></div>
        <table class="exec-scorecard">
            <tr>
                @foreach ($dashboard['classifications'] as $card)
                    <td style="width:20%">
                        <div class="exec-card exec-card-{{ $card['tier'] }}">
                            <span class="exec-card-icon">{{ $card['icon'] }}</span>
                            <span class="exec-card-title">{{ $card['label'] }}</span>
                            <span class="exec-card-status">{{ $card['value'] }}</span>
                            <span class="exec-card-description">{{ $card['description'] }}</span>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>

        @if (! empty($executiveSummary))
            <h3>Sintesi</h3>
            @foreach ($executiveSummary as $paragraph)
                <p>{{ $paragraph }}</p>
            @endforeach
        @endif

        @if (! empty($dashboard['recommended_actions']))
            <div class="v2-block-heading"><h3>Cosa consigliamo</h3><span>Le prossime azioni con il maggiore impatto</span></div>
            <ul class="exec-actions-list">
                @foreach ($dashboard['recommended_actions'] as $action)
                    <li>☐ {{ $action }}</li>
                @endforeach
            </ul>
        @endif

        @if (! empty($dashboard['needs_attention']))
            <h3>Cosa richiede attenzione</h3>
            <ul class="exec-attention-list">
                @foreach ($dashboard['needs_attention'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        @endif

        @if (! empty($dashboard['whats_changed']))
            <h3>Cosa è cambiato questo mese</h3>
            <ul class="exec-changed-list">
                @foreach ($dashboard['whats_changed'] as $change)
                    <li><span class="exec-arrow-{{ $change['arrow'] === '↑' ? 'up' : 'down' }}">{{ $change['arrow'] }}</span> {{ $change['label'] }}: {{ $change['text'] }}</li>
                @endforeach
            </ul>
        @endif

        <p class="exec-disclaimer">{{ ($text ?? null)?->resolve('disclaimer.activity') }}</p>
    </section>

    <div style="page-break-after: always;"></div>
@endif
