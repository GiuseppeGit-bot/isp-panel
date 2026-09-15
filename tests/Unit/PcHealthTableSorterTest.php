<?php

namespace Tests\Unit;

use App\Support\PcHealthTableSorter;
use Tests\TestCase;

/**
 * Ordinamento predefinito della tabella Salute PC per priorità tecnica
 * (richiesto esplicitamente, 15/09/2026: "non voglio che i PC regolari
 * stiano sopra ai PC problematici").
 */
class PcHealthTableSorterTest extends TestCase
{
    /** @param  array<string, mixed>  $overrides */
    private function pc(array $overrides = []): array
    {
        return array_merge([
            'name' => 'PC-BASE', 'score' => '5', 'disk_tier' => 'ok', 'ram_tier' => 'ok', 'cpu_tier' => 'ok',
            'problems_tier' => 'ok', 'uptime_tier' => 'ok', 'abnormal_shutdowns' => 0, 'abnormal_shutdowns_tier' => 'ok',
            'windows_events' => ['count' => 0, 'severity' => 'ok'], 'network_speed_tier' => 'ok',
        ], $overrides);
    }

    public function test_a_low_score_pc_gets_top_priority(): void
    {
        $regular = $this->pc();
        $critical = $this->pc(['name' => 'PC-CRIT', 'score' => '2']);

        $sorted = PcHealthTableSorter::sort([$regular, $critical]);

        $this->assertSame('PC-CRIT', $sorted[0]['name']);
    }

    public function test_abnormal_shutdowns_rank_above_notes_and_disk(): void
    {
        $withNotes = $this->pc(['name' => 'PC-NOTES', 'problems_tier' => 'critical']);
        $withShutdowns = $this->pc(['name' => 'PC-SHUTDOWN', 'abnormal_shutdowns' => 3, 'abnormal_shutdowns_tier' => 'critical']);
        $withLowDisk = $this->pc(['name' => 'PC-DISK', 'disk_tier' => 'critical']);

        $sorted = PcHealthTableSorter::sort([$withLowDisk, $withNotes, $withShutdowns]);

        $this->assertSame('PC-SHUTDOWN', $sorted[0]['name']);
        $this->assertSame('PC-NOTES', $sorted[1]['name']);
        $this->assertSame('PC-DISK', $sorted[2]['name']);
    }

    public function test_missing_data_ranks_above_regular_but_below_every_other_signal(): void
    {
        $regular = $this->pc(['name' => 'PC-OK']);
        $missing = $this->pc(['name' => 'PC-ND', 'uptime_tier' => 'nd', 'abnormal_shutdowns_tier' => 'nd', 'windows_events' => ['count' => 0, 'severity' => 'nd'], 'network_speed_tier' => 'nd']);
        $withRamHigh = $this->pc(['name' => 'PC-RAM', 'ram_tier' => 'critical']);

        $sorted = PcHealthTableSorter::sort([$regular, $missing, $withRamHigh]);

        $this->assertSame('PC-RAM', $sorted[0]['name']);
        $this->assertSame('PC-ND', $sorted[1]['name']);
        $this->assertSame('PC-OK', $sorted[2]['name']);
    }

    public function test_network_speed_below_1gbps_ranks_above_notes(): void
    {
        $slowNetwork = $this->pc(['name' => 'PC-SLOW', 'network_speed_tier' => 'medium']);
        $withNotes = $this->pc(['name' => 'PC-NOTES', 'problems_tier' => 'critical']);

        $sorted = PcHealthTableSorter::sort([$withNotes, $slowNetwork]);

        $this->assertSame('PC-SLOW', $sorted[0]['name']);
    }

    public function test_all_regular_pcs_keep_a_stable_relative_order(): void
    {
        $a = $this->pc(['name' => 'PC-A']);
        $b = $this->pc(['name' => 'PC-B']);
        $c = $this->pc(['name' => 'PC-C']);

        $sorted = PcHealthTableSorter::sort([$a, $b, $c]);

        $this->assertSame(['PC-A', 'PC-B', 'PC-C'], array_column($sorted, 'name'));
    }
}
