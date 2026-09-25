<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInfrastructureNodePortRequest;
use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use App\Services\NetworkTopologyIntegrityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Porte di un apparato. Lo stato "usata/libera" lo mantiene il servizio di integrità
 * quando si creano ed eliminano i link; qui si gestisce l'anagrafica della porta.
 */
class InfrastructureNodePortController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(InfrastructureNode $node): View
    {
        $ports = $node->ports()->orderBy('name')->get();
        $occupied = InfrastructureLink::query()->whereIn('source_port_id', $ports->pluck('id'))->pluck('source_port_id')
            ->merge(InfrastructureLink::query()->whereIn('target_port_id', $ports->pluck('id'))->pluck('target_port_id'))->all();

        return view('infrastructure.nodes.ports.index', ['node' => $node, 'ports' => $ports, 'occupied' => $occupied]);
    }

    public function create(InfrastructureNode $node): View
    {
        return view('infrastructure.nodes.ports.form', ['node' => $node, 'port' => new InfrastructureNodePort(['port_type' => 'ethernet', 'status' => 'available']), 'mode' => 'create']);
    }

    public function store(StoreInfrastructureNodePortRequest $request, InfrastructureNode $node): RedirectResponse
    {
        $node->ports()->create($request->validated());

        return to_route('infrastructure.nodes.ports.index', $node)->with('status', 'Porta creata.');
    }

    public function edit(InfrastructureNode $node, InfrastructureNodePort $port): View
    {
        return view('infrastructure.nodes.ports.form', ['node' => $node, 'port' => $port, 'mode' => 'edit']);
    }

    public function update(StoreInfrastructureNodePortRequest $request, InfrastructureNode $node, InfrastructureNodePort $port): RedirectResponse
    {
        $this->topology->assertPortChangeAllowed($port, $request->validated('status'));
        $port->update($request->validated());

        return to_route('infrastructure.nodes.ports.index', $node)->with('status', 'Porta aggiornata.');
    }

    public function destroy(InfrastructureNode $node, InfrastructureNodePort $port): RedirectResponse
    {
        $this->topology->delete($port);

        return to_route('infrastructure.nodes.ports.index', $node)->with('status', 'Porta eliminata.');
    }
}
