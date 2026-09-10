<?php

namespace App\Providers;

use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\User;
use App\Observers\AuditReportObserver;
use App\Observers\CustomerObserver;
use App\Observers\CustomerSiteObserver;
use App\Observers\MachineObserver;
use App\Observers\MachineReportObserver;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use PDO;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        DB::extend('firebird', function ($config, $name) {
            $dsn = "firebird:dbname={$config['database']};charset={$config['charset']}";
            $pdo = new PDO($dsn, $config['username'], $config['password']);

            return new Connection($pdo, $config['database'], $config['prefix'], $config);
        });

        // Geolocalizza automaticamente le sedi cliente appena create o con
        // indirizzo modificato - vedi CustomerSiteObserver.
        CustomerSite::observe(CustomerSiteObserver::class);

        // Sincronizza ogni cliente come Organizzazione su Zammad (ticketing)
        // - vedi CustomerObserver/ZammadApiService.
        Customer::observe(CustomerObserver::class);

        // Alert nel gestionale (notifiche database, vedi SystemAlertNotification)
        // per report macchina critici/warning, problemi Zabbix e macchine
        // bloccate/offline - vedi i rispettivi observer per i dettagli.
        MachineReport::observe(MachineReportObserver::class);
        AuditReport::observe(AuditReportObserver::class);
        Machine::observe(MachineObserver::class);

        // Il "root" è l'unico ruolo fisso rimasto: bypassa ogni controllo
        // di permesso/azione (Gate::allows, @can, $user->can(...), middleware
        // 'permission:...'), senza dover assegnargli manualmente ogni singolo
        // permesso - e resta valido automaticamente anche per i permessi
        // creati in futuro.
        Gate::before(fn (User $user, string $ability) => $user->isRoot() ? true : null);
    }
}
