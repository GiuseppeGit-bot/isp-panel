<?php

namespace App\Support;

/**
 * Sprint di consolidamento interno pre Fase 2 ("Business Insight Engine
 * v1.0", 10/09/2026): le formule/soglie che decidono un punteggio o un
 * tier (Digital Health Score, tier di copertura, salute infrastruttura,
 * Safety Scanner, anomalie operative) vivevano come metodi privati sparsi
 * dentro ExecutiveDashboardBuilder - qui centralizzate in UNA classe, pura
 * (solo scalari/array in ingresso, nessuna dipendenza da Eloquent o da
 * ReportTextResolver), così un domani un secondo documento può riusarle
 * senza passare da ExecutiveDashboardBuilder.
 *
 * Nessun comportamento cambiato in questo sprint: ogni formula qui dentro
 * è lo stesso codice, spostato 1:1, non riscritto.
 */
class FormulaManager
{
    /**
     * Digital Health Score: un solo numero 0-100, media pesata trasparente
     * di 4 componenti già derivati da dati oggettivi:
     * - copertura monitoraggio (25%) - quanti PC comunicano davvero;
     * - salute infrastruttura (30%, il peso più alto: un PC critico è il
     *   segnale più concreto di un problema reale);
     * - Safety Scanner (25%) - 'nd' (mai configurato) pesa come "80", una
     *   penalità lieve invece di trattarlo come un problema vero o come un
     *   voto pieno: non sappiamo, ma non è la stessa cosa di "sappiamo ed
     *   è pulito";
     * - anomalie operative (20%) - quota di utenti con qualità "da
     *   verificare" sul totale comunicante.
     *
     * @param  array{total: int, communicating: int, critical: int, coverage: float|null, safety_scanner: string, users_with_anomalies: int}  $raw
     * @return array{score: int|null, tier: string}
     */
    public function digitalHealthScore(array $raw): array
    {
        if ($raw['total'] === 0) {
            return ['score' => null, 'tier' => 'nd'];
        }

        $coverageComponent = $raw['coverage'] ?? 100.0;
        $criticalRate = $raw['total'] > 0 ? $raw['critical'] / $raw['total'] : 0.0;
        $healthComponent = max(0.0, 100 - min(100, $criticalRate * 300));
        $safetyComponent = match ($raw['safety_scanner']) {
            'ok' => 100.0,
            'warning' => 60.0,
            'critical' => 20.0,
            default => 80.0,
        };
        $anomalyRate = $raw['communicating'] > 0 ? $raw['users_with_anomalies'] / $raw['communicating'] : 0.0;
        $anomaliesComponent = max(0.0, 100 - min(100, $anomalyRate * 200));

        $score = (int) round(
            $coverageComponent * 0.25
            + $healthComponent * 0.30
            + $safetyComponent * 0.25
            + $anomaliesComponent * 0.20
        );

        return [
            'score' => $score,
            'tier' => match (true) {
                $score >= 85 => 'ok',
                $score >= 60 => 'medium',
                default => 'critical',
            },
        ];
    }

    /**
     * @return 'ok'|'medium'|'critical'|'nd'
     */
    public function coverageTier(?float $coverage): string
    {
        return match (true) {
            $coverage === null => 'nd',
            $coverage >= 90 => 'ok',
            $coverage >= 75 => 'medium',
            default => 'critical',
        };
    }

    /**
     * Tier della card "Salute infrastruttura PC": quota di PC con
     * criticità tecniche sul totale monitorato.
     *
     * @return 'ok'|'medium'|'critical'|'nd'
     */
    public function infrastructureHealthTier(int $total, int $critical): string
    {
        if ($total === 0) {
            return 'nd';
        }

        $criticalRate = $critical / $total;

        return match (true) {
            $criticalRate <= 0.0 => 'ok',
            $criticalRate < 0.1 => 'medium',
            default => 'critical',
        };
    }

    /**
     * Tier del "Livello di Attività Digitale": quota di utenti con
     * attività digitale anomala sul totale comunicante.
     *
     * @return 'ok'|'medium'|'critical'
     */
    public function operationsTier(int $communicating, int $usersWithAnomalies): string
    {
        $total = max(1, $communicating);
        $anomalyRate = $usersWithAnomalies / $total;

        return match (true) {
            $anomalyRate <= 0.0 => 'ok',
            $anomalyRate < 0.35 => 'medium',
            default => 'critical',
        };
    }

    /**
     * Tier del Safety Scanner - condiviso dalla card KPI e dalla card
     * scorecard "Sicurezza endpoint" (prima duplicato come match()
     * identico in due punti diversi di ExecutiveDashboardBuilder).
     *
     * @param  'ok'|'warning'|'critical'|'nd'  $status
     * @return 'ok'|'medium'|'critical'|'nd'
     */
    public function safetyTier(string $status): string
    {
        return match ($status) {
            'ok' => 'ok',
            'warning' => 'medium',
            'critical' => 'critical',
            default => 'nd',
        };
    }

    /**
     * Tier della card "Anomalie operative": presenza o assenza di utenti
     * con qualità "da verificare" nel periodo.
     *
     * @return 'ok'|'medium'
     */
    public function anomaliesTier(int $usersWithAnomalies): string
    {
        return $usersWithAnomalies > 0 ? 'medium' : 'ok';
    }
}
