<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreNodePortRequest;
use App\Models\InfrastructureNodePort;
use App\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;

class NetworkPortController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function store(StoreNodePortRequest $request): RedirectResponse
    {
        InfrastructureNodePort::query()->create($request->validated());

        return to_route('infrastructure.network.index')->with('success', 'Porta creata.');
    }

    public function update(StoreNodePortRequest $request, InfrastructureNodePort $port): RedirectResponse
    {
        $this->topology->assertPortChangeAllowed($port, $request->validated('status'), (int) $request->validated('infrastructure_node_id'));
        $port->update($request->validated());

        return to_route('infrastructure.network.index')->with('success', 'Porta aggiornata.');
    }

    public function destroy(InfrastructureNodePort $port): RedirectResponse
    {
        $this->topology->delete($port);

        return to_route('infrastructure.network.index')->with('success', 'Porta eliminata.');
    }
}
