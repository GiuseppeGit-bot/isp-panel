<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBrasManagementIpRequest;
use App\Http\Requests\StoreNetworkKitRequest;
use App\Http\Requests\UpdateSubnetPoolRequest;
use App\Models\IpSubnet;
use App\Models\NetworkAccessServer;
use App\Models\NetworkBrasManagementIp;
use App\Models\NetworkKit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kit di rete, IP di management dei BRAS/NAS e assegnazione delle subnet ai pool dedicati.
 */
class NetworkKitController extends Controller
{
    public function store(StoreNetworkKitRequest $request): RedirectResponse
    {
        NetworkKit::query()->create([...$request->safe()->except('is_active'), 'is_active' => $request->boolean('is_active', true)]);

        return to_route('infrastructure.network-access-servers.index')->with('success', 'Kit di rete creato.');
    }

    public function update(StoreNetworkKitRequest $request, NetworkKit $kit): RedirectResponse
    {
        $kit->update([...$request->safe()->except('is_active'), 'is_active' => $request->boolean('is_active')]);

        return to_route('infrastructure.network-access-servers.index')->with('success', 'Kit di rete aggiornato.');
    }

    public function destroy(NetworkKit $kit): RedirectResponse
    {
        if ($kit->subnets()->exists()) {
            throw ValidationException::withMessages(['kit' => "Il kit {$kit->code} ha ancora subnet associate."]);
        }
        $kit->delete();

        return to_route('infrastructure.network-access-servers.index')->with('success', 'Kit di rete eliminato.');
    }

    public function storeManagementIp(StoreBrasManagementIpRequest $request, NetworkAccessServer $networkAccessServer): RedirectResponse
    {
        DB::transaction(function () use ($request, $networkAccessServer): void {
            $networkAccessServer = NetworkAccessServer::query()->lockForUpdate()->findOrFail($networkAccessServer->id);
            $isPrimary = $request->boolean('is_primary') || ! $networkAccessServer->managementIps()->exists();
            if ($isPrimary) {
                $networkAccessServer->managementIps()->update(['is_primary' => false]);
            }
            $networkAccessServer->managementIps()->create([...$request->safe()->except('is_primary'), 'is_primary' => $isPrimary]);
        });

        return to_route('infrastructure.network-access-servers.index')->with('success', 'IP di management aggiunto.');
    }

    public function destroyManagementIp(NetworkAccessServer $networkAccessServer, NetworkBrasManagementIp $managementIp): RedirectResponse
    {
        DB::transaction(function () use ($networkAccessServer, $managementIp): void {
            $managementIp->delete();
            // Un BRAS con IP di management ne mantiene sempre uno primario.
            if (! $networkAccessServer->managementIps()->where('is_primary', true)->exists()) {
                $networkAccessServer->managementIps()->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });

        return to_route('infrastructure.network-access-servers.index')->with('success', 'IP di management rimosso.');
    }

    public function updateSubnetPool(UpdateSubnetPoolRequest $request, IpSubnet $subnet): RedirectResponse
    {
        $subnet->update($request->validated());

        return to_route('ip-inventory.index')->with('success', 'Pool della subnet aggiornato.');
    }
}
