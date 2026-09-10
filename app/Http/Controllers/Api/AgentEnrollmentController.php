<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Machine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Auto-registrazione degli agenti: distribuire lo stesso token "di
 * iscrizione" a tutti i PC di un cliente (via GPO) invece di registrare
 * ogni macchina a mano una per una, richiesto esplicitamente per far
 * scalare la distribuzione automatica (setup-gpo.ps1) su tanti PC.
 *
 * Ogni PC, al primo avvio, chiama questo endpoint UNA VOLTA con il token
 * di iscrizione del cliente + il proprio hostname (già unico) - riceve
 * indietro un vero token di macchina (Machine::issueApiToken()), che salva
 * localmente e usa da quel momento in poi per /agent/license-check ecc.,
 * esattamente come una macchina registrata a mano.
 */
class AgentEnrollmentController extends Controller
{
    public function enroll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'hostname' => ['required', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'max:50'],
        ]);

        $enrollmentToken = (string) $request->bearerToken();
        if ($enrollmentToken === '') {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $customer = Customer::query()->where('agent_enrollment_token', $enrollmentToken)->first();
        if (! $customer || ! $customer->agent_monitoring_enabled) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        // Stesso PC che chiama di nuovo (es. reinstallazione): ritorna la
        // macchina già esistente invece di crearne una seconda con lo
        // stesso hostname - un nuovo token viene comunque emesso, quello
        // vecchio smette di funzionare (stesso comportamento di
        // "Rigenera token" già esistente per le macchine registrate a mano).
        $machine = Machine::query()
            ->where('customer_id', $customer->id)
            ->where('machine_id', $validated['hostname'])
            ->first();

        if ($machine === null) {
            $machine = $customer->machines()->create([
                'machine_id' => $validated['hostname'],
                'hostname' => $validated['hostname'],
                'platform' => $validated['platform'] ?? 'windows',
                'status' => 'pending',
                'enabled' => true,
            ]);
        } elseif (! $machine->enabled || $machine->revoked_at !== null) {
            // Una macchina revocata/disabilitata a mano non deve potersi
            // ri-registrare da sola con lo stesso token di iscrizione -
            // il tecnico l'ha spenta apposta.
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $plainTextToken = $machine->issueApiToken();

        return response()->json([
            'api_token' => $plainTextToken,
            'machine_id' => $machine->machine_id,
            'customer_id' => $customer->id,
        ]);
    }
}
