<?php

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
