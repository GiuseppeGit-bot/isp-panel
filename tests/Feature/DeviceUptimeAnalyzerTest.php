<?php

namespace Tests\Feature;

use App\Support\DeviceUptimeAnalyzer;
use App\Support\ReportTextResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Fase 3 "Nuovi controlli PC" (15/09/2026): copre l'accoppiamento avvio
 * (Event ID 6005)/spegnimento (6006/6008) - stesso principio delle
 * sessioni utente in windows_activity.ps1, applicato qui al dispositivo -
 * e l'aggregazione "Eventi Windows da verificare" (spegnimenti anomali +
 * riavvii inattesi). In tests/Feature (non Unit) perché
 * DeviceUptimeAnalyzer usa ReportTextResolver, che legge da
 * report_message_templates.
 */
class DeviceUptimeAnalyzerTest extends TestCase
{
    use RefreshDatabase;

    private function analyzer(): DeviceUptimeAnalyzer
    {
        return new DeviceUptimeAnalyzer(new ReportTextResolver);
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

    public function test_a_second_boot_without_an_observed_shutdown_is_counted_as_an_unexpected_reboot(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T14:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T18:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(1, $result[0]['windows_events']['count']);
        $this->assertSame('unexpected_reboot', $result[0]['windows_events']['last_event']['type']);
        $this->assertSame('2026-09-01T14:00:00+00:00', $result[0]['windows_events']['last_event']['occurred_at']);
        $this->assertSame('medium', $result[0]['windows_events']['severity']);
    }

    public function test_windows_events_combine_unexpected_shutdowns_and_unexpected_reboots(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T10:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-02T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-02T09:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-03T08:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // 2 spegnimenti anomali + 1 riavvio inatteso = 3 -> soglia "critical".
        $this->assertSame(3, $result[0]['windows_events']['count']);
        $this->assertSame('critical', $result[0]['windows_events']['severity']);
        $this->assertCount(3, $result[0]['windows_events']['events']);
    }

    public function test_no_windows_events_means_ok_severity_and_no_last_event(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T16:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(0, $result[0]['windows_events']['count']);
        $this->assertSame('ok', $result[0]['windows_events']['severity']);
        $this->assertNull($result[0]['windows_events']['last_event']);
        $this->assertSame([], $result[0]['windows_events']['events']);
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

    /**
     * Caso reale (15/09/2026, DESKTOP-3CO4HG5): una GPO ibernava il PC ogni
     * 30 minuti - Windows registrava un 6008 ("unexpected_shutdown") a ogni
     * ripresa, gonfiando "spegnimenti anomali" a 55 nel mese senza che
     * fosse un guasto. Un 6008 entro pochi minuti da un vero resume (Event
     * ID 1) non deve più contare come anomalia.
     */
    public function test_an_unexpected_shutdown_right_before_a_resume_is_not_counted_as_abnormal(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T08:30:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:30:01+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'resume', 'Time' => '2026-09-01T08:30:02+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
        $this->assertSame([], $result[0]['abnormal_shutdown_events']);
        $this->assertSame(0, $result[0]['windows_events']['count']);
    }

    public function test_a_genuine_unexpected_shutdown_far_from_any_resume_still_counts_as_abnormal(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T14:00:00+00:00'],
            // Un resume lo stesso giorno ma molto lontano nel tempo: non è
            // la stessa transizione, non deve correlarlo.
            ['Computer' => 'PC-MARIO', 'Type' => 'resume', 'Time' => '2026-09-01T09:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(1, $result[0]['abnormal_shutdowns']);
        $this->assertSame('2026-09-01T14:00:00+00:00', $result[0]['abnormal_shutdown_events'][0]['occurred_at']);
    }

    public function test_sleep_and_resume_events_alone_do_not_produce_a_device_or_break_uptime(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'sleep', 'Time' => '2026-09-01T12:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'resume', 'Time' => '2026-09-01T12:05:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T16:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // Sospensione/ripresa non devono interrompere l'intervallo acceso:
        // resta un unico blocco 08:00-16:00 = 8h, non due spezzoni più corti.
        $this->assertSame(8.0, $result[0]['daily_average_hours']);
        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
    }

    /**
     * "Ore accensione" ridefinita (15/09/2026, richiesto esplicitamente):
     * non più "PC fisicamente acceso" (summarize(), sopra) ma "postazione
     * davvero usata" - sessioni utente (login/unlock -> lock/logout),
     * stesso dato già assemblato dal bot per "Attività PC".
     */
    public function test_summarize_usage_totals_all_sessions_and_averages_only_over_days_with_data(): void
    {
        // 1 ora il 13, 1 ora il 15 (nessuna sessione il 14) -> 2 ore
        // totali, media sui 2 giorni CON dati, non sui 3 giorni del range.
        $sessions = [
            ['Computer' => 'PC-MARIO', 'User' => 'mario', 'Start' => '2026-09-13T09:00:00+00:00', 'End' => '2026-09-13T10:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'User' => 'mario', 'Start' => '2026-09-15T09:00:00+00:00', 'End' => '2026-09-15T10:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarizeUsage($sessions, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame('PC-MARIO', $result[0]['computer']);
        $this->assertSame(2.0, $result[0]['total_hours']);
        $this->assertSame(1.0, $result[0]['daily_average_hours']);
        $this->assertSame(2, $result[0]['days_with_data']);
    }

    public function test_summarize_usage_excludes_sleep_and_lock_time_because_sessions_already_stop_there(): void
    {
        // Il bot chiude la sessione al blocco/sospensione (EndReason
        // 'lock'/'sleep') - qui basta passare la sessione già chiusa
        // dal bot: il buco tra le due sessioni (12:00-13:00) non deve
        // contare come utilizzo.
        $sessions = [
            ['Computer' => 'PC-MARIO', 'User' => 'mario', 'Start' => '2026-09-01T09:00:00+00:00', 'End' => '2026-09-01T12:00:00+00:00', 'EndReason' => 'lock'],
            ['Computer' => 'PC-MARIO', 'User' => 'mario', 'Start' => '2026-09-01T13:00:00+00:00', 'End' => '2026-09-01T14:00:00+00:00', 'EndReason' => 'session_end'],
        ];

        $result = $this->analyzer()->summarizeUsage($sessions, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // 3h + 1h = 4h, tutte nello stesso giorno -> media 4h su 1 giorno.
        $this->assertSame(4.0, $result[0]['total_hours']);
        $this->assertSame(4.0, $result[0]['daily_average_hours']);
        $this->assertSame(1, $result[0]['days_with_data']);
    }

    public function test_summarize_usage_merges_overlapping_sessions_from_different_users_on_the_same_pc(): void
    {
        // Account condiviso/RDP + sessione locale insieme: un'ora "in uso"
        // da due utenti insieme conta come UN'ora, non due.
        $sessions = [
            ['Computer' => 'PC-CONDIVISO', 'User' => 'mario', 'Start' => '2026-09-01T09:00:00+00:00', 'End' => '2026-09-01T10:00:00+00:00'],
            ['Computer' => 'PC-CONDIVISO', 'User' => 'luca', 'Start' => '2026-09-01T09:30:00+00:00', 'End' => '2026-09-01T10:30:00+00:00'],
        ];

        $result = $this->analyzer()->summarizeUsage($sessions, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // Unione 09:00-10:30 = 1.5h, non 2h (1h + 1h separate).
        $this->assertSame(1.5, $result[0]['total_hours']);
    }

    public function test_summarize_usage_returns_no_devices_when_there_are_no_sessions(): void
    {
        $result = $this->analyzer()->summarizeUsage([], Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame([], $result);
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
