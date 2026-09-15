<?php

namespace Tests\Unit;

use App\Support\DeviceUptimeAnalyzer;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 3 "Nuovi controlli PC" (15/09/2026): copre l'accoppiamento avvio
 * (Event ID 6005)/spegnimento (6006/6008) - stesso principio delle
 * sessioni utente in windows_activity.ps1, applicato qui al dispositivo.
 */
class DeviceUptimeAnalyzerTest extends TestCase
{
    private function analyzer(): DeviceUptimeAnalyzer
    {
        return new DeviceUptimeAnalyzer;
    }

    public function test_pairs_a_boot_and_a_regular_shutdown_into_a_daily_average(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T16:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertCount(1, $result);
        $this->assertSame('PC-MARIO', $result[0]['computer']);
        $this->assertSame(8.0, $result[0]['daily_average_hours']);
        $this->assertSame(1, $result[0]['days_with_data']);
        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
        $this->assertFalse($result[0]['still_on']);
    }

    public function test_counts_an_unexpected_shutdown_even_without_a_preceding_boot_in_the_window(): void
    {
        // Il PC si era acceso PRIMA dell'inizio del periodo osservato -
        // niente intervallo "acceso" calcolabile, ma lo spegnimento
        // anomalo va contato comunque.
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-05T03:12:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(1, $result[0]['abnormal_shutdowns']);
        $this->assertSame('2026-09-05T03:12:00+00:00', $result[0]['abnormal_shutdown_events'][0]['occurred_at']);
        $this->assertNull($result[0]['daily_average_hours']);
        $this->assertSame(0, $result[0]['days_with_data']);
    }

    public function test_a_boot_still_open_at_the_end_of_the_period_is_marked_still_on(): void
    {
        // summarize() calcola sempre fino a min(periodEnd, adesso) - come
        // un report generato PRIMA della fine del mese (stesso principio
        // già usato per le medie RAM/CPU) - qui serve fissare "adesso"
        // per non dipendere dalla data reale in cui gira il test.
        $this->travelTo('2026-09-30 20:00:00');
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-30T08:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 20:00:00'));

        $this->assertTrue($result[0]['still_on']);
        // Acceso da 08:00 a 20:00 (fine periodo) = 12 ore, un solo giorno.
        $this->assertSame(12.0, $result[0]['daily_average_hours']);
    }

    public function test_a_second_boot_without_an_observed_shutdown_closes_the_previous_interval_as_incomplete(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            // Nessuno shutdown registrato in mezzo (evento perso).
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T14:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T18:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // Due intervalli chiusi nello stesso giorno: 08-14 (6h) e 14-18 (4h) = 10h in un solo giorno.
        $this->assertSame(10.0, $result[0]['daily_average_hours']);
        $this->assertSame(1, $result[0]['days_with_data']);
    }

    public function test_handles_multiple_computers_independently(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T16:00:00+00:00'],
            ['Computer' => 'PC-LUCA', 'Type' => 'boot', 'Time' => '2026-09-01T09:00:00+00:00'],
            ['Computer' => 'PC-LUCA', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T09:30:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));
        $byComputer = collect($result)->keyBy('computer');

        $this->assertSame(8.0, $byComputer['PC-MARIO']['daily_average_hours']);
        $this->assertSame(0, $byComputer['PC-MARIO']['abnormal_shutdowns']);
        $this->assertSame(1, $byComputer['PC-LUCA']['abnormal_shutdowns']);
        $this->assertSame(0.5, $byComputer['PC-LUCA']['daily_average_hours']);
    }

    public function test_a_boot_and_shutdown_spanning_midnight_is_split_across_both_days(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T22:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-02T02:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // 2h il 01/09 + 2h il 02/09 = 4h totali su 2 giorni -> media 2h/giorno.
        $this->assertSame(2.0, $result[0]['daily_average_hours']);
        $this->assertSame(2, $result[0]['days_with_data']);
    }

    /** @return iterable<string, array{list<array<string,mixed>>}> */
    public static function irrelevantEventLists(): iterable
    {
        yield 'nessun evento' => [[]];
        yield 'solo eventi di login utente, non avvio/spegnimento PC' => [[
            ['Computer' => 'PC-MARIO', 'Type' => 'login', 'Time' => '2026-09-01T08:00:00+00:00'],
        ]];
        yield 'evento senza Computer' => [[
            ['Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
        ]];
        yield 'evento senza Time' => [[
            ['Computer' => 'PC-MARIO', 'Type' => 'boot'],
        ]];
    }

    #[DataProvider('irrelevantEventLists')]
    public function test_returns_no_devices_when_there_is_nothing_relevant_to_summarize(array $events): void
    {
        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame([], $result);
    }
}
