<?php

namespace Tests\Feature;

use App\Models\InfrastructureLink;
use App\Models\InfrastructureNode;
use App\Models\InfrastructureNodePort;
use App\Models\InfrastructurePop;
use App\Models\IpAddress;
use App\Models\IpAssignment;
use App\Models\NetworkAccessServer;
use App\Models\NetworkKit;
use App\Models\SiteAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NetworkRoutesRbacTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string ...$permissions): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo($permissions);

        return $user;
    }

    /** @return list<array{0: string, 1: string, 2: array<string, mixed>}> */
    private function managedRoutes(): array
    {
        $node = InfrastructureNode::factory()->create();
        $pop = InfrastructurePop::factory()->for($node, 'node')->create();
        $link = InfrastructureLink::factory()->create();
        $nas = NetworkAccessServer::factory()->create();
        $port = InfrastructureNodePort::factory()->create();
        $kit = NetworkKit::factory()->create();

        return [
            ['put', route('infrastructure.nodes.update', $node), []],
            ['delete', route('infrastructure.nodes.destroy', $node), []],
            ['delete', route('infrastructure.pops.destroy', $pop), []],
            ['delete', route('infrastructure.links.destroy', $link), []],
            ['delete', route('infrastructure.network-access-servers.destroy', $nas), []],
            ['post', route('infrastructure.management-ips.store', $nas), ['management_ip' => '10.0.0.1']],
            ['post', route('infrastructure.ports.store'), []],
            ['delete', route('infrastructure.ports.destroy', $port), []],
            ['post', route('infrastructure.kits.store'), []],
            ['delete', route('infrastructure.kits.destroy', $kit), []],
        ];
    }

    public function test_management_routes_require_network_manage(): void
    {
        $routes = $this->managedRoutes();
        $nodesBefore = InfrastructureNode::query()->count();

        foreach ([$this->userWith(), $this->userWith('network.view', 'ip_inventory.edit', 'ipam.assign')] as $user) {
            foreach ($routes as [$method, $url, $payload]) {
                $this->actingAs($user)->{$method}($url, $payload)->assertForbidden();
            }
        }
        $this->assertDatabaseCount('infrastructure_nodes', $nodesBefore);
    }

    public function test_view_only_users_can_read_but_not_write(): void
    {
        $viewer = $this->userWith('network.view');

        $this->actingAs($viewer)->get(route('infrastructure.network.index'))->assertOk();
        $this->actingAs($viewer)->post(route('infrastructure.links.store'), [])->assertForbidden();
    }

    public function test_ipam_assignment_routes_require_ipam_assign(): void
    {
        $address = IpAddress::factory()->create(['status' => 'free']);
        $assignment = SiteAssignment::factory()->create(['ip_assignment_id' => null]);
        $payload = ['site_assignment_id' => $assignment->id, 'connection_type' => 'static_ip'];

        $this->actingAs($this->userWith('network.manage', 'ip_inventory.edit'))
            ->post(route('ip-inventory.addresses.assign', $address), $payload)->assertForbidden();
        $this->assertSame('free', $address->fresh()->status);

        $operator = $this->userWith('ipam.assign');
        $this->actingAs($operator)->post(route('ip-inventory.addresses.assign', $address), $payload)
            ->assertRedirect(route('ip-inventory.index'));
        $this->assertSame('assigned', $address->fresh()->status);

        $ip = IpAssignment::query()->where('ip_address_id', $address->id)->firstOrFail();
        $this->actingAs($this->userWith('network.manage'))->post(route('ip-inventory.assignments.release', $ip))->assertForbidden();
        $this->actingAs($operator)->post(route('ip-inventory.assignments.release', $ip))->assertRedirect();
        $this->assertSame('free', $address->fresh()->status);
    }

    public function test_topology_violations_surface_as_validation_errors_through_the_ui(): void
    {
        $user = $this->userWith('network.manage');
        $node = InfrastructureNode::factory()->create();
        $popA = InfrastructurePop::factory()->for($node, 'node')->create();
        $popB = InfrastructurePop::factory()->create();
        $port = InfrastructureNodePort::factory()->for($node, 'node')->create();
        $other = InfrastructureNodePort::factory()->for($popB->node, 'node')->create();
        $payload = ['source_pop_id' => $popA->id, 'destination_pop_id' => $popB->id, 'name' => 'L1', 'medium' => 'fiber', 'capacity_mbps' => 1000, 'status' => 'active', 'source_port_id' => $port->id, 'destination_port_id' => $other->id];

        $this->actingAs($user)->post(route('infrastructure.links.store'), $payload)->assertRedirect(route('infrastructure.links.index'));
        $this->actingAs($user)->post(route('infrastructure.links.store'), [...$payload, 'name' => 'L2'])->assertSessionHasErrors('topology');
        $this->assertDatabaseCount('infrastructure_links', 1);
        $this->actingAs($user)->delete(route('infrastructure.pops.destroy', $popA))->assertSessionHasErrors('topology');
    }

    public function test_management_ips_keep_exactly_one_primary(): void
    {
        $user = $this->userWith('network.manage');
        $nas = NetworkAccessServer::factory()->create();

        $this->actingAs($user)->post(route('infrastructure.management-ips.store', $nas), ['management_ip' => '10.0.0.1']);
        $this->actingAs($user)->post(route('infrastructure.management-ips.store', $nas), ['management_ip' => '10.0.0.2', 'is_primary' => true]);

        $this->assertSame(['10.0.0.2'], $nas->managementIps()->where('is_primary', true)->pluck('management_ip')->all());
    }

    public function test_each_network_section_has_its_own_page_and_sidebar_entry(): void
    {
        $user = $this->userWith('network.view');

        $uplinks = $this->actingAs($user)->get(route('infrastructure.uplinks.index'))->assertOk();
        $uplinks->assertSee('id="uplink"', false)->assertDontSee('id="topology"', false)->assertDontSee('id="nas"', false);

        $links = $this->actingAs($user)->get(route('infrastructure.links.index'))->assertOk();
        $links->assertSee('id="topology"', false)->assertSee('id="ports"', false)->assertDontSee('id="uplink"', false)->assertDontSee('id="nas"', false);

        $nas = $this->actingAs($user)->get(route('infrastructure.network-access-servers.index'))->assertOk();
        $nas->assertSee('id="nas"', false)->assertSee('id="kits"', false)->assertDontSee('id="uplink"', false)->assertDontSee('id="topology"', false);

        $this->actingAs($this->userWith())->get(route('infrastructure.links.index'))->assertForbidden();
    }

    public function test_nodes_pops_and_racks_have_separate_pages(): void
    {
        $user = $this->userWith('network.view');

        $this->actingAs($user)->get(route('infrastructure.nodes.index'))->assertOk()
            ->assertSee('id="node"', false)->assertDontSee('id="pop"', false)->assertDontSee('id="rack"', false);
        $this->actingAs($user)->get(route('infrastructure.pops.index'))->assertOk()
            ->assertSee('id="pop"', false)->assertDontSee('id="node"', false)->assertDontSee('id="rack"', false);
        $this->actingAs($user)->get(route('infrastructure.racks.index'))->assertOk()
            ->assertSee('id="rack"', false)->assertDontSee('id="node"', false)->assertDontSee('id="pop"', false);
        $this->actingAs($this->userWith())->get(route('infrastructure.pops.index'))->assertForbidden();
    }
}
