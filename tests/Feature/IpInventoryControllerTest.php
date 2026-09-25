<?php

namespace Tests\Feature;

use App\Models\IpBlock;
use App\Models\IpSubnet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IpInventoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_editor_can_create_a_block_subnet_and_address(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.view', 'ip_inventory.edit');

        $this->actingAs($user)->post(route('ip-inventory.blocks.store'), [
            'name' => 'Blocco Roma', 'cidr' => '79.16.100.0/22', 'type' => 'public',
        ])->assertRedirect(route('ip-inventory.index'));

        $blockId = (int) IpBlock::query()->value('id');
        $this->actingAs($user)->post(route('ip-inventory.subnets.store'), [
            'ip_block_id' => $blockId, 'cidr' => '79.16.100.0/29', 'gateway' => '79.16.100.1', 'vlan_id' => 120,
        ])->assertRedirect(route('ip-inventory.index'));

        $subnetId = (int) IpSubnet::query()->value('id');
        $this->actingAs($user)->post(route('ip-inventory.addresses.store'), [
            'ip_subnet_id' => $subnetId, 'address' => '79.16.100.2', 'type' => 'customer', 'status' => 'free',
        ])->assertRedirect(route('ip-inventory.index'));

        $this->assertDatabaseHas('ip_addresses', ['address' => '79.16.100.2', 'ip_subnet_id' => $subnetId]);
    }

    public function test_an_invalid_cidr_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.edit');

        $this->actingAs($user)->post(route('ip-inventory.blocks.store'), [
            'name' => 'Errore', 'cidr' => 'not-a-cidr', 'type' => 'public',
        ])->assertSessionHasErrors('cidr');
    }
}
