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
            <div class="health-score health-score-{{ $dashboard['health_score']['tier'] }} v2-health-score" data-insight-key="digital_health_score" data-insight-value="{{ $dashboard['health_score']['score'] }}" data-insight-severity="{{ $dashboard['health_score']['tier'] }}" data-insight-target="#kpi-summary">
                <div class="health-score-number v2-health-score-number" data-target="{{ $dashboard['health_score']['score'] }}">{{ $dashboard['health_score']['score'] }}<span class="health-score-max">/100</span></div>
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
        @php
            $directionalKpiKeys = ['coverage', 'daily_activity', 'inactivity_rate', 'users_with_anomalies', 'safety_scanner'];
            $directionalKpis = array_filter(
                $dashboard['kpis'],
                fn (array $kpi, string $key): bool => in_array($key, $directionalKpiKeys, true),
                ARRAY_FILTER_USE_BOTH
            );
        @endphp
        <table id="kpi-summary" class="exec-kpi-table v2-kpi-grid">
            @foreach (array_chunk($directionalKpis, 5, true) as $chunk)
                <tr>
                    @foreach ($chunk as $kpi)
                        @php
                            $kpiKey = match (strtolower($kpi['label'])) {
                                'copertura monitoraggio' => 'monitoring_coverage',
                                'attività digitale media giornaliera' => 'digital_activity',
                                'inattività rilevata' => 'inactivity',
                                'pc senza dati' => 'pc_without_data',
                                'utenti con anomalie' => 'users_with_anomalies',
                                'sicurezza' => 'safety_scanner',
                                'attività digitale' => 'digital_activity',
                                'presenza' => 'presence',
                                'rete' => 'network_health',
                                default => 'kpi',
                            };
                            // Ogni KPI importante porta a dove si vede CHI o
                            // COSA lo genera (richiesto esplicitamente,
                            // sprint tutele/tutorial V2 11/09/2026) - solo
                            // per le destinazioni che esistono davvero in
                            // questo report, altrimenti niente pulsante.
                            [$kpiTarget, $kpiFilter] = match ($kpiKey) {
                                'monitoring_coverage', 'pc_without_data' => ['#pc-without-data', null],
                                'inactivity' => ['#digital-activity-users', 'high-inactivity'],
                                'users_with_anomalies' => ['#digital-activity-users', 'anomalies'],
                                'safety_scanner' => ['#safety-scanner', null],
                                default => [null, null],
                            };
                        @endphp
                        <td style="width:20%">
                            <div class="glance-card glance-{{ $kpi['tier'] }}" data-insight-key="{{ $kpiKey }}" data-insight-value="{{ $kpi['value'] }}" data-insight-severity="{{ $kpi['tier'] }}" @if ($kpiTarget) data-insight-target="{{ $kpiTarget }}" @endif @if ($kpiFilter) data-insight-filter="{{ $kpiFilter }}" @endif>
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
        <p class="v2-data-note">{{ ($text ?? null)?->resolve('disclaimer.activity') }}</p>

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
                    @php
                        $areaLabel = strtolower($card['label']);
                        $areaTarget = match (true) {
                            str_contains($areaLabel, 'salute') => '#pc-health-table',
                            str_contains($areaLabel, 'copertura') => '#pc-without-data',
                            str_contains($areaLabel, 'sicurezza') => '#safety-scanner',
                            str_contains($areaLabel, 'attività') || str_contains($areaLabel, 'anomal') => '#digital-activity-users',
                            default => null,
                        };
                    @endphp
                    <td style="width:20%">
                        <div class="exec-card exec-card-{{ $card['tier'] }}" data-insight-key="executive_area" data-insight-value="{{ $card['label'] }}" data-insight-severity="{{ $card['tier'] }}" @if ($areaTarget) data-insight-target="{{ $areaTarget }}" @endif>
                            <span class="exec-card-icon">{{ $card['icon'] }}</span>
                            <span class="exec-card-title">{{ $card['label'] }}</span>
                            <span class="exec-card-status">{{ $card['value'] }}</span>
                            <span class="exec-card-description">{{ $card['description'] }}</span>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>

    </section>

@endif
