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
{{--
    Correzione Business Insight V2 (15/09/2026, richiesto esplicitamente,
    "deve essere un sito, non un documento lungo"): la home ora mostra SOLO
    il Digital Health Score - testo introduttivo, KPI direzionali e
    scorecard "Cosa sta funzionando" non sono più un blocco fisso sotto di
    esso. Il codice che li calcola/renderizza resta qui sotto ma non è più
    incluso nella home (vedi print.blade.php, che include solo l'estratto
    Digital Health Score di questo file) - nessun dato è stato cancellato,
    solo non più mostrato come sezione separata in home.
--}}
@if ($dashboard ?? null)
    <section class="executive-dashboard v2-executive v2-section v2-reveal" data-story-step="1">
        {{-- Digital Health Score: primo elemento che il cliente vede
             (richiesto esplicitamente) - un solo numero confrontabile mese
             dopo mese, con la formula dichiarata sotto invece di un
             punteggio "a scatola chiusa". --}}
        @if ($dashboard['health_score']['score'] !== null)
            <div class="health-score health-score-{{ $dashboard['health_score']['tier'] }} v2-health-score" data-insight-key="digital_health_score" data-insight-value="{{ $dashboard['health_score']['score'] }}" data-insight-severity="{{ $dashboard['health_score']['tier'] }}">
                <div class="health-score-number v2-health-score-number" data-target="{{ $dashboard['health_score']['score'] }}">{{ $dashboard['health_score']['score'] }}<span class="health-score-max">/100</span></div>
                <div class="health-score-label">Digital Health Score</div>
                @if ($dashboard['health_score']['trend'])
                    <div class="health-score-trend">
                        <span class="exec-arrow-{{ $dashboard['health_score']['trend']['arrow'] === '↑' ? 'up' : ($dashboard['health_score']['trend']['arrow'] === '↓' ? 'down' : 'flat') }}">{{ $dashboard['health_score']['trend']['arrow'] }}</span>
                        {{ $dashboard['health_score']['trend']['sentence'] }}
                    </div>
                @endif
                <p class="health-score-formula">{{ ($text ?? null)?->resolve('health_score.formula') ?? 'Media pesata di copertura monitoraggio, salute infrastruttura, Safety Scanner e anomalie operative.' }}</p>
            </div>
        @endif
    </section>
@endif
