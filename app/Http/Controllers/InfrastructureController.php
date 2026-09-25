<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInfrastructureLinkRequest;
use App\Http\Requests\StoreInfrastructureNodeRequest;
use App\Http\Requests\StoreInfrastructurePopRequest;
use App\Http\Requests\StoreInfrastructureRackRequest;
use App\Http\Requests\StoreInfrastructureUplinkRequest;
use App\Http\Requests\StoreNetworkAccessServerRequest;
use App\Models\FreeRadiusServer;
use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use App\Models\InfrastructurePop;
use App\Models\InfrastructureRack;
use App\Models\InfrastructureUplink;
use App\Models\NetworkAccessServer;
use App\Models\NetworkKit;
use App\Services\NetworkTopologyIntegrityService;
use App\Support\Network\TopologyLinkData;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class InfrastructureController extends Controller
{
    public function __construct(private readonly NetworkTopologyIntegrityService $topology) {}

    public function index(): View
    {
        return $this->renderInfrastructure('all');
    }

    public function nodesIndex(): View
    {
        return $this->renderInfrastructure('nodes');
    }

    public function popsIndex(): View
    {
        return $this->renderInfrastructure('pops');
    }

    public function racksIndex(): View
    {
        return $this->renderInfrastructure('racks');
    }

    private function renderInfrastructure(string $section): View
    {
        $nodes = InfrastructureNode::query()
            ->withCount('pops')
            ->orderBy('code')
            ->get();

        $pops = InfrastructurePop::query()
            ->with(['node:id,code,name'])
            ->withCount('racks')
            ->orderBy('code')
            ->get();

        $racks = InfrastructureRack::query()
            ->with('pop.node:id,code,name')
            ->orderBy('name')
            ->get();

        return view('infrastructure.index', compact('section', 'nodes', 'pops', 'racks'));
    }

    public function storeNode(StoreInfrastructureNodeRequest $request): RedirectResponse
    {
        InfrastructureNode::query()->create($request->validated());

        return to_route('infrastructure.nodes.index')->with('success', 'Nodo infrastruttura creato.');
    }

    public function updateNode(StoreInfrastructureNodeRequest $request, InfrastructureNode $node): RedirectResponse
    {
        $node->update($request->validated());

        return to_route('infrastructure.nodes.index')->with('success', 'Nodo aggiornato.');
    }

    public function destroyNode(InfrastructureNode $node): RedirectResponse
    {
        $this->topology->delete($node);

        return to_route('infrastructure.nodes.index')->with('success', 'Nodo eliminato.');
    }

    public function storePop(StoreInfrastructurePopRequest $request): RedirectResponse
    {
        InfrastructurePop::query()->create($request->validated());

        return to_route('infrastructure.pops.index')->with('success', 'POP creato.');
    }

    public function updatePop(StoreInfrastructurePopRequest $request, InfrastructurePop $pop): RedirectResponse
    {
        $this->topology->assertPopMoveAllowed($pop, (int) $request->validated('infrastructure_node_id'));
        $pop->update($request->validated());

        return to_route('infrastructure.pops.index')->with('success', 'POP aggiornato.');
    }

    public function destroyPop(InfrastructurePop $pop): RedirectResponse
    {
        $this->topology->delete($pop);

        return to_route('infrastructure.pops.index')->with('success', 'POP eliminato.');
    }

    public function storeRack(StoreInfrastructureRackRequest $request): RedirectResponse
    {
        InfrastructureRack::query()->create($request->validated());

        return to_route('infrastructure.racks.index')->with('success', 'Rack creato.');
    }

    public function updateRack(StoreInfrastructureRackRequest $request, InfrastructureRack $rack): RedirectResponse
    {
        $rack->update($request->validated());

        return to_route('infrastructure.racks.index')->with('success', 'Rack aggiornato.');
    }

    public function destroyRack(InfrastructureRack $rack): RedirectResponse
    {
        $this->topology->delete($rack);

        return to_route('infrastructure.racks.index')->with('success', 'Rack eliminato.');
    }

    public function networkIndex(): View
    {
        return $this->renderNetwork('all');
    }

    public function uplinksIndex(): View
    {
        return $this->renderNetwork('uplinks');
    }

    public function linksIndex(): View
    {
        return $this->renderNetwork('links');
    }

    public function networkAccessServersIndex(): View
    {
        return $this->renderNetwork('nas');
    }

    private function renderNetwork(string $section): View
    {
        $pops = InfrastructurePop::query()->with('node:id,code')->orderBy('code')->get();
        $uplinks = InfrastructureUplink::query()->with('pop.node:id,code')->latest()->get();
        $links = InfrastructureLink::query()->with(['sourcePop:id,code', 'destinationPop:id,code', 'sourcePort:id,name', 'destinationPort:id,name'])->latest()->get();
        $networkAccessServers = NetworkAccessServer::query()->with(['pop:id,code', 'freeRadiusServer:id,name', 'managementIps'])->latest()->get();
        $freeRadiusServers = FreeRadiusServer::query()->orderBy('name')->get(['id', 'name']);
        $ports = InfrastructureNodePort::query()->with('node:id,code')->orderBy('infrastructure_node_id')->orderBy('name')->get();
        $nodes = InfrastructureNode::query()->orderBy('code')->get(['id', 'code']);
        $kits = NetworkKit::query()->withCount('subnets')->orderBy('code')->get();

        return view('infrastructure.network', compact('section', 'pops', 'uplinks', 'links', 'networkAccessServers', 'freeRadiusServers', 'ports', 'nodes', 'kits'));
    }

    public function storeUplink(StoreInfrastructureUplinkRequest $request): RedirectResponse
    {
        InfrastructureUplink::query()->create($request->validated());

        return to_route('infrastructure.uplinks.index')->with('success', 'Uplink creato.');
    }

    public function updateUplink(StoreInfrastructureUplinkRequest $request, InfrastructureUplink $uplink): RedirectResponse
    {
        $uplink->update($request->validated());

        return to_route('infrastructure.uplinks.index')->with('success', 'Uplink aggiornato.');
    }

    public function destroyUplink(InfrastructureUplink $uplink): RedirectResponse
    {
        $this->topology->delete($uplink);

        return to_route('infrastructure.uplinks.index')->with('success', 'Uplink eliminato.');
    }

    public function storeLink(StoreInfrastructureLinkRequest $request): RedirectResponse
    {
        $this->topology->createLink(TopologyLinkData::fromValidated($request->validated()));

        return to_route('infrastructure.links.index')->with('success', 'Link topologico creato.');
    }

    public function updateLink(StoreInfrastructureLinkRequest $request, InfrastructureLink $link): RedirectResponse
    {
        $this->topology->updateLink($link, TopologyLinkData::fromValidated($request->validated()));

        return to_route('infrastructure.links.index')->with('success', 'Link aggiornato.');
    }

    public function destroyLink(InfrastructureLink $link): RedirectResponse
    {
        $this->topology->delete($link);

        return to_route('infrastructure.links.index')->with('success', 'Link eliminato.');
    }

    public function storeNetworkAccessServer(StoreNetworkAccessServerRequest $request): RedirectResponse
    {
        NetworkAccessServer::query()->create($request->validated());

        return to_route('infrastructure.network-access-servers.index')->with('success', 'BRAS / NAS creato.');
    }

    public function updateNetworkAccessServer(StoreNetworkAccessServerRequest $request, NetworkAccessServer $networkAccessServer): RedirectResponse
    {
        $networkAccessServer->update($request->validated());

        return to_route('infrastructure.network-access-servers.index')->with('success', 'BRAS / NAS aggiornato.');
    }

    public function destroyNetworkAccessServer(NetworkAccessServer $networkAccessServer): RedirectResponse
    {
        $this->topology->delete($networkAccessServer);

        return to_route('infrastructure.network-access-servers.index')->with('success', 'BRAS / NAS eliminato.');
    }
}
