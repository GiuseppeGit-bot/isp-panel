<?php

namespace App\Support;

/**
 * Ordinamento predefinito della tabella "Salute PC" per priorità tecnica
 * (richiesto esplicitamente, 15/09/2026: "non voglio che i PC regolari
 * stiano sopra ai PC problematici - chi apre il report deve vedere subito
 * cosa richiede attenzione"). Un PC finisce nel PRIMO livello che gli si
 * applica (es. un PC "da verificare" con anche una nota attiva resta nel
 * livello 0, non conta due volte) - stessa idea di problemsTier() e delle
 * altre classificazioni a soglie già usate nel progetto.
 *
 * Riceve righe già arricchite da DeviceUptimeAnalyzer::mergeIntoPcDetails()
 * (uptime/spegnimenti anomali/eventi Windows) - nessun calcolo nuovo qui,
 * solo l'ordine di lettura.
 */
class PcHealthTableSorter
{
    /**
     * Livelli in ordine di priorità decrescente (0 = da mostrare per
     * primo). L'ordine è quello esplicitamente richiesto: stato più
     * basso, spegnimenti anomali, eventi Windows, rete sotto 1 Gbps,
     * note attive, disco basso, RAM alta, CPU alta, dati non disponibili,
     * regolari.
     *
     * @param  array<string, mixed>  $pc  una riga di pc_status_summary['details']
     */
    public static function priority(array $pc): int
    {
        // Correzione 16/09/2026: un ciclo di spegnimento AUTOMATICO
        // regolare (vedi DeviceUptimeAnalyzer::isRegularAutomatedCycle(),
        // es. un timer/presa di risparmio energetico che spegne il PC ogni
        // 30 minuti) non deve finire in cima alla tabella come se fosse il
        // problema peggiore del cliente, anche con un conteggio alto - il
        // dato resta comunque visibile nella riga, solo non in testa.
        $isRegularShutdownCycle = ($pc['shutdown_pattern'] ?? null) === 'regular_cycle';

        return match (true) {
            (int) $pc['score'] <= 3 => 0,
            ! $isRegularShutdownCycle && (int) ($pc['abnormal_shutdowns'] ?? 0) > 0 => 1,
            ! $isRegularShutdownCycle && (int) ($pc['windows_events']['count'] ?? 0) > 0 => 2,
            ($pc['network_speed_tier'] ?? 'nd') === 'medium' => 3,
            ($pc['problems_tier'] ?? 'ok') !== 'ok' => 4,
            in_array($pc['disk_tier'] ?? 'ok', ['medium', 'critical'], true) => 5,
            ($pc['ram_tier'] ?? 'ok') === 'critical' => 6,
            ($pc['cpu_tier'] ?? 'ok') === 'critical' => 7,
            self::hasMissingData($pc) => 8,
            default => 9,
        };
    }

    private static function hasMissingData(array $pc): bool
    {
        return ($pc['uptime_tier'] ?? 'nd') === 'nd'
            || ($pc['abnormal_shutdowns_tier'] ?? 'nd') === 'nd'
            || ($pc['windows_events']['severity'] ?? 'nd') === 'nd'
            || ($pc['network_speed_tier'] ?? 'nd') === 'nd';
    }

    /**
     * @param  list<array<string, mixed>>  $pcDetails
     * @return list<array<string, mixed>>
     */
    public static function sort(array $pcDetails): array
    {
        // usort() è stabile da PHP 8.0: a parità di priorità l'ordine
        // relativo originale (per nome, già così a monte) resta invariato.
        usort($pcDetails, fn (array $a, array $b): int => self::priority($a) <=> self::priority($b));

        return $pcDetails;
    }
}
