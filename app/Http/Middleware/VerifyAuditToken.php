<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protegge gli endpoint del bot "Audit Centralizzato" (Zabbix + OSINT) con
 * un bearer token statico (AUDIT_INGEST_TOKEN in .env) - stesso principio
 * di VerifyDaneaSyncToken, ma con un segreto separato e indipendente: i due
 * script esterni non devono condividere lo stesso token.
 */
class VerifyAuditToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.audit_ingest.token');
        $provided = (string) $request->bearerToken();

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        return $next($request);
    }
}
