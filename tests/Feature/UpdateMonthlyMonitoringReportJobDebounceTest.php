<?php

namespace Tests\Feature;

use App\Jobs\UpdateMonthlyMonitoringReportJob;
use App\Models\Customer;
use App\Models\Machine;
use App\Models\MachineReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * Debug mirato "risoluzione definitiva timeout" (15/09/2026, richiesto
 * esplicitamente): con QUEUE_CONNECTION=database (produzione), un
 * cliente che manda molti report ravvicinati non deve far ripartire il
 * ricalcolo pesante del Business Insight per ognuno - solo il primo di
 * una raffica e, se assorbe altri report nel frattempo, un solo
 * ricalcolo di richiamo alla fine della finestra.
 *
 * Sotto 'sync' (vedi phpunit.xml, usato da tutta il resto della suite)
 * il debounce è disattivato di proposito - questo file lo forza a
 * 'database' solo per i propri test, per esercitare davvero la logica.
 */
class UpdateMonthlyMonitoringReportJobDebounceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        Bus::fake();
    }

    private function createReport(Customer $customer, Machine $machine): MachineReport
    {
        return MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['hostname' => $machine->hostname, 'data' => ['zabbix_hosts' => [], 'zabbix_problems' => []]],
            'generated_at' => now(),
        ]);
    }

    public function test_the_first_report_of_a_burst_dispatches_immediately(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        $this->createReport($customer, $machine);

        Bus::assertDispatched(UpdateMonthlyMonitoringReportJob::class, 1);
    }

    /**
     * Tre report ravvicinati per lo stesso cliente: solo il primo (subito)
     * e un solo richiamo ritardato per gli altri due - mai tre ricalcoli
     * identici.
     */
    public function test_reports_within_the_debounce_window_collapse_into_one_trailing_job(): void
    {
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        $this->createReport($customer, $machine);
        $this->createReport($customer, $machine);
        $this->createReport($customer, $machine);

        Bus::assertDispatched(UpdateMonthlyMonitoringReportJob::class, 2);
        Bus::assertDispatched(fn (UpdateMonthlyMonitoringReportJob $job): bool => $job->delay === null);
        Bus::assertDispatched(fn (UpdateMonthlyMonitoringReportJob $job): bool => $job->delay !== null);
    }

    /**
     * Il debounce è PER CLIENTE: una raffica per il cliente A non deve
     * assorbire/ritardare il report del cliente B.
     */
    public function test_the_debounce_is_scoped_per_customer(): void
    {
        $customerA = Customer::factory()->create();
        $machineA = Machine::factory()->for($customerA)->create();
        $customerB = Customer::factory()->create();
        $machineB = Machine::factory()->for($customerB)->create();

        $this->createReport($customerA, $machineA);
        $this->createReport($customerA, $machineA);
        $this->createReport($customerB, $machineB);

        // A: 1 immediato + 1 di richiamo. B: 1 immediato (il suo primo,
        // per niente influenzato dalla raffica di A). Totale 3, non 2.
        Bus::assertDispatched(UpdateMonthlyMonitoringReportJob::class, 3);
    }

    public function test_debounce_is_skipped_entirely_under_the_sync_queue_connection(): void
    {
        config(['queue.default' => 'sync']);
        $customer = Customer::factory()->create();
        $machine = Machine::factory()->for($customer)->create();

        $this->createReport($customer, $machine);
        $this->createReport($customer, $machine);
        $this->createReport($customer, $machine);

        // Nessun debounce sotto sync: ogni report accoda il proprio job,
        // stesso comportamento di sempre - i test esistenti (decine) si
        // aspettano esattamente questo.
        Bus::assertDispatched(UpdateMonthlyMonitoringReportJob::class, 3);
        Bus::assertDispatched(fn (UpdateMonthlyMonitoringReportJob $job): bool => $job->delay === null, 3);
    }
}
