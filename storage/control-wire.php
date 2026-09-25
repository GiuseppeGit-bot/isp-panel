<?php
function sub($p,$a,$b){$s=file_get_contents($p);if(!str_contains($s,$a)){fwrite(STDERR,"MISSING in $p: ".substr($a,0,90)."\n");exit(1);}file_put_contents($p,str_replace($a,$b,$s));}
$r='routes/web.php';
sub($r,"use App\Http\Controllers\ProfileController;","use App\Http\Controllers\ProfileController;\nuse App\Http\Controllers\ServiceControlController;");
sub($r,"    Route::get('/clients/{customer}/diagnostics', [DiagnosticsController::class, 'show'])","    Route::prefix('/clients/{customer}/control')->name('clients.control.')->middleware('permission:services.control')->group(function () {
        Route::get('/', [ServiceControlController::class, 'index'])->name('index');
        Route::get('/services/{assignment}/pppoe-status', [ServiceControlController::class, 'pppoeStatus'])->name('pppoe-status');
        Route::get('/services/{assignment}/sessions', [ServiceControlController::class, 'sessions'])->name('sessions');
        Route::get('/services/{assignment}/sessions/export', [ServiceControlController::class, 'exportSessions'])->name('sessions.export');
        Route::post('/services/{assignment}/ping', [ServiceControlController::class, 'ping'])->name('ping');
        Route::get('/services/{assignment}/traffic', [ServiceControlController::class, 'traffic'])->name('traffic');
    });

    Route::get('/clients/{customer}/diagnostics', [DiagnosticsController::class, 'show'])");
sub('app/Providers/AppServiceProvider.php',"        \$this->app->bind(NetworkDeviceProbe::class, RouterosApiProbe::class);","        \$this->app->bind(NetworkDeviceProbe::class, RouterosApiProbe::class);\n        \$this->app->bind(\App\Contracts\NasTrafficReader::class, \App\Services\Network\RouterosTrafficReader::class);\n        \$this->app->bind(\App\Contracts\PingRunner::class, \App\Services\Network\SystemPingRunner::class);");
// ping nel container PHP
sub('Dockerfile',"        curl \\n","        curl \\n        iputils-ping \\n");
