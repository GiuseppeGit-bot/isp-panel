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
//
// withoutOverlapping() senza parametri tiene il lucchetto per 24 ORE di
// default se il comando non lo rilascia in modo pulito - è quello che è
// successo più volte a metà settembre 2026 (crash rari e "silenziosi",
// senza un'eccezione PHP normale da catturare, quindi non evitabili con
// try/catch) e ha lasciato relay:pull-reports fermo per giorni, richiedendo
// uno sblocco manuale (`schedule:clear-cache`) ogni volta.
//
// BUG REALE trovato il 14/09/2026: una prima scadenza a 5 minuti si è
// rivelata TROPPO BREVE - `docker compose logs scheduler` ha mostrato
// esecuzioni reali da 4-5 minuti (rete verso il relay lenta/instabile, con
// i retry automatici che si sommano), quindi il lucchetto scadeva MENTRE il
// comando stava ancora girando, permettendo a una seconda esecuzione di
// partire in parallelo alla prima - due processi in corsa sugli stessi dati,
// causa più probabile sia dei crash exit 255 ravvicinati sia dei casi in cui
// il relay confermava meno report di quanti richiesti. 15 minuti restano
// comunque molto meno delle 24 ore di default, ma stanno sopra al tempo
// reale osservato invece che sotto.
Schedule::command('relay:sync-machines')->everyFiveMinutes()->withoutOverlapping(5);

// relay:pull-reports NON è più schedulato qui (richiesto esplicitamente
// il 14/09/2026: "non ci deve stare neanche un secondo sul proxy" - con
// un giro al minuto, un report poteva restare in coda sul relay fino a
// 60 secondi anche a sistema sano). Gira invece in continuo nel servizio
// Docker dedicato "relay-poller" (`php artisan relay:pull-reports
// --limit=100 --loop`, vedi docker-compose.yml e PullRelayReports::
// handleLoop()) - un processo che non esce mai, incompatibile con
// schedule:work (bloccherebbe ogni altro comando schedulato dopo di
// lui). Storico prima di questo cambio: era Schedule::command(
// 'relay:pull-reports --limit=100')->everyMinute()->withoutOverlapping
// (15) - vedi commit precedenti per il perché di --limit=100 (Causa #8/
// #9) e del lucchetto a 15 minuti (crash exit 255 da esecuzioni
// sovrapposte).

// Invia esclusivamente i report già approvati per i quali un approvatore
// ha autorizzato esplicitamente una data di invio automatico. Una modifica
// successiva del documento annulla la programmazione.
Schedule::command('monitoring-reports:send-scheduled')->everyFiveMinutes()->withoutOverlapping(10);

// I documenti cliente rimangono recuperabili per 30 giorni; trascorso il
// periodo, vengono rimossi anche i file fisici privati associati.
Schedule::command('customer-folders:purge-trash --days=30')->daily()->withoutOverlapping();
