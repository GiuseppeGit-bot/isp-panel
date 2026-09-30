<?php

use App\Http\Middleware\AuthenticateMobileToken;
use App\Http\Middleware\EnsureUserIsRoot;
use App\Http\Middleware\VerifyDaneaSyncToken;
use App\Http\Middleware\VerifyVoiceAiToken;
use App\Http\Middleware\VerifyZammadWebhookToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'danea.token' => VerifyDaneaSyncToken::class,
            'voice.token' => VerifyVoiceAiToken::class,
            'zammad.token' => VerifyZammadWebhookToken::class,
            'root' => EnsureUserIsRoot::class,
            'mobile.token' => AuthenticateMobileToken::class,
            'permission' => PermissionMiddleware::class,
        ]);

        // Il gestionale gira dietro un reverse proxy nel homelab (Nginx
        // Proxy Manager, Traefik o simili, davanti alla VM Docker): senza
        // questo, Laravel ignora gli header X-Forwarded-* e genera link
        // http:// anche quando fuori è https://, oltre a vedere l'IP del
        // proxy invece di quello vero del client. Fidato solo dagli intervalli
        // di IP privati (copre qualunque proxy nella rete Docker/LAN del
        // homelab) - non "*", che fiderebbe di chiunque se la VM avesse mai
        // un IP pubblico diretto.
        $middleware->trustProxies(at: [
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
