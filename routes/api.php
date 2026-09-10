<?php

use App\Http\Controllers\Api\AgentEnrollmentController;
use App\Http\Controllers\Api\AgentLicenseController;
use App\Http\Controllers\Api\AuditReportController;
use App\Http\Controllers\Api\DaneaSyncController;
use Illuminate\Support\Facades\Route;

// Endpoint consumato dallo script Python esterno di importazione Danea.
// Protetto dal middleware 'danea.token' (bearer token statico via env()).
Route::post('/danea/sync', [DaneaSyncController::class, 'sync'])
    ->middleware('danea.token')
    ->name('api.danea.sync');

Route::get('/danea/sync-command', [DaneaSyncController::class, 'pendingCommand'])
    ->middleware('danea.token')
    ->name('api.danea.sync-command');

// Endpoint consumati dal bot Python "audit-centralizzato" (Zabbix + OSINT).
// Protetti dal middleware 'audit.token' (segreto separato da danea.token).
Route::middleware('audit.token')->group(function () {
    Route::get('/audit/customers-settings', [AuditReportController::class, 'settingsForAllClients'])
        ->name('api.audit.customers-settings');

    Route::post('/audit/reports', [AuditReportController::class, 'store'])
        ->name('api.audit.reports.store');
});

// Auto-registrazione: un solo token "di iscrizione" per cliente distribuito
// a tutti i PC (via GPO) invece di un token per macchina registrata a mano
// - vedi AgentEnrollmentController. Rate limit dedicato (non 'agent.token',
// qui non esiste ancora una macchina): il token è comunque casuale a 40
// caratteri, ma niente vieta di limitare i tentativi.
Route::post('/agent/enroll', [AgentEnrollmentController::class, 'enroll'])
    ->middleware('throttle:20,1')
    ->name('api.agent.enroll');

// Endpoint di licenza e di runtime per l'agente Windows in Python: il
// bot può eseguire il monitoraggio solo se il gestionale conferma che il
// cliente ha un contratto attivo e il modulo monitoraggio abilitato.
Route::middleware('agent.token')->group(function () {
    Route::post('/agent/license-check', [AgentLicenseController::class, 'check'])
        ->name('api.agent.license-check');

    Route::post('/agent/heartbeat', [AgentLicenseController::class, 'heartbeat'])
        ->name('api.agent.heartbeat');

    Route::get('/agent/config', [AgentLicenseController::class, 'config'])
        ->name('api.agent.config');
});

// NB: le rotte /api/relay/* NON stanno qui - il gestionale non le ospita
// mai (resta sempre privato, mai esposto). Sono nel progetto separato
// "wifire-relay-proxy", installato solo sulla VM proxy nella rete del
// cliente. Qui ci sono solo i comandi che CHIAMANO quel proxy dall'esterno
// (relay:pull-reports, relay:sync-machines in app/Console/Commands),
// tramite la rete privata Tailscale.

// Endpoint per registrare i report dei client monitorati e aggiornare lo
// stato della macchina nel gestionale.
Route::middleware('agent.token')->group(function () {
    Route::post('/agent/report', [AgentLicenseController::class, 'report'])
        ->name('api.agent.report');
});
