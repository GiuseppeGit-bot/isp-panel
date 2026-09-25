<?php

namespace App\Services;

use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use App\Models\InfrastructurePop;
use App\Models\InfrastructureRack;
use App\Models\InfrastructureUplink;
use App\Models\IpAssignment;
use App\Models\NetworkAccessServer;
use App\Support\Network\TopologyLinkData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Garantisce che ogni modifica alla topologia fisica lasci la rete coerente:
 * porte non condivise, endpoint compatibili, nessun duplicato e nessuna
 * cancellazione che lasci orfani apparati o collegamenti. Le operazioni
 * mutanti girano in transazione con lock sulle righe coinvolte.
 */
class NetworkTopologyIntegrityService
{
    /** Tipo di mezzo => tipi di porta che lo possono terminare. */
    private const MEDIUM_PORTS = [
        'fiber' => ['sfp', 'sfp_plus', 'qsfp'],
        'ethernet' => ['ethernet', 'sfp', 'sfp_plus'],
        'radio' => ['radio'],
    ];

    public function createLink(TopologyLinkData $data): InfrastructureLink
    {
        return DB::transaction(function () use ($data): InfrastructureLink {
            $this->lockPorts($data);
            $this->assertLinkValid($data, null);

            return InfrastructureLink::query()->create($data->toAttributes());
        });
    }

    public function updateLink(InfrastructureLink $link, TopologyLinkData $data): InfrastructureLink
    {
        return DB::transaction(function () use ($link, $data): InfrastructureLink {
            $link = InfrastructureLink::query()->lockForUpdate()->findOrFail($link->id);
            $this->lockPorts($data);
            $this->assertLinkValid($data, $link);
            $link->update($data->toAttributes());

            return $link;
        });
    }

    /**
     * Elimina un'entità di topologia dopo aver verificato che la rete resti coerente.
     */
    public function delete(Model $model): void
    {
        DB::transaction(function () use ($model): void {
            $model = $model::query()->lockForUpdate()->findOrFail($model->getKey());

            match (true) {
                $model instanceof InfrastructureNode => $this->assertNodeDeletable($model),
                $model instanceof InfrastructurePop => $this->assertPopDeletable($model),
                $model instanceof InfrastructureRack => $this->assertRackDeletable($model),
                $model instanceof InfrastructureUplink => $this->assertUplinkDeletable($model),
                $model instanceof InfrastructureLink => $this->assertLinkDeletable($model),
                $model instanceof InfrastructureNodePort => $this->assertPortFree($model, 'eliminare'),
                $model instanceof NetworkAccessServer => $this->assertNasDeletable($model),
                default => null,
            };

            $model->delete();
        });
    }

    public function assertPortChangeAllowed(InfrastructureNodePort $port, string $newStatus, int $newNodeId): void
    {
        if (($newStatus !== 'enabled' || $newNodeId !== $port->infrastructure_node_id) && $port->isOccupied()) {
            throw $this->fail("La porta {$port->name} è collegata a un link: non può essere disabilitata o spostata.");
        }
    }

    public function assertPopMoveAllowed(InfrastructurePop $pop, int $newNodeId): void
    {
        if ($newNodeId === $pop->infrastructure_node_id) {
            return;
        }

        $usesPorts = InfrastructureLink::query()
            ->where(fn ($q) => $q->where('source_pop_id', $pop->id)->orWhere('destination_pop_id', $pop->id))
            ->where(fn ($q) => $q->whereNotNull('source_port_id')->orWhereNotNull('destination_port_id'))
            ->exists();
        if ($usesPorts) {
            throw $this->fail("Il POP {$pop->code} ha link su porte del nodo attuale: scollegali prima di spostarlo.");
        }
    }

    public function assertLinkValid(TopologyLinkData $data, ?InfrastructureLink $ignore): void
    {
        if ($data->sourcePopId === $data->destinationPopId) {
            throw $this->fail('Origine e destinazione del link devono essere POP diversi.');
        }

        $duplicate = InfrastructureLink::query()
            ->where('name', $data->name)
            ->where(function ($q) use ($data): void {
                $q->where(fn ($d) => $d->where('source_pop_id', $data->sourcePopId)->where('destination_pop_id', $data->destinationPopId))
                    ->orWhere(fn ($d) => $d->where('source_pop_id', $data->destinationPopId)->where('destination_pop_id', $data->sourcePopId));
            })
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
            ->exists();
        if ($duplicate) {
            throw $this->fail('Esiste già un link con lo stesso nome tra questi due POP (in una delle due direzioni).');
        }

        if (($data->sourcePortId === null) !== ($data->destinationPortId === null)) {
            throw $this->fail('Indica la porta su entrambi i lati del link, oppure su nessuno.');
        }
        if ($data->sourcePortId === null) {
            return;
        }
        if ($data->sourcePortId === $data->destinationPortId) {
            throw $this->fail('Le due estremità non possono usare la stessa porta.');
        }

        $source = InfrastructureNodePort::query()->findOrFail($data->sourcePortId);
        $destination = InfrastructureNodePort::query()->findOrFail($data->destinationPortId);
        $sourcePop = InfrastructurePop::query()->findOrFail($data->sourcePopId);
        $destinationPop = InfrastructurePop::query()->findOrFail($data->destinationPopId);

        foreach ([[$source, $sourcePop, 'origine'], [$destination, $destinationPop, 'destinazione']] as [$port, $pop, $side]) {
            if ($port->infrastructure_node_id !== $pop->infrastructure_node_id) {
                throw $this->fail("La porta {$port->name} ({$side}) non appartiene al nodo del POP {$pop->code}.");
            }
            if ($port->status !== 'enabled') {
                throw $this->fail("La porta {$port->name} ({$side}) è disabilitata.");
            }
            if (! in_array($port->port_type, self::MEDIUM_PORTS[$data->medium] ?? [], true)) {
                throw $this->fail("La porta {$port->name} ({$port->port_type}) non è compatibile con il mezzo {$data->medium}.");
            }
            if ($port->speed_mbps !== null && $port->speed_mbps < $data->capacityMbps) {
                throw $this->fail("La porta {$port->name} supporta {$port->speed_mbps} Mbps: capacità del link troppo alta.");
            }

            $occupied = InfrastructureLink::query()
                ->where(fn ($q) => $q->where('source_port_id', $port->id)->orWhere('destination_port_id', $port->id))
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
                ->exists();
            if ($occupied) {
                throw $this->fail("La porta {$port->name} è già occupata da un altro link.");
            }
        }
    }

