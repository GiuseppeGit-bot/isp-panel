<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignIpAddressRequest;
use App\Http\Requests\StoreIpAddressRequest;
use App\Http\Requests\StoreIpBlockRequest;
use App\Http\Requests\StoreIpSubnetRequest;
use App\Models\IpAddress;
use App\Models\IpAssignment;
use App\Models\IpBlock;
use App\Models\IpSubnet;
use App\Models\SiteAssignment;
use App\Services\IpAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class IpInventoryController extends Controller
{
    public function index(): View
    {
        $blocks = IpBlock::query()
            ->withCount('subnets')
            ->orderBy('name')
            ->paginate(25, ['*'], 'blocks_page')
            ->withQueryString();
        $subnets = IpSubnet::query()
            ->with('block:id,name')
            ->withCount('addresses')
            ->orderBy('cidr')
            ->paginate(25, ['*'], 'subnets_page')
            ->withQueryString();
        $addresses = IpAddress::query()
            ->with(['subnet.block:id,name', 'activeAssignment'])
            ->latest()
            ->paginate(25, ['*'], 'addresses_page')
            ->withQueryString();
        $assignableServices = SiteAssignment::query()->with('site:id,name')->where('status', '!=', 'released')->orderByDesc('id')->limit(200)->get();
        $blockOptions = IpBlock::query()->orderBy('cidr')->cursor();
        $subnetOptions = IpSubnet::query()->orderBy('cidr')->cursor();

        return view('ip-inventory.index', compact('blocks', 'subnets', 'addresses', 'blockOptions', 'subnetOptions', 'assignableServices'));
    }

    public function storeBlock(StoreIpBlockRequest $request): RedirectResponse
    {
        IpBlock::query()->create($request->validated());

        return to_route('ip-inventory.index')->with('success', 'Blocco IP creato.');
    }

    public function storeSubnet(StoreIpSubnetRequest $request): RedirectResponse
    {
        IpSubnet::query()->create($request->validated());

        return to_route('ip-inventory.index')->with('success', 'Subnet creata.');
    }

    public function storeAddress(StoreIpAddressRequest $request): RedirectResponse
    {
        IpAddress::query()->create($request->validated());

        return to_route('ip-inventory.index')->with('success', 'Indirizzo IP creato.');
    }

    public function assignAddress(AssignIpAddressRequest $request, IpAddress $address, IpAssignmentService $service): RedirectResponse
    {
        $assignment = SiteAssignment::query()->findOrFail($request->integer('site_assignment_id'));
        $service->assign($assignment, $request->validated('connection_type'), $address->id);

        return to_route('ip-inventory.index')->with('success', "Indirizzo {$address->address} assegnato.");
    }

    public function releaseAssignment(IpAssignment $ipAssignment, IpAssignmentService $service): RedirectResponse
    {
        $service->release($ipAssignment);

        return to_route('ip-inventory.index')->with('success', 'Assegnazione IP rilasciata.');
    }
}
