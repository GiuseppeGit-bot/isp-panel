<?php

namespace Tests;

use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Queue;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Rete di sicurezza globale: nessun job in coda deve mai partire
        // davvero durante i test (es. GeocodeCustomerSiteJob, dispatchato
        // automaticamente da CustomerSiteObserver ogni volta che si crea una
        // CustomerSite con un indirizzo - anche solo quello finto di un
        // factory). Senza questo, un test che crea una sede finirebbe per
        // fare una vera chiamata HTTP a Nominatim/ArcGIS ad ogni run: lento,
        // fragile, e rischia un ban dell'IP per troppe richieste (Nominatim
        // limita a 1 req/sec). Un test che vuole verificare un job dispatchato
        // può comunque usare Queue::assertPushed(...) come al solito.
        Queue::fake();

        // I permessi (clients.view, work_orders.create, ecc. - vedi
        // App\Support\PermissionCatalog) devono esistere nel DB di test
        // prima che un test possa fare $user->givePermissionTo('...') o
        // assegnare un'azione con quei permessi. Solo se il test usa
        // RefreshDatabase (quindi ha davvero uno schema migrato con cui
        // lavorare) - un test che non lo usa (raro, vedi ExampleTest) non
        // ha nessuna tabella su cui seedare.
        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            $this->seed(PermissionSeeder::class);
        }
    }
}
