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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public function updateBlock(StoreIpBlockRequest $request, IpBlock $block): RedirectResponse
    {
        $data = $request->validated();
        if ($data['cidr'] !== $block->cidr) {
            $outside = $block->subnets()->pluck('cidr')->reject(fn (string $cidr) => $this->cidrContains($data['cidr'], $cidr));
            if ($outside->isNotEmpty()) {
                throw ValidationException::withMessages(['cidr' => 'Il nuovo blocco non contiene più le subnet: '.$outside->implode(', ').'.']);
            }
        }
        $block->update($data);

        return to_route('ip-inventory.index')->with('status', 'Blocco IP aggiornato.');
    }

    public function destroyBlock(IpBlock $block): RedirectResponse
    {
        if ($block->subnets()->exists()) {
            throw ValidationException::withMessages(['ipam' => "Il blocco {$block->name} contiene ancora delle subnet: eliminale prima."]);
        }
        $block->delete();

        return to_route('ip-inventory.index')->with('status', 'Blocco IP eliminato.');
    }

    public function updateSubnet(StoreIpSubnetRequest $request, IpSubnet $subnet): RedirectResponse
    {
        $data = $request->validated();
        if ($data['cidr'] !== $subnet->cidr) {
            $outside = $subnet->addresses()->pluck('address')->reject(fn (string $address) => $this->cidrContains($data['cidr'], $address.'/32'));
            if ($outside->isNotEmpty()) {
                throw ValidationException::withMessages(['cidr' => 'La nuova subnet non contiene più gli indirizzi: '.$outside->take(5)->implode(', ').'.']);
            }
        }
        $subnet->update($data);

        return to_route('ip-inventory.index')->with('status', 'Subnet aggiornata.');
    }

    public function destroySubnet(IpSubnet $subnet): RedirectResponse
    {
        DB::transaction(function () use ($subnet): void {
            $subnet = IpSubnet::query()->lockForUpdate()->findOrFail($subnet->id);
            $busy = $subnet->addresses()->where(fn ($q) => $q->where('status', '!=', 'free')->orWhereHas('activeAssignment'))->count();
            if ($busy > 0) {
                throw ValidationException::withMessages(['ipam' => "La subnet {$subnet->cidr} ha {$busy} indirizzi assegnati o riservati: liberali prima di eliminarla."]);
            }
            $subnet->delete();
        });

        return to_route('ip-inventory.index')->with('status', 'Subnet eliminata.');
    }

    public function destroyAddress(IpAddress $address): RedirectResponse
    {
        if ($address->status !== 'free' || $address->activeAssignment()->exists()) {
            throw ValidationException::withMessages(['ipam' => "L'indirizzo {$address->address} non è libero: rilascialo prima di eliminarlo."]);
        }
        $address->delete();

        return to_route('ip-inventory.index')->with('status', 'Indirizzo IP eliminato.');
    }

    /** True se `$inner` (IP o CIDR) sta interamente dentro la rete `$outer`. */
    private function cidrContains(string $outer, string $inner): bool
    {
        [$outerAddress, $outerPrefix] = array_pad(explode('/', $outer, 2), 2, 32);
        [$innerAddress, $innerPrefix] = array_pad(explode('/', $inner, 2), 2, 32);
        if ((int) $innerPrefix < (int) $outerPrefix) {
            return false;
        }
        $mask = (int) $outerPrefix === 0 ? 0 : (~0 << (32 - (int) $outerPrefix)) & 0xFFFFFFFF;

        return (ip2long($outerAddress) & $mask) === (ip2long($innerAddress) & $mask);
    }
}
