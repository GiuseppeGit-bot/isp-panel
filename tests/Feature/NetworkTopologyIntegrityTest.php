<?php

namespace Tests\Feature;

use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use App\Models\InfrastructurePop;
use App\Models\InfrastructureRack;
use App\Models\IpAddress;
use App\Models\IpSubnet;
use App\Models\NetworkAccessServer;
use App\Models\SiteAssignment;
use App\Services\IpAssignmentService;
use App\Services\NetworkTopologyIntegrityService;
use App\Support\Network\TopologyLinkData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NetworkTopologyIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private NetworkTopologyIntegrityService $topology;

    protected function setUp(): void
    {
        parent::setUp();
        $this->topology = app(NetworkTopologyIntegrityService::class);
    }

    /** @return array{0: InfrastructurePop, 1: InfrastructureNodePort} */
    private function endpoint(string $portType = 'sfp_plus', int $speed = 10000): array
    {
        $node = InfrastructureNode::factory()->create();
        $pop = InfrastructurePop::factory()->for($node, 'node')->create();
        $port = InfrastructureNodePort::factory()->for($node, 'node')->create(['port_type' => $portType, 'speed_mbps' => $speed]);

        return [$pop, $port];
    }

    private function data(InfrastructurePop $a, InfrastructurePop $b, ?InfrastructureNodePort $pa, ?InfrastructureNodePort $pb, string $name = 'L1', string $medium = 'fiber', int $capacity = 1000): TopologyLinkData
    {
        return new TopologyLinkData($a->id, $b->id, $name, $medium, $capacity, 'active', $pa?->id, $pb?->id);
    }

    private function assertRejected(callable $callback, string $fragment): void
    {
        try {
            $callback();
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($fragment, $e->errors()['topology'][0]);
        }
    }

    public function test_a_valid_link_on_free_ports_is_created(): void
    {
        [$a, $pa] = $this->endpoint();
        [$b, $pb] = $this->endpoint();

        $link = $this->topology->createLink($this->data($a, $b, $pa, $pb));

        $this->assertSame($pa->id, $link->source_port_id);
        $this->assertTrue($pa->isOccupied());
    }

    public function test_a_port_already_used_by_another_link_is_rejected_on_either_side(): void
    {
        [$a, $pa] = $this->endpoint();
        [$b, $pb] = $this->endpoint();
        [$c, $pc] = $this->endpoint();
        $this->topology->createLink($this->data($a, $b, $pa, $pb));

        $this->assertRejected(fn () => $this->topology->createLink($this->data($c, $a, $pc, $pa, 'L2')), 'già occupata');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($c, $b, $pc, $pb, 'L3')), 'già occupata');
        $this->assertDatabaseCount('infrastructure_links', 1);
    }

    public function test_duplicate_links_between_the_same_pops_are_rejected_in_both_directions(): void
    {
        [$a, $pa] = $this->endpoint();
        [$b, $pb] = $this->endpoint();
        $this->topology->createLink($this->data($a, $b, $pa, $pb));

        $this->assertRejected(fn () => $this->topology->createLink($this->data($b, $a, null, null)), 'Esiste già un link');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($a, $a, null, null, 'X')), 'POP diversi');
    }

    public function test_incompatible_endpoints_are_rejected(): void
    {
        [$a, $pa] = $this->endpoint('ethernet');
        [$b, $pb] = $this->endpoint('sfp_plus');
        [$c, $pc] = $this->endpoint('sfp_plus', 100);
        [$d, $pd] = $this->endpoint('sfp_plus');
        $foreign = InfrastructureNodePort::factory()->create();

        $this->assertRejected(fn () => $this->topology->createLink($this->data($a, $b, $pa, $pb, 'M')), 'non è compatibile con il mezzo');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($b, $c, $pb, $pc, 'S', 'fiber', 1000)), 'capacità del link troppo alta');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($b, $d, $foreign, $pd, 'F')), 'non appartiene al nodo');
        $this->assertRejected(fn () => $this->topology->createLink($this->data($b, $d, $pb, null, 'P')), 'entrambi i lati');
    }

    public function test_deleting_entities_that_would_break_the_topology_is_blocked(): void
    {
        [$a, $pa] = $this->endpoint();
        [$b, $pb] = $this->endpoint();
        $link = $this->topology->createLink($this->data($a, $b, $pa, $pb));

        $this->assertRejected(fn () => $this->topology->delete($pa), 'collegata a un link');
        $this->assertRejected(fn () => $this->topology->delete($a->node), 'contiene ancora dei POP');
        $this->assertRejected(fn () => $this->topology->delete($a), 'link topologici');
        $this->assertRejected(fn () => $this->topology->delete(InfrastructureRack::query()->create(['infrastructure_pop_id' => $a->id, 'name' => 'R1', 'units_total' => 42, 'units_used' => 4, 'status' => 'active'])), 'unità occupate');

        NetworkAccessServer::factory()->for($b, 'pop')->create();
        $this->assertRejected(fn () => $this->topology->delete($link), "unica connettività attiva del POP {$b->code}");

        $this->extraLinkFor($b);
        $this->topology->delete($link);
        $this->assertDatabaseMissing('infrastructure_links', ['id' => $link->id]);
    }

    private function extraLinkFor(InfrastructurePop $pop): InfrastructureLink
    {
        return InfrastructureLink::factory()->create(['source_pop_id' => $pop->id]);
    }

    public function test_a_bras_with_assigned_pool_ips_cannot_be_deleted(): void
    {
        $nas = NetworkAccessServer::factory()->create();
        $subnet = IpSubnet::factory()->create(['network_access_server_id' => $nas->id]);
        $address = IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'status' => 'free']);
        app(IpAssignmentService::class)->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $address->id);

        $this->assertRejected(fn () => $this->topology->delete($nas), 'IP assegnati');
    }
}
