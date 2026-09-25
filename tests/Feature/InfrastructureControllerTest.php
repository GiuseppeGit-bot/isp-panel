<?php

namespace Tests\Feature;

use App\Models\InfrastructureNode;
use App\Models\InfrastructurePop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InfrastructureControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_with_view_permission_can_see_the_infrastructure_registry(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('infrastructure.view');
        $node = InfrastructureNode::factory()->create(['code' => 'NODO-BARI', 'name' => 'Nodo Bari']);
        InfrastructurePop::factory()->for($node, 'node')->create(['code' => 'POP-BARI', 'name' => 'POP Bari']);

        $this->actingAs($user)
            ->get(route('infrastructure.index'))
            ->assertOk()
            ->assertSee('Nodo Bari')
            ->assertSee('POP Bari');
    }

    public function test_a_user_with_edit_permission_can_create_the_infrastructure_hierarchy(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('infrastructure.view', 'infrastructure.edit');

        $this->actingAs($user)
            ->post(route('infrastructure.nodes.store'), [
                'code' => 'NODO-ROMA',
                'name' => 'Nodo Roma',
                'city' => 'Roma',
                'status' => 'active',
            ])
            ->assertRedirect(route('infrastructure.index'));

        $node = InfrastructureNode::query()->where('code', 'NODO-ROMA')->firstOrFail();

        $this->actingAs($user)
            ->post(route('infrastructure.pops.store'), [
                'infrastructure_node_id' => $node->id,
                'code' => 'POP-ROMA-01',
                'name' => 'POP Roma Centrale',
                'status' => 'active',
                'power_capacity_kw' => 12.5,
            ])
            ->assertRedirect(route('infrastructure.index'));

        $pop = InfrastructurePop::query()->where('code', 'POP-ROMA-01')->firstOrFail();

        $this->actingAs($user)
            ->post(route('infrastructure.racks.store'), [
                'infrastructure_pop_id' => $pop->id,
                'name' => 'RACK-A',
                'units_total' => 42,
                'units_used' => 20,
                'status' => 'active',
            ])
            ->assertRedirect(route('infrastructure.index'));

        $this->assertDatabaseHas('infrastructure_racks', [
            'infrastructure_pop_id' => $pop->id,
            'name' => 'RACK-A',
            'units_total' => 42,
            'units_used' => 20,
        ]);
    }

    public function test_a_rack_cannot_use_more_units_than_its_capacity(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('infrastructure.edit');
        $pop = InfrastructurePop::factory()->create();

        $this->actingAs($user)
            ->from(route('infrastructure.index'))
            ->post(route('infrastructure.racks.store'), [
                'infrastructure_pop_id' => $pop->id,
                'name' => 'RACK-PIENO',
                'units_total' => 12,
                'units_used' => 13,
                'status' => 'active',
            ])
            ->assertRedirect(route('infrastructure.index'))
            ->assertSessionHasErrors('units_used');

        $this->assertDatabaseMissing('infrastructure_racks', ['name' => 'RACK-PIENO']);
    }

    public function test_a_user_without_permission_cannot_manage_infrastructure(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user)->get(route('infrastructure.index'))->assertForbidden();
        $this->actingAs($user)->post(route('infrastructure.nodes.store'), [])->assertForbidden();
    }

    public function test_an_editor_can_create_an_uplink_and_a_topology_link(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('infrastructure.view', 'infrastructure.edit');
        $sourcePop = InfrastructurePop::factory()->create(['code' => 'POP-A']);
        $destinationPop = InfrastructurePop::factory()->create(['code' => 'POP-B']);

        $this->actingAs($user)->post(route('infrastructure.uplinks.store'), [
            'infrastructure_pop_id' => $sourcePop->id,
            'provider' => 'Transit Italia',
            'capacity_mbps' => 10000,
            'handoff_type' => 'fiber',
            'status' => 'active',
        ])->assertRedirect(route('infrastructure.network.index'));

        $this->actingAs($user)->post(route('infrastructure.links.store'), [
            'source_pop_id' => $sourcePop->id,
            'destination_pop_id' => $destinationPop->id,
            'name' => 'Dorsale A-B',
            'medium' => 'fiber',
            'capacity_mbps' => 1000,
            'status' => 'active',
        ])->assertRedirect(route('infrastructure.network.index'));

        $this->assertDatabaseHas('infrastructure_uplinks', ['provider' => 'Transit Italia', 'capacity_mbps' => 10000]);
        $this->assertDatabaseHas('infrastructure_links', ['name' => 'Dorsale A-B', 'source_pop_id' => $sourcePop->id, 'destination_pop_id' => $destinationPop->id]);
    }

    public function test_a_topology_link_requires_two_distinct_pops(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('infrastructure.edit');
        $pop = InfrastructurePop::factory()->create();

        $this->actingAs($user)->post(route('infrastructure.links.store'), [
            'source_pop_id' => $pop->id,
            'destination_pop_id' => $pop->id,
            'name' => 'Link non valido',
            'medium' => 'fiber',
            'capacity_mbps' => 1000,
            'status' => 'active',
        ])->assertSessionHasErrors('source_pop_id');
    }
}
