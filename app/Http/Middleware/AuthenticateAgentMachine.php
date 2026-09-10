<?php

namespace App\Http\Middleware;

use App\Models\Machine;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateAgentMachine
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainTextToken = (string) $request->bearerToken();

        if ($plainTextToken === '') {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $machine = Machine::query()
            ->with('customer')
            ->where('api_token_hash', hash('sha256', $plainTextToken))
            ->first();

        if (! $machine || ! $machine->enabled || $machine->revoked_at !== null) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $request->attributes->set('agentMachine', $machine);

        return $next($request);
    }
}
