<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Services\ZammadApiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Crea/aggiorna l'Organizzazione Zammad del cliente in background - non
 * deve far aspettare (né far fallire) il salvataggio del cliente per una
 * chiamata HTTP verso un servizio esterno.
 */
class SyncCustomerToZammadJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $customerId) {}

    public function handle(ZammadApiService $zammad): void
    {
        $customer = Customer::find($this->customerId);

        if (! $customer) {
            return;
        }

        $zammad->syncOrganization($customer);
    }
}
