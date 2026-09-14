<?php

namespace Tests\Feature;

use App\Console\Commands\DetectOfflineMachines;
use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\MachineSecurityScanDay;
use App\Models\SystemAlert;
use App\Models\User;
use App\Notifications\SystemAlertNotification;
use App\Observers\MachineReportObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AlertNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_critical_machine_report_notifies_root_and_users_who_can_view_alerts(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);

        $canSee = User::factory()->create(['role' => 'user']);
        $azione = Role::create(['name' => 'Vede alert', 'guard_name' => 'web']);
        $azione->syncPermissions(['alerts.view']);
        $canSee->assignRole($azione);

        $cannotSee = User::factory()->create(['role' => 'user']);

        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-01',
            'hostname' => 'SRV-01',
            'platform' => 'linux',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['disk_percent' => 97],
            'severity' => 'critical',
        ]);

        Notification::assertSentTo($root, SystemAlertNotification::class);
        Notification::assertSentTo($canSee, SystemAlertNotification::class);
        Notification::assertNotSentTo($cannotSee, SystemAlertNotification::class);
    }

    public function test_a_machine_report_without_severity_does_not_notify_anyone(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-02',
            'platform' => 'linux',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['disk_percent' => 10],
        ]);

        Notification::assertNotSentTo($root, SystemAlertNotification::class);
    }

    public function test_a_windows_activity_alert_uses_the_specific_reason_in_the_dashboard(): void
    {
        Notification::fake();
        User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'dc-01',
            'hostname' => 'DC-01',
            'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['user_activity' => []]],
            'summary' => ['activity_alerts' => ['20 accessi interattivi falliti nel periodo.']],
            'severity' => 'critical',
        ]);

        $this->assertSame(
            '20 accessi interattivi falliti nel periodo.',
            SystemAlert::query()->where('machine_id', $machine->id)->sole()->message,
        );
    }

    /**
     * Ogni PC su cui Microsoft Safety Scanner trova una minaccia (via
     * run-safety-scanner.ps1 + monitor.ps1 -> data.security_scan_alerts)
     * genera un alert critico indipendente, non un semplice "warning"
     * generico - richiesto esplicitamente dopo l'incidente virus di una
     * dipendente De Vivo.
     */
    public function test_a_report_with_a_security_scan_finding_creates_a_critical_alert(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['name' => 'De Vivo S.r.l.']);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'miriana-pc',
            'hostname' => 'MIRIANA-PC',
            'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_alerts' => [
                ['hostname' => 'MIRIANA-PC', 'detected_at' => now()->toIso8601String(), 'log_file' => 'MIRIANA-PC-20260907-1200.log'],
            ]]],
        ]);

        $alert = SystemAlert::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertSame('Minaccia rilevata (Safety Scanner)', $alert->title);
        $this->assertStringContainsString('MIRIANA-PC', $alert->message);
        Notification::assertSentTo($root, SystemAlertNotification::class);
    }

    /**
     * BUG REALE corretto il 14/09/2026: con la pipeline nuova (WifireAgent.exe
     * + monitor-local.ps1 sul singolo PC) può arrivare
     * data.security_scan_status.result = "threat" con
     * data.security_scan_alerts vuoto - prima di questa correzione nessun
     * alert critico veniva creato in questo caso, la minaccia restava
     * invisibile.
     */
    public function test_a_threat_result_in_security_scan_status_creates_a_critical_alert_even_without_a_matching_finding(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['name' => 'De Vivo S.r.l.']);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'miriana-pc',
            'hostname' => 'MIRIANA-PC',
            'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => [
                'security_scan_alerts' => [],
                'security_scan_status' => [
                    'hostname' => 'MIRIANA-PC',
                    'result' => 'threat',
                    'tool' => 'Microsoft Safety Scanner',
                    'scan_time' => '2026-09-14T10:00:00Z',
                    'threat_count' => 2,
                    'summary' => 'Trovato Trojan:Win32/Wacatac',
                ],
            ]],
        ]);

        $alert = SystemAlert::query()->where('customer_id', $customer->id)->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertSame('Minaccia rilevata', $alert->title);
        $this->assertStringContainsString('MIRIANA-PC', $alert->message);
        $this->assertStringContainsString('Safety Scanner ha segnalato una minaccia nel periodo analizzato', $alert->message);
        $this->assertStringContainsString('Trojan:Win32/Wacatac', $alert->message);
        Notification::assertSentTo($root, SystemAlertNotification::class);
    }

    public function test_a_clean_result_in_security_scan_status_does_not_create_an_alert(): void
    {
        Notification::fake();

        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'pc-clean', 'hostname' => 'PC-CLEAN', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => [
                'security_scan_alerts' => [],
                'security_scan_status' => ['hostname' => 'PC-CLEAN', 'result' => 'clean'],
            ]],
        ]);

        $this->assertSame(0, SystemAlert::query()->where('customer_id', $customer->id)->count());
    }

    /** Nessun errore se il payload non porta affatto security_scan_status. */
    public function test_a_report_without_security_scan_status_does_not_error(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'pc-plain', 'hostname' => 'PC-PLAIN', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['zabbix_hosts' => [], 'zabbix_problems' => []]],
        ]);

        $this->assertSame(0, SystemAlert::query()->where('customer_id', $customer->id)->count());
    }

    /**
     * Sia security_scan_alerts sia security_scan_status.result = "threat"
     * per lo stesso PC/report: un solo alert, non due (stessa chiave
     * source_type/source_id di alertOnSecurityScanFindings()).
     */
    public function test_a_threat_result_does_not_duplicate_an_alert_already_created_from_security_scan_alerts(): void
    {
        Notification::fake();

        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id, 'machine_id' => 'pc-both', 'hostname' => 'PC-BOTH', 'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => [
                'security_scan_alerts' => [
                    ['hostname' => 'PC-BOTH', 'detected_at' => now()->toIso8601String(), 'log_file' => 'x.log'],
                ],
                'security_scan_status' => ['hostname' => 'PC-BOTH', 'result' => 'threat'],
            ]],
        ]);

        $alerts = SystemAlert::query()->where('customer_id', $customer->id)->get();
        $this->assertCount(1, $alerts);
        // L'alert esistente (arrivato da security_scan_alerts) resta quello
        // che c'era, col suo titolo originale - non viene sovrascritto.
        $this->assertSame('Minaccia rilevata (Safety Scanner)', $alerts->first()->title);
    }

    /**
     * Sotto-opzione del bot "sicurezza" (security_scan_enabled) disattivata
     * per il cliente: niente alert né stato Safety Scanner, anche se
     * l'agente continua a mandare quei dati (non sa quali moduli sono
     * attivi lato gestionale, è il gestionale a filtrare).
     */
    public function test_security_scan_data_is_ignored_when_the_customer_has_the_module_disabled(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create(['security_scan_enabled' => false]);
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-off', 'hostname' => 'PC-OFF', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => [
                'security_scan_alerts' => [['hostname' => 'PC-OFF', 'detected_at' => now()->toIso8601String(), 'log_file' => 'x.log']],
                'security_scan_status' => [['hostname' => 'PC-OFF', 'last_run_at' => now()->toIso8601String(), 'result' => 'clean']],
            ]],
        ]);

        $this->assertSame(0, SystemAlert::query()->where('customer_id', $customer->id)->count());
        $this->assertNull($machine->fresh()->last_security_scan_at);
    }

    /**
     * "Il risultato di ogni singolo PC", non solo un alert quando trova
     * qualcosa: run-safety-scanner.ps1 scrive uno stato a ogni esecuzione,
     * pulito o no - qui deve aggiornare la Machine corrispondente
     * (trovata per hostname), non generare un SystemAlert.
     */
    public function test_a_report_updates_the_last_security_scan_status_of_every_pc(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-02', 'hostname' => 'PC-02', 'platform' => 'windows']);
        $reporter = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'dc-01', 'hostname' => 'DC-01', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $reporter->id,
            'payload' => ['data' => ['security_scan_status' => [
                ['hostname' => 'pc-02', 'last_run_at' => '2026-09-07T13:00:00Z', 'result' => 'clean'],
            ]]],
        ]);

        $machine->refresh();
        $this->assertSame('clean', $machine->last_security_scan_result);
        $this->assertNotNull($machine->last_security_scan_at);
    }

    /**
     * Oltre all'ultimo esito su Machine, deve restare uno storico
     * giorno-per-giorno (MachineSecurityScanDay) - serve al calendario
     * "Safety Scanner" nella scheda cliente, che altrimenti non potrebbe
     * mostrare i giorni passati (Machine tiene solo l'ULTIMO esito).
     */
    /**
     * "Utente assegnato" per PC - suggerito da solo dal LoggedOnUser che
     * l'agente rileva, richiesto esplicitamente per vedere "chi usa
     * davvero" un PC invece del solo hostname tecnico.
     */
    public function test_a_report_suggests_the_assigned_user_from_the_logged_on_user(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-06', 'hostname' => 'PC-06', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['remote_metrics' => [['value' => [
                ['Host' => 'PC-06', 'Name' => 'PC-06', 'LoggedOnUser' => 'Mario Rossi'],
            ]]]]],
        ]);

        $this->assertSame('Mario Rossi', $machine->fresh()->assigned_user);
        $this->assertFalse($machine->fresh()->assigned_user_is_manual);
    }

    /**
     * Un nome scritto a mano dal tecnico non deve mai essere sovrascritto
     * dal suggerimento automatico del giro successivo dell'agente.
     */
    public function test_a_manually_assigned_user_is_never_overwritten_by_the_agent(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-07', 'hostname' => 'PC-07', 'platform' => 'windows']);
        $machine->assignUserManually('Luigi Verdi');

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['remote_metrics' => [['value' => [
                ['Host' => 'PC-07', 'LoggedOnUser' => 'Un Altro Utente'],
            ]]]]],
        ]);

        $this->assertSame('Luigi Verdi', $machine->fresh()->assigned_user);
        $this->assertTrue($machine->fresh()->assigned_user_is_manual);
    }

    public function test_a_report_records_a_daily_security_scan_history_row(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-03', 'hostname' => 'PC-03', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_status' => [
                ['hostname' => 'pc-03', 'last_run_at' => '2026-09-07T13:00:00Z', 'result' => 'clean'],
            ]]],
        ]);

        $day = MachineSecurityScanDay::query()->where('machine_id', $machine->id)->sole();
        $this->assertSame($customer->id, $day->customer_id);
        $this->assertSame('2026-09-07', $day->scan_date->toDateString());
        $this->assertSame('clean', $day->result);
    }

    /**
     * Una seconda scansione della STESSA macchina lo STESSO giorno
     * aggiorna la riga esistente invece di crearne una seconda (una
     * scansione al giorno per PC, non serve tenerle tutte).
     */
    public function test_a_second_scan_the_same_day_updates_the_existing_history_row_instead_of_duplicating_it(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-04', 'hostname' => 'PC-04', 'platform' => 'windows']);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_status' => [
                ['hostname' => 'pc-04', 'last_run_at' => '2026-09-07T08:00:00Z', 'result' => 'clean'],
            ]]],
        ]);
        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_status' => [
                ['hostname' => 'pc-04', 'last_run_at' => '2026-09-07T18:00:00Z', 'result' => 'threat'],
            ]]],
        ]);

        $this->assertSame(1, MachineSecurityScanDay::query()->where('machine_id', $machine->id)->count());
        $this->assertSame('threat', MachineSecurityScanDay::query()->where('machine_id', $machine->id)->sole()->result);
    }

    /**
     * monitor.ps1 sposta i log già inclusi in un report in "processed":
     * se lo stesso finding comparisse di nuovo in un report successivo con
     * lo stesso report id (non dovrebbe succedere, ma per sicurezza) non
     * deve raddoppiare l'alert.
     */
    public function test_the_same_report_does_not_duplicate_the_security_scan_alert(): void
    {
        Notification::fake();
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create(['customer_id' => $customer->id, 'machine_id' => 'pc-01', 'hostname' => 'PC-01', 'platform' => 'windows']);

        $report = MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['data' => ['security_scan_alerts' => [
                ['hostname' => 'PC-01', 'detected_at' => now()->toIso8601String(), 'log_file' => 'PC-01.log'],
            ]]],
        ]);

        app(MachineReportObserver::class)->created($report);

        $this->assertSame(1, SystemAlert::query()->where('customer_id', $customer->id)->count());
    }

    /**
     * Richiesto esplicitamente: troppi problemi Zabbix minori generavano
     * alert continui e poco utili - restano visibili nel report mensile,
     * ma non generano più un SystemAlert/notifica separati.
     */
    public function test_an_audit_report_with_active_problems_does_not_notify_anyone(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        AuditReport::factory()->create([
            'customer_id' => $customer->id,
            'active_problems_count' => 3,
        ]);

        Notification::assertNotSentTo($root, SystemAlertNotification::class);
        $this->assertSame(0, SystemAlert::query()->where('customer_id', $customer->id)->count());
    }

    public function test_an_audit_report_with_no_active_problems_does_not_notify(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        AuditReport::factory()->create([
            'customer_id' => $customer->id,
            'active_problems_count' => 0,
        ]);

        Notification::assertNotSentTo($root, SystemAlertNotification::class);
    }

    public function test_a_machine_transitioning_to_blocked_notifies_once_per_transition(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-03',
            'platform' => 'linux',
            'status' => 'online',
        ]);

        $machine->update(['status' => 'blocked']);
        Notification::assertSentToTimes($root, SystemAlertNotification::class, 1);

        // Restare bloccata (nessun cambio di stato reale) non deve rimandare l'alert.
        $machine->update(['status' => 'blocked']);
        Notification::assertSentToTimes($root, SystemAlertNotification::class, 1);
    }

    public function test_detect_offline_machines_marks_stale_machines_and_notifies(): void
    {
        Notification::fake();

        $root = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $stale = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-stale',
            'platform' => 'linux',
            'status' => 'online',
            'is_online' => true,
            'last_seen_at' => now()->subMinutes(30),
        ]);

        $fresh = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'srv-fresh',
            'platform' => 'linux',
            'status' => 'online',
            'is_online' => true,
            'last_seen_at' => now()->subMinutes(2),
        ]);

        $this->artisan(DetectOfflineMachines::class)->assertSuccessful();

        $this->assertSame('offline', $stale->fresh()->status);
        $this->assertFalse($stale->fresh()->is_online);
        $this->assertSame('online', $fresh->fresh()->status);

        Notification::assertSentTo($root, SystemAlertNotification::class);
    }

    public function test_opening_a_notification_marks_it_read_and_redirects_to_its_url(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $user->notify(new SystemAlertNotification('warning', 'Titolo', 'Messaggio', 'https://example.test/target'));
        $notification = $user->notifications()->first();

        $this->assertNull($notification->read_at);

        $response = $this->actingAs($user)->get(route('notifications.open', $notification->id));

        $response->assertRedirect('https://example.test/target');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_read_all_marks_every_unread_notification_as_read(): void
    {
        $user = User::factory()->create(['role' => 'root']);
        $user->notify(new SystemAlertNotification('warning', 'A', 'A', null));
        $user->notify(new SystemAlertNotification('critical', 'B', 'B', null));

        $this->assertSame(2, $user->unreadNotifications()->count());

        $this->actingAs($user)->post(route('notifications.read-all'))->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }
}
