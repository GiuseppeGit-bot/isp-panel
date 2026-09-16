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

    /**
     * Corretto il 16/09/2026 (richiesto esplicitamente: "riavvio inatteso
     * levalo non ci interessa, devono essere solo gli errori di Windows
     * che registra") - un secondo avvio senza uno spegnimento osservato in
     * mezzo chiude comunque l'intervallo "acceso" (marcato incompleto, per
     * il calcolo delle ore), ma NON produce più nessun evento in "Eventi
     * Windows": era un'inferenza nostra su un buco nei dati, non un vero
     * Event ID che Windows registra da solo.
     */
    public function test_a_second_boot_without_an_observed_shutdown_does_not_produce_a_windows_event(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T14:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'shutdown', 'Time' => '2026-09-01T18:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(0, $result[0]['windows_events']['count']);
        $this->assertSame('ok', $result[0]['windows_events']['severity']);
        // L'intervallo 08:00-14:00 resta comunque tracciato (incompleto),
        // per il calcolo delle ore di accensione - solo il segnale "evento"
        // è sparito, non il dato di uptime.
        $this->assertSame(10.0, $result[0]['daily_average_hours']);
    }

    /**
     * Corretto il 16/09/2026 (richiesto esplicitamente, MAIUSCOLO
     * nell'originale: "lo spegnimento anomalo deve essere SOLO un crash
     * del sistema, no altro") - "Eventi Windows" non include più gli
     * spegnimenti anomali, che restano SOLO in "Spegnimenti anomali". Le
     * due colonne non condividono più nessun evento. Corretto di nuovo lo
     * stesso giorno: nemmeno i riavvii inattesi (inferiti) restano in
     * "Eventi Windows" - solo i blocchi di sistema (BSOD) veri.
     */
    public function test_windows_events_contains_only_real_windows_errors_never_shutdowns_or_inferred_reboots(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T10:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-02T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-02T09:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-03T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'bsod_crash', 'Time' => '2026-09-02T08:30:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // I 2 spegnimenti anomali contano SOLO qui...
        $this->assertSame(2, $result[0]['abnormal_shutdowns']);
        // ...mai dentro "Eventi Windows", che vede solo il BSOD - il
        // secondo boot senza shutdown osservato non produce più niente.
        $this->assertSame(1, $result[0]['windows_events']['count']);
        $this->assertSame('bsod_crash', $result[0]['windows_events']['events'][0]['type']);
    }

    /**
     * "Eventi Windows deve avere anche schermo blu crash" (richiesto
     * esplicitamente, 16/09/2026) - Event ID 1001 (BugCheck), diverso sia
     * dallo spegnimento anomalo (6008, resta SOLO in "Spegnimenti
     * anomali") sia dal riavvio inatteso inferito: qui c'è la CERTEZZA
     * della causa, non un'inferenza.
     */
    public function test_windows_events_includes_bsod_crashes(): void
    {
        $events = [
            ['Computer' => 'PC-MARIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-MARIO', 'Type' => 'bsod_crash', 'Time' => '2026-09-01T08:05:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
        $this->assertSame(1, $result[0]['windows_events']['count']);
        $this->assertSame('bsod_crash', $result[0]['windows_events']['events'][0]['type']);
        // Non deve essere scambiato per uno spegnimento che chiude
        // l'intervallo "acceso" - il PC risulta ancora acceso dopo.
        $this->assertTrue($result[0]['still_on']);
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
            // Un resume PRIMA del 6008 (non dopo, in sequenza): appartiene
            // a un'altra transizione, non deve correlare questo 6008 con
            // quel resume. Il segnale è la SEQUENZA (resume che segue lo
            // shutdown), non la vicinanza nel tempo.
            ['Computer' => 'PC-MARIO', 'Type' => 'resume', 'Time' => '2026-09-01T09:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(1, $result[0]['abnormal_shutdowns']);
        $this->assertSame('2026-09-01T14:00:00+00:00', $result[0]['abnormal_shutdown_events'][0]['occurred_at']);
    }

    /**
     * Caso reale segnalato dall'utente (16/09/2026): una GPO fa logout
     * dopo 10 minuti di inattività e iberna dopo 30 - il PC resta ibernato
     * finché l'utente non torna, anche ORE dopo (non un ciclo rapido ogni
     * 30 minuti come il caso originale). La vecchia finestra fissa di 5
     * minuti non copriva questo caso: la correlazione ora si basa sulla
     * SEQUENZA (resume che segue il 6008, prima del prossimo spegnimento
     * regolare), non su un limite di tempo - riconosce l'ibernazione anche
     * se la ripresa arriva il giorno dopo.
     */
    public function test_a_hibernation_resumed_hours_later_is_still_recognized(): void
    {
        $events = [
            ['Computer' => 'PC-UFFICIO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            // Ibernazione dopo 30 minuti di inattività (logout già a 10).
            ['Computer' => 'PC-UFFICIO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T08:30:00+00:00'],
            // L'utente torna il giorno dopo: ben oltre i 5 minuti della
            // vecchia finestra fissa.
            ['Computer' => 'PC-UFFICIO', 'Type' => 'resume', 'Time' => '2026-09-02T09:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
        $this->assertSame([], $result[0]['abnormal_shutdown_events']);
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

    /**
     * Caso reale segnalato dall'utente (16/09/2026): un PC con 55
     * "spegnimenti anomali" nel mese - un timer/presa di risparmio
     * energetico che lo spegneva ogni 30 minuti, non un guasto. La
     * correlazione con il resume (vedi test sopra) non si applica qui: lo
     * spegnimento è un vero power-cycle, non una sospensione, quindi non
     * c'è nessun evento "resume" da correlare - va riconosciuto per la
     * REGOLARITÀ statistica degli intervalli, non per un altro Event ID.
     *
     * Corretto di nuovo il 16/09/2026 (richiesto esplicitamente): un ciclo
     * automatico regolare non deve comparire da nessuna parte nel report,
     * non solo con una severità più bassa - stesso trattamento riservato
     * ai cicli di ibernazione GPO correlati a un resume.
     */
    /**
     * "Un modo per capire che quella è un'ibernazione dettata da noi"
     * (richiesto esplicitamente, 16/09/2026) - quando il PC riporta il
     * timeout di ibernazione VERO configurato (letto da powercfg, vedi
     * monitor-local.ps1::Set-WifireHibernateTimeout()) e combacia con la
     * mediana del ciclo trovato, il pattern diventa 'gpo_hibernate'
     * (CONFERMATO), non più il generico 'regular_cycle' (solo dedotto).
     */
    public function test_regular_cycle_is_confirmed_as_gpo_hibernate_when_it_matches_the_configured_timeout(): void
    {
        $events = [];
        $start = Carbon::parse('2026-09-01T08:00:00+00:00');
        for ($cycle = 0; $cycle < 10; $cycle++) {
            $cycleStart = $start->copy()->addMinutes(30 * $cycle);
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'boot', 'Time' => $cycleStart->toIso8601String()];
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'unexpected_shutdown', 'Time' => $cycleStart->copy()->addMinutes(25)->toIso8601String()];
        }
        $deviceDetails = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $pcDetails = [['name' => 'PC-TIMER', 'hibernate_timeout_minutes' => 30.0]];

        $merged = $this->analyzer()->mergeIntoPcDetails($pcDetails, $deviceDetails);

        $this->assertSame('gpo_hibernate', $merged[0]['shutdown_pattern']);
    }

    /**
     * Senza un timeout configurato che combaci (o senza il dato affatto,
     * es. agente non ancora aggiornato), il pattern resta il generico
     * 'regular_cycle' - non si inventa una conferma che non c'è.
     */
    public function test_regular_cycle_stays_unconfirmed_without_a_matching_hibernate_timeout(): void
    {
        $events = [];
        $start = Carbon::parse('2026-09-01T08:00:00+00:00');
        for ($cycle = 0; $cycle < 10; $cycle++) {
            $cycleStart = $start->copy()->addMinutes(30 * $cycle);
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'boot', 'Time' => $cycleStart->toIso8601String()];
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'unexpected_shutdown', 'Time' => $cycleStart->copy()->addMinutes(25)->toIso8601String()];
        }
        $deviceDetails = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // Nessun dato del bot su questo campo - agente non ancora aggiornato.
        $pcDetails = [['name' => 'PC-TIMER']];

        $merged = $this->analyzer()->mergeIntoPcDetails($pcDetails, $deviceDetails);

        $this->assertSame('regular_cycle', $merged[0]['shutdown_pattern']);
    }

    public function test_a_regular_automated_shutdown_cycle_is_excluded_from_the_count(): void
    {
        $events = [];
        $start = Carbon::parse('2026-09-01T08:00:00+00:00');
        for ($cycle = 0; $cycle < 10; $cycle++) {
            $cycleStart = $start->copy()->addMinutes(30 * $cycle);
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'boot', 'Time' => $cycleStart->toIso8601String()];
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'unexpected_shutdown', 'Time' => $cycleStart->copy()->addMinutes(25)->toIso8601String()];
        }

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        // Il pattern resta identificabile per diagnostica interna...
        $this->assertSame('regular_cycle', $result[0]['shutdown_pattern']);
        // ...ma il conteggio e la severità non mostrano più l'anomalia.
        $this->assertSame(0, $result[0]['abnormal_shutdowns']);
        $this->assertSame([], $result[0]['abnormal_shutdown_events']);
        $this->assertSame('ok', $result[0]['windows_events']['severity']);
    }

    /**
     * Corretto ancora il 16/09/2026 (richiesto esplicitamente, dopo aver
     * visto il limite della versione precedente: "se il PC si spegne e
     * poi non lo riaccendono più, quello è un guasto vero, non va
     * nascosto solo perché nello stesso mese c'era anche un ciclo
     * regolare") - un vero guasto isolato, capitato lo stesso mese di un
     * ciclo automatico regolare, deve restare visibile: solo gli
     * spegnimenti che fanno DAVVERO parte del cluster ripetuto spariscono
     * dal conteggio, non l'intero PC.
     */
    public function test_a_genuine_isolated_failure_stays_visible_even_with_a_regular_cycle_the_same_month(): void
    {
        $events = [];
        $start = Carbon::parse('2026-09-01T08:00:00+00:00');
        for ($cycle = 0; $cycle < 10; $cycle++) {
            $cycleStart = $start->copy()->addMinutes(30 * $cycle);
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'boot', 'Time' => $cycleStart->toIso8601String()];
            $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'unexpected_shutdown', 'Time' => $cycleStart->copy()->addMinutes(25)->toIso8601String()];
        }
        // Un guasto vero, isolato, molti giorni dopo la fine del ciclo
        // regolare - nessun vicino a distanza compatibile con la mediana
        // del ciclo sopra (~30 minuti), quindi resta "fuori cluster".
        $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'boot', 'Time' => '2026-09-20T09:00:00+00:00'];
        $events[] = ['Computer' => 'PC-TIMER', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-20T14:37:00+00:00'];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame('regular_cycle', $result[0]['shutdown_pattern']);
        $this->assertSame(1, $result[0]['abnormal_shutdowns']);
        $this->assertSame('2026-09-20T14:37:00+00:00', $result[0]['abnormal_shutdown_events'][0]['occurred_at']);
    }

    /**
     * Un guasto hardware/elettrico VERO produce eventi a intervalli
     * irregolari - deve continuare a risultare "critical" con un
     * conteggio alto, la correzione sopra non deve nascondere guasti reali
     * dietro un'etichetta rassicurante.
     */
    public function test_irregular_repeated_shutdowns_still_count_as_critical(): void
    {
        $events = [
            ['Computer' => 'PC-GUASTO', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T08:07:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'boot', 'Time' => '2026-09-03T10:00:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-03T10:45:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'boot', 'Time' => '2026-09-10T09:00:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-10T09:02:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'boot', 'Time' => '2026-09-10T09:10:00+00:00'],
            ['Computer' => 'PC-GUASTO', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-10T15:00:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame(4, $result[0]['abnormal_shutdowns']);
        $this->assertSame('irregular', $result[0]['shutdown_pattern']);
        // La severità di un guasto reale resta sulla propria colonna
        // ("Spegnimenti anomali") - "Eventi Windows" non contiene più
        // spegnimenti (vedi test_windows_events_contains_only_unexpected_reboots_never_shutdowns).
        $this->assertSame(0, $result[0]['windows_events']['count']);
    }

    /**
     * Meno di 4 eventi (3 intervalli): troppo pochi per distinguere un
     * pattern automatico da 2-3 guasti vicini per puro caso - resta
     * "irregular" per prudenza, mai un falso "non preoccuparti".
     */
    public function test_too_few_events_to_recognize_a_pattern_are_not_downgraded(): void
    {
        $events = [
            ['Computer' => 'PC-POCHI', 'Type' => 'boot', 'Time' => '2026-09-01T08:00:00+00:00'],
            ['Computer' => 'PC-POCHI', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T08:30:00+00:00'],
            ['Computer' => 'PC-POCHI', 'Type' => 'boot', 'Time' => '2026-09-01T09:00:00+00:00'],
            ['Computer' => 'PC-POCHI', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T09:30:00+00:00'],
            ['Computer' => 'PC-POCHI', 'Type' => 'boot', 'Time' => '2026-09-01T10:00:00+00:00'],
            ['Computer' => 'PC-POCHI', 'Type' => 'unexpected_shutdown', 'Time' => '2026-09-01T10:30:00+00:00'],
        ];

        $result = $this->analyzer()->summarize($events, Carbon::parse('2026-09-01'), Carbon::parse('2026-09-30 23:59:59'));

        $this->assertSame('irregular', $result[0]['shutdown_pattern']);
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
