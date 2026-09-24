<?php

namespace App\Http\Controllers\Api;

use App\Actions\FindCustomerBySpokenName;
use App\Actions\OpenVoiceTicket;
use App\Http\Controllers\Controller;
use App\Http\Requests\FindVoiceCustomerRequest;
use App\Http\Requests\StoreVoiceTicketRequest;
use App\Models\Customer;
use App\Models\CustomerSite;
use Illuminate\Http\JsonResponse;

/**
 * Endpoint consumati dall'assistente vocale AI (Voice API di GUI-CHIAMATE),
 * protetti dal middleware 'voice.token'. Non espongono dati sensibili dei
 * clienti: solo nome e sedi (l'assistente deve leggerli a voce).
 */
class VoiceAssistantController extends Controller
{
    public function findCustomer(FindVoiceCustomerRequest $request, FindCustomerBySpokenName $find): JsonResponse
    {
        $result = $find($request->string('name')->toString());

        return response()->json([
            'status' => $result['status'],
            'matches' => array_map(fn (array $match): array => [
                'customer_id' => $match['customer']->id,
                'name' => $match['customer']->name,
                'sites' => $match['customer']->sites
                    ->whereNull('danea_excluded_at')
                    ->map(fn (CustomerSite $site): array => [
                        'id' => $site->id,
                        'label' => $site->name ?: ($site->fullAddress() ?? "Sede {$site->id}"),
                        'city' => $site->city,
                    ])->values()->all(),
            ], $result['matches']),
        ]);
    }

    public function storeTicket(StoreVoiceTicketRequest $request, OpenVoiceTicket $openTicket): JsonResponse
    {
        $customer = Customer::query()->findOrFail($request->integer('customer_id'));
        $site = $request->filled('customer_site_id')
            ? CustomerSite::query()->find($request->integer('customer_site_id'))
            : null;

        $result = $openTicket(
            $customer,
            $site,
            $request->string('summary')->toString(),
            $request->string('transcript')->toString(),
            $request->integer('duration_seconds'),
            $request->boolean('general_internet_outage'),
        );

        if (isset($result['error'])) {
            return response()->json(['message' => $result['error']], $result['error'] === 'zammad_ticket_not_created' ? 502 : 422);
        }

        return response()->json($result, 201);
    }
}
