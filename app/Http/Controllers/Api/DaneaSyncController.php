<?php

namespace App\Http\Controllers\Api;

use App\Actions\SyncDaneaCustomers;
use App\Http\Controllers\Controller;
use App\Http\Requests\DaneaSyncRequest;
use App\Models\DaneaSyncCommand;
use Illuminate\Http\JsonResponse;

class DaneaSyncController extends Controller
{
    /**
     * Riceve il payload JSON dallo script Python di importazione Danea e
     * delega l'allineamento atomico all'azione di dominio. CodAnagr è la
     * chiave stabile; i record marcati NO arrivano soltanto come codici da
     * escludere, senza trasmettere la loro anagrafica.
     */
    public function sync(DaneaSyncRequest $request, SyncDaneaCustomers $syncCustomers): JsonResponse
    {
        $data = $request->validated();
        $result = $syncCustomers->execute(
            $data['customers'],
            $data['excluded_danea_codes'],
            $data['source_checksum'],
            $data['sync_command_id'] ?? null,
        );

        return response()->json([
            'status' => 'ok',
            ...$result,
        ]);
    }

    public function pendingCommand(): JsonResponse
    {
        $command = DaneaSyncCommand::query()
            ->where('status', 'pending')
            ->oldest()
            ->first();

        return response()->json([
            'status' => 'ok',
            'force_sync' => $command !== null,
            'sync_command_id' => $command?->id,
            'requested_at' => $command?->requested_at?->toIso8601String(),
        ]);
    }
}
