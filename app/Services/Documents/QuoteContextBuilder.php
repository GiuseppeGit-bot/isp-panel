<?php

namespace App\Services\Documents;

use App\Support\Documents\QuoteGenerationRequest;

/**
 * Come PlaceholderContextBuilder, ma per un preventivo: non c'e' ancora un
 * servizio attivo (SiteAssignment), quindi l'offerta e i dati commerciali
 * vengono da un piano tariffario scelto a mano, non da un servizio esistente.
 */
class QuoteContextBuilder
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function build(QuoteGenerationRequest $request): array
    {
        $site = $request->site->loadMissing('customer');
        $customer = $site->customer;
        $plan = $request->servicePlan;

        return [
            'customer' => [
                'name' => $customer->name,
                'vat_number' => $customer->vat_number,
                'email' => $customer->email,
                'phone' => $customer->phone,
            ],
            'site' => [
                'name' => $site->name,
                'address' => $site->address,
                'city' => $site->city,
                'province' => $site->province,
                'postal_code' => $site->postal_code,
                'full_address' => $site->fullAddress(),
            ],
            'offer' => [
                'name' => $plan->name,
                'service_type' => $plan->service_type,
                'bandwidth_down_mbps' => $plan->bandwidth_down_mbps,
                'bandwidth_up_mbps' => $plan->bandwidth_up_mbps,
                'monthly_price' => number_format((float) $plan->monthly_price, 2, ',', '.'),
            ],
            'quote' => [
                'setup_price' => $request->setupPrice !== null ? number_format($request->setupPrice, 2, ',', '.') : null,
                'valid_until' => $request->validUntil?->format('d/m/Y'),
                'notes' => $request->notes,
            ],
        ];
    }
}
