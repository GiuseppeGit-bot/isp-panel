<?php

namespace App\Support;

use App\Models\MonitoringReport;

/**
 * Testo direzionale in cima al report ("Nel periodo analizzato...") -
 * completamente deterministico, a regole, MAI generato da un modello
 * linguistico: nessuna chiamata esterna, nessun costo per report, stesso
 * input -> stesso testo sempre, nessuna frase che il sistema non può
 * giustificare con un dato realmente presente nel MonitoringReport (vedi
 * piano "Wi-Fire Business Insight" approvato il 10/09/2026, sezione 6).
 *
 * Architettura a BLOCCHI INDIPENDENTI (richiesto esplicitamente): ogni
 * paragrafo è un metodo a sé, che decide da solo se ha qualcosa da dire
 * (torna null se i dati per quel blocco non ci sono) - aggiungere un nuovo
 * paragrafo in futuro (AI Adoption, software inutilizzati, backup,
 * vulnerabilità...) significa aggiungere un nuovo metodo e una riga in
 * build(), senza toccare gli altri blocchi.
 *
 * Il CONTENUTO dei paragrafi non è qui dentro (sezione 8 del piano,
 * richiesto esplicitamente): ogni metodo decide SOLO quale chiave
 * mostrare e quali variabili passare - il testo vero viene da
 * ReportTextResolver (gestionale se personalizzato, altrimenti
 * ReportMessageDefaults).
 */
class ExecutiveSummaryBuilder
{
    public function __construct(
        private readonly ReportTextResolver $text,
        private readonly VariableManager $variables,
    ) {}

    /**
     * @param  array<string, mixed>  $kpis  da ExecutiveDashboardBuilder::build()['kpis']
     * @return list<string> paragrafi già pronti per la stampa, in ordine
     */
    public function build(MonitoringReport $report, array $kpis): array
    {
        $blocks = [
            $this->generalStatus($kpis),
            $this->operations($kpis),
            $this->pcHealth($kpis),
            $this->security($kpis),
            $this->trend($kpis),
            $this->recommendedActions($kpis),
        ];

        return array_values(array_filter($blocks, fn (?string $block) => $block !== null));
    }

    private function generalStatus(array $kpis): ?string
    {
        $total = $kpis['total_pcs']['value'] ?? null;
        $communicating = $kpis['communicating_pcs']['value'] ?? null;
        $nd = (int) ($kpis['no_data_pcs']['value'] ?? 0);
        if ($total === null) {
            return null;
        }

        $sentence = $this->text->resolve('executive_summary.general_status', $this->variables->pcCoverage($total, $communicating));
        if ($nd > 0) {
            $sentence .= $this->text->resolve($nd === 1 ? 'executive_summary.general_status_nd_one' : 'executive_summary.general_status_nd_many', $this->variables->missingPcs($nd));
        }

        return $sentence;
    }

    private function operations(array $kpis): ?string
    {
        $activity = $kpis['daily_activity']['value'] ?? null;
        $inactivity = $kpis['inactivity_rate']['value'] ?? null;
        if ($activity === null || $activity === 'N/D') {
            return null;
        }

        if ($inactivity !== null && $inactivity !== 'N/D') {
            return $this->text->resolve('executive_summary.operations_with_inactivity', $this->variables->digitalActivityWithInactivity($activity, $inactivity));
        }

        return $this->text->resolve('executive_summary.operations', $this->variables->digitalActivity($activity));
    }

    private function pcHealth(array $kpis): ?string
    {
        $critical = (int) ($kpis['critical_pcs']['value'] ?? 0);

        return match (true) {
            $critical === 0 => $this->text->resolve('executive_summary.pc_health_ok'),
            $critical === 1 => $this->text->resolve('executive_summary.pc_health_one'),
            default => $this->text->resolve('executive_summary.pc_health_many', $this->variables->criticalPcs($critical)),
        };
    }

    private function security(array $kpis): ?string
    {
        return match ($kpis['safety_scanner']['tier'] ?? 'nd') {
            'ok' => $this->text->resolve('executive_summary.security_ok'),
            'medium' => $this->text->resolve('executive_summary.security_warning'),
            'critical' => $this->text->resolve('executive_summary.security_critical'),
            default => null,
        };
    }

    private function trend(array $kpis): ?string
    {
        $activityTrend = $kpis['daily_activity']['trend'] ?? null;
        $anomaliesTrend = $kpis['users_with_anomalies']['trend'] ?? null;
        if ($activityTrend === null && $anomaliesTrend === null) {
            return null;
        }

        $parts = [];
        if ($activityTrend !== null) {
            $parts[] = $this->text->resolve('executive_summary.trend_activity_part', $this->variables->delta($activityTrend['label']));
        }
        if ($anomaliesTrend !== null) {
            $parts[] = $this->text->resolve('executive_summary.trend_anomalies_part', $this->variables->delta($anomaliesTrend['label']));
        }

        return $this->text->resolve('executive_summary.trend', $this->variables->trendParts(implode('; ', $parts)));
    }

    private function recommendedActions(array $kpis): ?string
    {
        $actions = [];
        $nd = (int) ($kpis['no_data_pcs']['value'] ?? 0);
        if ($nd > 0) {
            $actions[] = $this->text->resolve('executive_summary.action_verify_no_data');
        }
        $critical = (int) ($kpis['critical_pcs']['value'] ?? 0);
        if ($critical > 0) {
            $actions[] = $this->text->resolve('executive_summary.action_check_critical');
        }
        if (($kpis['safety_scanner']['tier'] ?? null) === 'critical') {
            $actions[] = $this->text->resolve('executive_summary.action_resolve_security');
        }

        if ($actions === []) {
            return null;
        }

        return $this->text->resolve('executive_summary.recommended_actions', $this->variables->actionsList(implode('; ', $actions)));
    }
}
