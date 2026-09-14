<?php

namespace App\Support;

use App\Models\MonitoringReport;
use Illuminate\Support\Collection;

/**
 * Fase 1 di "Wi-Fire Business Insight" (piano approvato il 10/09/2026): la
 * copertina direzionale del report, PRIMA delle sezioni tecniche esistenti
 * (mai toccate da questa classe - "prima la risposta, poi il dato
 * tecnico"). Calcola tutto AL VOLO dai campi fissi già presenti sul
 * MonitoringReport corrente e su quello del mese precedente dello stesso
 * cliente - nessuna tabella nuova, un solo report resta l'unica fonte di
 * verità (scelta esplicita per questa fase: una tabella storico dedicata
 * si valuterà in Fase 2 solo se servirà davvero per performance o grafici
 * pluriennali).
 *
 * Ogni KPI qui è un DATO OGGETTIVO o un INDICATORE DERIVATO da dati
 * oggettivi - mai un giudizio sulla produttività individuale (vedi
 * ExecutiveSummaryBuilder per lo stesso principio applicato al testo).
 */
class ExecutiveDashboardBuilder
{
    public function __construct(
        private readonly ReportTextResolver $text,
        private readonly FormulaManager $formulas,
        private readonly VariableManager $variables,
    ) {}

    /**
     * @return array{
     *     health_score: array{score: int|null, tier: string, trend: array{arrow: string, sentence: string}|null},
     *     kpis: array<string, array{label: string, value: string, tier: string, trend: array{arrow: string, label: string}|null}>,
     *     classifications: list<array{label: string, value: string, tier: string, icon: string, description: string}>,
     * }
     */
    public function build(MonitoringReport $report, bool $digitalActivityEnabled = true): array
    {
        $previous = $this->previousReportFor($report);
        $current = $this->rawKpis($report, $digitalActivityEnabled);
        $previousRaw = $previous ? $this->rawKpis($previous, $digitalActivityEnabled) : null;

        $currentScore = $this->formulas->digitalHealthScore($current);
        $previousScore = $previousRaw ? $this->formulas->digitalHealthScore($previousRaw) : null;

        // 'info' (blu, nuovo - richiesto esplicitamente): dato disponibile
        // e neutro, non un giudizio positivo/negativo - diverso da 'nd'
        // (dato davvero mancante). Un conteggio di PC o una fascia oraria
        // non sono "buoni" o "cattivi" in sé, solo informativi.
        $kpis = [
            'total_pcs' => $this->kpi('PC monitorati', (string) $current['total'], 'info', $current['total'], $previousRaw['total'] ?? null, decimals: 0),
            'communicating_pcs' => $this->kpi('PC correttamente comunicanti', (string) $current['communicating'], 'info', $current['communicating'], $previousRaw['communicating'] ?? null, decimals: 0),
            'coverage' => $this->kpi('Copertura monitoraggio', $this->formatPercent($current['coverage']), $this->formulas->coverageTier($current['coverage']), $current['coverage'], $previousRaw['coverage'] ?? null, unit: '%'),
            'daily_activity' => $this->kpi('Attività digitale media giornaliera', $current['daily_activity_minutes'] !== null ? $this->formatMinutes($current['daily_activity_minutes']) : 'N/D', $current['daily_activity_minutes'] !== null ? 'info' : 'nd', $current['daily_activity_minutes'], $previousRaw['daily_activity_minutes'] ?? null, unit: 'm'),
            'operating_window' => $this->kpi('Fascia operativa media', $current['window_from'] && $current['window_to'] ? "{$current['window_from']} – {$current['window_to']}" : 'N/D', $current['window_from'] ? 'info' : 'nd', null, null),
            'inactivity_rate' => $this->kpi('Inattività rilevata', $current['inactivity_rate'] !== null ? $this->formatPercent($current['inactivity_rate']) : 'N/D', $current['inactivity_rate'] !== null ? 'info' : 'nd', $current['inactivity_rate'], $previousRaw['inactivity_rate'] ?? null, unit: '%'),
            'users_with_anomalies' => $this->kpi('Utenti con anomalie', (string) $current['users_with_anomalies'], $current['users_with_anomalies'] > 0 ? 'medium' : 'ok', $current['users_with_anomalies'], $previousRaw['users_with_anomalies'] ?? null, decimals: 0),
            'critical_pcs' => $this->kpi('PC con criticità tecniche', (string) $current['critical'], $current['critical'] > 0 ? 'critical' : 'ok', $current['critical'], $previousRaw['critical'] ?? null, decimals: 0),
            'no_data_pcs' => $this->kpi('PC senza dati', (string) $current['nd'], $current['nd'] > 0 ? 'medium' : 'ok', $current['nd'], $previousRaw['nd'] ?? null, decimals: 0),
            'safety_scanner' => $this->kpi('Safety Scanner', $this->safetyScannerLabel($current['safety_scanner']), $this->formulas->safetyTier($current['safety_scanner']), null, null),
        ];

        $classifications = [
            ['label' => $this->text->resolve('scorecard.operations.title'), ...$this->operationsClassification($current)],
            ['label' => $this->text->resolve('scorecard.health.title'), ...$this->healthClassification($current)],
            ['label' => $this->text->resolve('scorecard.coverage.title'), ...$this->coverageClassification($current)],
            ['label' => $this->text->resolve('scorecard.security.title'), ...$this->securityClassification($current)],
            ['label' => $this->text->resolve('scorecard.anomalies.title'), ...$this->anomaliesClassification($current)],
        ];

        // Sezione "Attività utenti" disattivata (configurazione a sezioni,
        // chiave "digital_activity"): niente dato utente deve comparire,
        // non solo nel riquadro/modal dedicati ma anche qui, nella
        // copertina direzionale sempre visibile - non un semplice "N/D"
        // (il KPI/la card sparisce del tutto, come richiesto esplicitamente).
        if (! $digitalActivityEnabled) {
            unset($kpis['daily_activity'], $kpis['operating_window'], $kpis['inactivity_rate'], $kpis['users_with_anomalies']);
            $hiddenLabels = [$this->text->resolve('scorecard.operations.title'), $this->text->resolve('scorecard.anomalies.title')];
            $classifications = array_values(array_filter($classifications, fn (array $card): bool => ! in_array($card['label'], $hiddenLabels, true)));
        }

        return [
            // Fase 1, revisione 10/09/2026: primo elemento che il cliente
            // vede, sopra a tutto il resto - una valutazione complessiva,
            // non un dato isolato, con formula TRASPARENTE (vedi
            // healthScore()) invece di un numero indecifrabile.
            'health_score' => [
                'score' => $currentScore['score'],
                'tier' => $currentScore['tier'],
                'trend' => $this->overallTrend($currentScore, $previousScore),
            ],
            'kpis' => $kpis,
            // Lista, non campi fissi: aggiungere una sesta card in Fase 2
            // (es. "Software" o "AI Adoption") significa aggiungere un
            // elemento qui, il partial che le disegna già itera su
            // quello che trova - nessuna riscrittura della vista.
            'classifications' => $classifications,
            'whats_changed' => $this->whatsChanged($kpis),
            'needs_attention' => $this->needsAttention($current),
            'recommended_actions' => $this->recommendedActions($current),
        ];
    }

