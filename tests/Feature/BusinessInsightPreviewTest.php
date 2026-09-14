<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Preview locale del Business Insight V2 con dati fittizi (richiesto
 * esplicitamente, 14/09/2026) - resta un'ANTEPRIMA di sviluppo: nessuna
 * email, nessun dato persistito, nessuna dipendenza da un cliente vero.
 */
class BusinessInsightPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_preview_route_is_available_in_the_local_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=mixed')
            ->assertOk()
            ->assertSee('Cliente Demo Srl')
            ->assertSee('ANTEPRIMA');
    }

    /**
     * Fuori da 'local', la preview resta bloccata per default (404) - non
     * deve mai essere raggiungibile in produzione senza il flag esplicito.
     */
    public function test_the_preview_route_is_blocked_outside_local_without_the_flag(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.business_insight_preview' => false]);

        $this->get('/dev/business-insight-preview')->assertNotFound();
    }

    public function test_the_preview_route_is_available_outside_local_when_explicitly_enabled(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.business_insight_preview' => true]);

        $this->get('/dev/business-insight-preview')->assertOk();
    }

    /** @return iterable<string, array{string}> */
    public static function scenarios(): iterable
    {
        yield 'regular' => ['regular'];
        yield 'warning' => ['warning'];
        yield 'critical' => ['critical'];
        yield 'mixed' => ['mixed'];
    }

    #[DataProvider('scenarios')]
    public function test_every_demo_scenario_renders_without_error(string $scenario): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get("/dev/business-insight-preview?scenario={$scenario}")->assertOk();
    }

    public function test_the_critical_scenario_includes_a_simulated_safety_scanner_threat(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=critical')
            ->assertOk()
            ->assertSee('Minaccia rilevata', false)
            ->assertSee('dato di esempio', false);
    }

    /**
     * Il punto centrale della preview: dati veri INSERITI dentro una
     * transazione sempre annullata (BusinessInsightDemoDataBuilder), mai
     * lasciati nel database - né il cliente demo, né i report, né gli
     * snapshot storici.
     */
    public function test_the_preview_does_not_leave_any_data_behind(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $customersBefore = Customer::query()->count();

        $this->get('/dev/business-insight-preview?scenario=mixed')->assertOk();

        $this->assertSame($customersBefore, Customer::query()->count());
        $this->assertDatabaseMissing('customers', ['name' => 'Cliente Demo Srl (ANTEPRIMA)']);
    }

    public function test_the_preview_never_sends_an_email(): void
    {
        Mail::fake();
        $this->app->detectEnvironment(fn () => 'local');

        $this->get('/dev/business-insight-preview?scenario=mixed')->assertOk();

        Mail::assertNothingSent();
    }
}
