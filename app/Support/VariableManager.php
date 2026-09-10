<?php

namespace App\Support;

/**
 * Sprint di consolidamento interno pre Fase 2 ("Business Insight Engine
 * v1.0", 10/09/2026): catalogo unico dei segnaposto {variabile} usati nei
 * testi del report (vedi ReportTextResolver/ReportMessageDefaults) - prima
 * ogni builder costruiva l'array `['nome' => $valore]` inline, punto per
 * punto, senza un elenco centrale di quali variabili esistono e come si
 * chiamano. Qui ogni metodo corrisponde a uno o più segnaposto usati in
 * ReportMessageDefaults - i NOMI restano identici a prima (i template
 * personalizzati salvati in report_message_templates li referenziano per
 * nome, cambiarli romperebbe le personalizzazioni già scritte dal
 * gestionale).
 *
 * Nessun comportamento cambiato in questo sprint: stessi valori, stesse
 * chiavi, solo un punto solo da cui vengono costruiti.
 */
class VariableManager
{
    /** @return array{total: string, communicating: string} */
    public function pcCoverage(string $total, string $communicating): array
    {
        return ['total' => $total, 'communicating' => $communicating];
    }

    /** @return array{nd: int} */
    public function missingPcs(int $nd): array
    {
        return ['nd' => $nd];
    }

    /** @return array{critical: int} */
    public function criticalPcs(int $critical): array
    {
        return ['critical' => $critical];
    }

    /** @return array{count: int} */
    public function anomalyCount(int $count): array
    {
        return ['count' => $count];
    }

    /** @return array{activity: string} */
    public function digitalActivity(string $activity): array
    {
        return ['activity' => $activity];
    }

    /** @return array{activity: string, inactivity: string} */
    public function digitalActivityWithInactivity(string $activity, string $inactivity): array
    {
        return ['activity' => $activity, 'inactivity' => $inactivity];
    }

    /** @return array{delta: string} */
    public function delta(string $delta): array
    {
        return ['delta' => $delta];
    }

    /** @return array{delta: string, percent: string} */
    public function kpiTrend(string $delta, string $percent): array
    {
        return ['delta' => $delta, 'percent' => $percent];
    }

    /** @return array{parts: string} */
    public function trendParts(string $parts): array
    {
        return ['parts' => $parts];
    }

    /** @return array{actions: string} */
    public function actionsList(string $actions): array
    {
        return ['actions' => $actions];
    }
}
