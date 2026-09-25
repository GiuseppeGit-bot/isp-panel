<?php

use App\Http\Controllers\Api\DaneaSyncController;
use App\Http\Controllers\Api\VoiceAssistantController;
use Illuminate\Support\Facades\Route;

// Endpoint consumato dallo script Python esterno di importazione Danea.
// Protetto dal middleware 'danea.token' (bearer token statico via env()).
Route::post('/danea/sync', [DaneaSyncController::class, 'sync'])
    ->middleware('danea.token')
    ->name('api.danea.sync');

Route::get('/danea/sync-command', [DaneaSyncController::class, 'pendingCommand'])
    ->middleware('danea.token')
    ->name('api.danea.sync-command');

// Assistente vocale AI (Voice API di GUI-CHIAMATE): cerca il cliente dal
// nome pronunciato e apre il ticket Zammad a fine chiamata.
// Protetti dal middleware 'voice.token' (bearer token statico via env()).
Route::middleware('voice.token')->prefix('voice')->group(function (): void {
    Route::post('/find-customer', [VoiceAssistantController::class, 'findCustomer'])
        ->name('api.voice.find-customer');
    Route::post('/find-customer-by-phone', [VoiceAssistantController::class, 'findCustomerByPhone'])
        ->name('api.voice.find-customer-by-phone');
    Route::post('/connection-status', [VoiceAssistantController::class, 'connectionStatus'])
        ->name('api.voice.connection-status');
    Route::post('/tickets', [VoiceAssistantController::class, 'storeTicket'])
        ->name('api.voice.tickets');
});