    /**
     * Indicatore complessivo unico (richiesto esplicitamente: "voglio
     * anche un indicatore complessivo", oltre ai delta dei singoli KPI) -
     * confronta il punteggio di quest'anno con quello del periodo
     * precedente, non un singolo KPI isolato.
     *
     * @param  array{score: int|null, tier: string}  $current
     * @param  array{score: int|null, tier: string}|null  $previous
     * @return array{arrow: string, sentence: string}|null
     */
    private function overallTrend(array $current, ?array $previous): ?array
    {
        if ($current['score'] === null || $previous === null || $previous['score'] === null) {
            return null;
        }

        $delta = $current['score'] - $previous['score'];

        return match (true) {
            $delta >= 3 => ['arrow' => '↑', 'sentence' => $this->text->resolve('health_score.trend_up')],
            $delta <= -3 => ['arrow' => '↓', 'sentence' => $this->text->resolve('health_score.trend_down')],
            default => ['arrow' => '→', 'sentence' => $this->text->resolve('health_score.trend_stable')],
        };
    }

    /**
     * "Azioni consigliate" (richiesto esplicitamente come sezione a sé,
     * non solo descrizione del problema) - stesse informazioni già
     * disponibili di needsAttention(), riformulate come azione da fare
     * invece che come segnalazione. Nessun dettaglio per singolo PC per
     * ora (richiesto esplicitamente di non servirci ancora - Fase 5).
     *
     * @return list<string>
     */
    private function recommendedActions(array $current): array
    {
        $actions = [];
        if ($current['nd'] > 0) {
            $actions[] = $this->text->resolve('recommended_action.no_data');
        }
        if ($current['critical'] > 0) {
            $actions[] = $this->text->resolve($current['critical'] === 1 ? 'recommended_action.critical_one' : 'recommended_action.critical_many');
        }
        if ($current['safety_scanner'] === 'critical') {
            $actions[] = $this->text->resolve('recommended_action.security');
        }
        if ($current['users_with_anomalies'] > 0) {
            $actions[] = $this->text->resolve('recommended_action.anomalies');
        }

        return $actions;
    }

