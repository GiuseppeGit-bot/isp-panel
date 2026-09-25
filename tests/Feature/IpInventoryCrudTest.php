<?php

namespace Tests\Feature;

use App\Models\IpAddress;
use App\Models\IpBlock;
use App\Models\IpSubnet;
use App\Models\SiteAssignment;
use App\Models\User;
use App\Services\IpAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IpInventoryCrudTest extends TestCase
{
    use RefreshDatabase;

    private function editor(): User
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.view', 'ip_inventory.edit');
        $this->actingAs($user);

        return $user;
    }

    public function test_a_block_can_be_renamed_and_only_shrunk_when_it_still_contains_its_subnets(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create(['cidr' => '79.16.0.0/16', 'name' => 'Vecchio']);
        IpSubnet::factory()->create(['ip_block_id' => $block->id, 'cidr' => '79.16.100.0/29']);

        $this->put(route('ip-inventory.blocks.update', $block), ['name' => 'Nuovo', 'cidr' => '79.16.0.0/16', 'type' => 'public'])->assertRedirect(route('ip-inventory.index'));
        $this->assertSame('Nuovo', $block->fresh()->name);

        $this->put(route('ip-inventory.blocks.update', $block), ['name' => 'Nuovo', 'cidr' => '80.0.0.0/16', 'type' => 'public'])->assertSessionHasErrors('cidr');
        $this->assertSame('79.16.0.0/16', $block->fresh()->cidr);
        $this->put(route('ip-inventory.blocks.update', $block), ['name' => 'Nuovo', 'cidr' => '79.16.100.0/24', 'type' => 'public'])->assertSessionHasNoErrors();
    }

    public function test_a_block_with_subnets_cannot_be_deleted_but_an_empty_one_can(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create();
        $subnet = IpSubnet::factory()->create(['ip_block_id' => $block->id]);

        $this->delete(route('ip-inventory.blocks.destroy', $block))->assertSessionHasErrors('ipam');
        $this->assertDatabaseHas('ip_blocks', ['id' => $block->id]);

        $subnet->delete();
        $this->delete(route('ip-inventory.blocks.destroy', $block))->assertRedirect(route('ip-inventory.index'));
        $this->assertDatabaseMissing('ip_blocks', ['id' => $block->id]);
    }

    public function test_a_subnet_cannot_be_resized_below_its_addresses_or_deleted_while_ips_are_in_use(): void
    {
        $this->editor();
        $block = IpBlock::factory()->create(['cidr' => '79.16.0.0/16']);
        $subnet = IpSubnet::factory()->create(['ip_block_id' => $block->id, 'cidr' => '79.16.100.0/24']);
        $free = IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'address' => '79.16.100.10', 'status' => 'free']);
        $used = IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'address' => '79.16.100.200', 'status' => 'free']);
        app(IpAssignmentService::class)->assign(SiteAssignment::factory()->create(['ip_assignment_id' => null]), 'static_ip', $used->id);

        $this->put(route('ip-inventory.subnets.update', $subnet), ['ip_block_id' => $block->id, 'cidr' => '79.16.100.0/28'])->assertSessionHasErrors('cidr');
        $this->put(route('ip-inventory.subnets.update', $subnet), ['ip_block_id' => $block->id, 'cidr' => '79.16.100.0/24', 'vlan_id' => 300, 'gateway' => '79.16.100.1'])->assertRedirect();
        $this->assertSame(300, $subnet->fresh()->vlan_id);

        $this->delete(route('ip-inventory.subnets.destroy', $subnet))->assertSessionHasErrors('ipam');
        $this->delete(route('ip-inventory.addresses.destroy', $used))->assertSessionHasErrors('ipam');
        $this->assertDatabaseHas('ip_addresses', ['id' => $used->id]);

        $this->delete(route('ip-inventory.addresses.destroy', $free))->assertRedirect();
        $this->assertDatabaseMissing('ip_addresses', ['id' => $free->id]);
    }

    public function test_a_subnet_with_only_free_addresses_can_be_deleted(): void
    {
        $this->editor();
        $subnet = IpSubnet::factory()->create();
        IpAddress::factory()->count(2)->create(['ip_subnet_id' => $subnet->id, 'status' => 'free']);

        $this->delete(route('ip-inventory.subnets.destroy', $subnet))->assertRedirect(route('ip-inventory.index'));
        $this->assertDatabaseMissing('ip_subnets', ['id' => $subnet->id]);
        $this->assertDatabaseCount('ip_addresses', 0);
    }

    public function test_edit_and_delete_routes_require_ip_inventory_edit(): void
    {
        $viewer = User::factory()->create(['role' => 'user']);
        $viewer->givePermissionTo('ip_inventory.view');
        $block = IpBlock::factory()->create();
        $subnet = IpSubnet::factory()->create();
        $address = IpAddress::factory()->create();

        $this->actingAs($viewer)->get(route('ip-inventory.index'))->assertOk();
        $this->actingAs($viewer)->put(route('ip-inventory.blocks.update', $block), ['name' => 'X', 'cidr' => $block->cidr, 'type' => 'public'])->assertForbidden();
        $this->actingAs($viewer)->delete(route('ip-inventory.blocks.destroy', $block))->assertForbidden();
        $this->actingAs($viewer)->delete(route('ip-inventory.subnets.destroy', $subnet))->assertForbidden();
        $this->actingAs($viewer)->delete(route('ip-inventory.addresses.destroy', $address))->assertForbidden();
    }
}