    private function assertNodeDeletable(InfrastructureNode $node): void
    {
        if ($node->pops()->exists()) {
            throw $this->fail("Il nodo {$node->code} contiene ancora dei POP.");
        }
        foreach ($node->ports as $port) {
            $this->assertPortFree($port, 'eliminare il nodo con');
        }
    }

    private function assertPopDeletable(InfrastructurePop $pop): void
    {
        $blockers = array_filter([
            'rack' => $pop->racks()->exists(),
            'uplink' => $pop->uplinks()->exists(),
            'BRAS/NAS' => $pop->networkAccessServers()->exists(),
            'link topologici' => $this->linksOf($pop)->exists(),
        ]);
        if ($blockers !== []) {
            throw $this->fail("Il POP {$pop->code} ha ancora: ".implode(', ', array_keys($blockers)).'.');
        }
    }

    private function assertRackDeletable(InfrastructureRack $rack): void
    {
        if ($rack->units_used > 0) {
            throw $this->fail("Il rack {$rack->name} ha ancora {$rack->units_used} unità occupate.");
        }
    }

    private function assertUplinkDeletable(InfrastructureUplink $uplink): void
    {
        $pop = $uplink->pop;
        if ($uplink->status === 'active' && $this->hostsActiveNas($pop) && ! $this->hasOtherActiveConnectivity($pop, uplinkToIgnore: $uplink)) {
            throw $this->fail("L'uplink è l'unica connettività attiva del POP {$pop->code}, che ospita un BRAS/NAS attivo.");
        }
    }

    private function assertLinkDeletable(InfrastructureLink $link): void
    {
        if ($link->status !== 'active') {
            return;
        }

        foreach ([$link->sourcePop, $link->destinationPop] as $pop) {
            if ($this->hostsActiveNas($pop) && ! $this->hasOtherActiveConnectivity($pop, linkToIgnore: $link)) {
                throw $this->fail("Il link è l'unica connettività attiva del POP {$pop->code}, che ospita un BRAS/NAS attivo.");
            }
        }
    }

    private function assertNasDeletable(NetworkAccessServer $nas): void
    {
        $inUse = IpAssignment::query()
            ->where('status', '!=', 'released')
            ->whereHas('ipAddress.subnet', fn ($q) => $q->where('network_access_server_id', $nas->id))
            ->exists();
        if ($inUse) {
            throw $this->fail("Il BRAS/NAS {$nas->name} ha subnet con IP assegnati a servizi attivi.");
        }
        if ($nas->subnets()->exists()) {
            throw $this->fail("Il BRAS/NAS {$nas->name} ha ancora subnet dedicate: scollegale prima.");
        }
    }

    private function assertPortFree(InfrastructureNodePort $port, string $action): void
    {
        if ($port->isOccupied()) {
            throw $this->fail("Impossibile {$action} la porta {$port->name}: è collegata a un link.");
        }
    }

    private function linksOf(InfrastructurePop $pop)
    {
        return InfrastructureLink::query()->where(fn ($q) => $q->where('source_pop_id', $pop->id)->orWhere('destination_pop_id', $pop->id));
    }

    private function hostsActiveNas(InfrastructurePop $pop): bool
    {
        return $pop->networkAccessServers()->where('status', 'active')->exists();
    }

    private function hasOtherActiveConnectivity(InfrastructurePop $pop, ?InfrastructureUplink $uplinkToIgnore = null, ?InfrastructureLink $linkToIgnore = null): bool
    {
        $uplinks = $pop->uplinks()->where('status', 'active')->when($uplinkToIgnore, fn ($q) => $q->whereKeyNot($uplinkToIgnore->id))->exists();
        $links = $this->linksOf($pop)->where('status', 'active')->when($linkToIgnore, fn ($q) => $q->whereKeyNot($linkToIgnore->id))->exists();

        return $uplinks || $links;
    }

    private function lockPorts(TopologyLinkData $data): void
    {
        $ids = array_filter([$data->sourcePortId, $data->destinationPortId]);
        if ($ids !== []) {
            // Ordine stabile per evitare deadlock tra creazioni concorrenti.
            InfrastructureNodePort::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        }
    }

    private function fail(string $message): ValidationException
    {
        return ValidationException::withMessages(['topology' => $message]);
    }
}