    /**
     * "Cosa è cambiato questo mese" - solo i KPI che hanno davvero un
     * confronto col periodo precedente (report del mese prima esistente) E
     * una variazione diversa da zero, altrimenti la lista sarebbe piena di
     * "invariato" poco utile.
     *
     * @return list<array{label: string, arrow: string, text: string}>
     */
    private function whatsChanged(array $kpis): array
    {
        $changed = [];
        foreach ($kpis as $kpi) {
            if ($kpi['trend'] !== null && $kpi['trend']['arrow'] !== '→') {
                $changed[] = ['label' => $kpi['label'], 'arrow' => $kpi['trend']['arrow'], 'text' => $kpi['trend']['label']];
            }
        }

        return $changed;
    }

    /**
     * "Cosa richiede attenzione" - solo le voci per cui abbiamo davvero un
     * conteggio strutturato (i dettagli per singolo PC, es. "1 PC con disco
     * sotto il 20%", richiedono un dato che l'attuale pc_status_summary non
     * porta ancora - Fase 2/5 del piano, non qui).
     *
     * @return list<string>
     */
    private function needsAttention(array $current): array
    {
        $items = [];
        if ($current['nd'] > 0) {
            $items[] = $this->text->resolve($current['nd'] === 1 ? 'needs_attention.no_data_one' : 'needs_attention.no_data_many', $this->variables->missingPcs($current['nd']));
        }
        if ($current['critical'] > 0) {
            $items[] = $this->text->resolve($current['critical'] === 1 ? 'needs_attention.critical_one' : 'needs_attention.critical_many', $this->variables->criticalPcs($current['critical']));
        }
        if ($current['users_with_anomalies'] > 0) {
            $items[] = $this->text->resolve($current['users_with_anomalies'] === 1 ? 'needs_attention.anomalies_one' : 'needs_attention.anomalies_many', $this->variables->anomalyCount($current['users_with_anomalies']));
        }
        if ($current['safety_scanner'] === 'critical') {
            $items[] = $this->text->resolve('needs_attention.security_critical');
        }

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function rawKpis(MonitoringReport $report, bool $digitalActivityEnabled = true): array
    {
        $pc = $report->pc_status_summary ?? [];
        $total = (int) ($pc['total'] ?? 0);
        $nd = (int) ($pc['nd'] ?? 0);
        $communicating = max(0, $total - $nd);

        // Sezione "Attività utenti" disattivata: nessun dato individuale
        // entra nel calcolo, come se le sessioni non ci fossero - i dati
        // grezzi RESTANO nel report (presence_summary/activity_summary non
        // vengono toccati), solo non usati qui.
        $presence = $digitalActivityEnabled ? collect($report->presence_summary ?? []) : collect();
        $days = $presence->flatMap(fn (array $user) => $user['days'] ?? []);

        return [
            'total' => $total,
            'communicating' => $communicating,
            'critical' => (int) ($pc['critical'] ?? 0),
            'nd' => $nd,
            'coverage' => $total > 0 ? round(($communicating / $total) * 100, 1) : null,
            'daily_activity_minutes' => $digitalActivityEnabled ? $this->activityMinutesPerDay($report) : null,
            'window_from' => $this->averageTimeOfDay($days->pluck('first_login')),
            'window_to' => $this->averageTimeOfDay($days->pluck('last_logout')),
            'inactivity_rate' => $this->inactivityRate($days),
            'users_with_anomalies' => $presence->where('quality_tier', 'critical')->count(),
            'safety_scanner' => $this->safetyScannerStatus($report),
        ];
    }

    private function activityMinutesPerDay(MonitoringReport $report): ?float
    {
        $average = $report->activity_summary['average'] ?? null;

        return $average === null ? null : round(((float) $average) * 60, 0);
    }

    /**
     * @param  Collection<int, mixed>  $values  stringhe "H:i" o "-"
     */
    private function averageTimeOfDay(Collection $values): ?string
    {
        $minutes = $values
            ->filter(fn ($value) => is_string($value) && $value !== '-' && str_contains($value, ':'))
            ->map(function (string $value): int {
                [$hours, $minutes] = explode(':', $value);

                return ((int) $hours) * 60 + (int) $minutes;
            });

        if ($minutes->isEmpty()) {
            return null;
        }

        $avgMinutes = (int) round($minutes->avg());

        return sprintf('%02d:%02d', intdiv($avgMinutes, 60), $avgMinutes % 60);
    }

    /**
     * Percentuale di tempo NON coperto da attività rilevata, dentro la
     * fascia operativa osservata (somma inattività / somma inattività+attività
     * su tutte le giornate rilevate di tutti gli utenti) - un indicatore
     * DERIVATO, non un dato grezzo: va sempre presentato come stima.
     *
     * @param  Collection<int, array<string, mixed>>  $days
     */
    private function inactivityRate(Collection $days): ?float
    {
        $totalWorked = 0;
        $totalInactive = 0;
        foreach ($days as $day) {
            $totalWorked += $this->minutesFromLabel($day['worked'] ?? null);
            $totalInactive += $this->minutesFromLabel($day['inactivity'] ?? null);
        }

        $span = $totalWorked + $totalInactive;

        return $span > 0 ? round(($totalInactive / $span) * 100, 1) : null;
    }

    /**
     * "2h 30m"/"45m" (vedi WindowsHostReportRenderer::formatMinutes()) -> minuti.
     */
    private function minutesFromLabel(?string $label): int
    {
        if ($label === null) {
            return 0;
        }

        $hours = 0;
        $minutes = 0;
        if (preg_match('/(\d+)h/', $label, $match)) {
            $hours = (int) $match[1];
        }
        if (preg_match('/(\d+)m/', $label, $match)) {
            $minutes = (int) $match[1];
        }

        return $hours * 60 + $minutes;
    }

    /**
     * @return 'ok'|'warning'|'critical'|'nd'
     */
    private function safetyScannerStatus(MonitoringReport $report): string
    {
        $days = collect($report->security_scan_summary ?? []);
        if ($days->isEmpty()) {
            return 'nd';
        }

        $findings = $days->flatMap(fn (array $day) => $day['findings'] ?? []);
        if ($findings->isEmpty()) {
            return 'ok';
        }

        return $findings->contains(fn (array $finding) => ! ($finding['resolved'] ?? false)) ? 'critical' : 'warning';
    }

    private function safetyScannerLabel(string $status): string
    {
        return match ($status) {
            'ok' => $this->text->resolve('scorecard.security.ok.value'),
            'warning' => $this->text->resolve('scorecard.security.medium.value'),
            'critical' => $this->text->resolve('scorecard.security.critical.value'),
            default => $this->text->resolve('scorecard.security.nd.value'),
        };
    }

    /**
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function operationsClassification(array $current): array
    {
        return $this->scorecardEntry('operations', $this->formulas->operationsTier($current['communicating'], $current['users_with_anomalies']));
    }

    /**
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function healthClassification(array $current): array
    {
        return $this->scorecardEntry('health', $this->formulas->infrastructureHealthTier($current['total'], $current['critical']));
    }

    /**
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function coverageClassification(array $current): array
    {
        return $this->scorecardEntry('coverage', $this->formulas->coverageTier($current['coverage']));
    }

    /**
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function securityClassification(array $current): array
    {
        return $this->scorecardEntry('security', $this->formulas->safetyTier($current['safety_scanner']));
    }

    /**
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function anomaliesClassification(array $current): array
    {
        $count = $current['users_with_anomalies'];

        return $this->scorecardEntry('anomalies', $this->formulas->anomaliesTier($count), $this->variables->anomalyCount($count));
    }

    /**
     * Una card della Executive Scorecard: titolo/valore/descrizione
     * arrivano da ReportTextResolver (personalizzabili dal gestionale,
     * sezione 8 del piano - "titolo, descrizione, colore, icona, soglie,
     * testo mostrato"), il codice decide solo QUALE tier è corretto per i
     * dati di questo periodo. L'icona resta legata al tier (colore/forma
     * fanno parte del design system, non del linguaggio) - stessa idea di
     * metricCell() in WindowsHostReportRenderer.
     *
     * @param  array<string, mixed>  $vars
     * @return array{value: string, tier: string, icon: string, description: string}
     */
    private function scorecardEntry(string $group, string $tier, array $vars = []): array
    {
        return [
            'value' => $this->text->resolve("scorecard.{$group}.{$tier}.value", $vars),
            'tier' => $tier,
            'icon' => $this->iconFor($tier),
            'description' => $this->text->resolve("scorecard.{$group}.{$tier}.description", $vars),
        ];
    }

    /**
     * Icona testuale (nessuna dipendenza esterna, compatibile con la
     * stampa) associata ad ogni tier - riusata da tutte le classificazioni
     * della Executive Scorecard.
     */
    private function iconFor(string $tier): string
    {
        return match ($tier) {
            'ok' => '✓',
            'medium' => '⚠',
            'critical' => '✕',
            'info' => 'ℹ',
            default => '–',
        };
    }

    /**
     * @return array{label: string, value: string, tier: string, trend: array{arrow: string, label: string}|null}
     */
    private function kpi(string $label, string $value, string $tier, int|float|null $current, int|float|null $previous, int $decimals = 1, string $unit = ''): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'tier' => $tier,
            'trend' => $this->trend($current, $previous, $decimals, $unit),
        ];
    }

    /**
     * @return array{arrow: string, label: string}|null
     */
    private function trend(int|float|null $current, int|float|null $previous, int $decimals, string $unit): ?array
    {
        if ($current === null || $previous === null) {
            return null;
        }

        $delta = round($current - $previous, $decimals);
        if ($delta == 0.0) {
            return ['arrow' => '→', 'label' => $this->text->resolve('trend.unchanged')];
        }

        $arrow = $delta > 0 ? '↑' : '↓';
        $percent = $previous != 0 ? round((($current - $previous) / abs($previous)) * 100, 1) : null;
        $deltaLabel = ($delta > 0 ? '+' : '').number_format($delta, $decimals, ',', '.').$unit;
        $percentLabel = $percent !== null ? ' ('.($percent > 0 ? '+' : '').number_format($percent, 1, ',', '.').'%)' : '';

        return ['arrow' => $arrow, 'label' => $this->text->resolve('trend.changed', $this->variables->kpiTrend($deltaLabel, $percentLabel))];
    }

    private function formatPercent(?float $value): string
    {
        return $value === null ? 'N/D' : number_format($value, 1, ',', '.').'%';
    }

    private function formatMinutes(float $minutes): string
    {
        $minutes = (int) round($minutes);
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        return $hours > 0 ? "{$hours}h {$remaining}m" : "{$remaining}m";
    }

    private function previousReportFor(MonitoringReport $report): ?MonitoringReport
    {
        return MonitoringReport::query()
            ->where('customer_id', $report->customer_id)
            ->where('period_start', '<', $report->period_start)
            ->orderByDesc('period_start')
            ->first();
    }
}
