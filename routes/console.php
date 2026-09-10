<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rete di sicurezza per la geolocalizzazione delle sedi: le nuove sedi
// vengono già geolocalizzate automaticamente in tempo reale (vedi
// CustomerSiteObserver + GeocodeCustomerSiteJob); questo passaggio
// giornaliero recupera solo i casi rimasti indietro (es. la coda era ferma
// nel momento del salvataggio, o il servizio di geocoding era irraggiungibile).
// NOTA: perché lo scheduler giri davvero serve un processo che lo faccia
// scattare - nel setup Docker di questo progetto è il container
// "scheduler" (php artisan schedule:work, vedi docker-compose.yml), non un
// cron di sistema.
Schedule::command('customers:geocode-sites')->daily();

// Segna offline le macchine con agente installato che sono rimaste in
// silenzio troppo a lungo (vedi DetectOfflineMachines) - genera l'alert
// nel gestionale tramite MachineObserver quando lo status cambia davvero,
// non un semplice controllo "a vista".
Schedule::command('machines:detect-offline')->everyFifteenMinutes();

// Il gestionale non riceve connessioni dall'esterno: contatta il relay
// cloud in uscita, sincronizza le licenze e scarica la coda cifrata.
Schedule::command('relay:sync-machines')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('relay:pull-reports')->everyMinute()->withoutOverlapping();

// Invia esclusivamente i report già approvati per i quali un approvatore
// ha autorizzato esplicitamente una data di invio automatico. Una modifica
// successiva del documento annulla la programmazione.
Schedule::command('monitoring-reports:send-scheduled')->everyFiveMinutes()->withoutOverlapping(10);

// I documenti cliente rimangono recuperabili per 30 giorni; trascorso il
// periodo, vengono rimossi anche i file fisici privati associati.
Schedule::command('customer-folders:purge-trash --days=30')->daily()->withoutOverlapping();
