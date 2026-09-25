<?php

namespace Tests\Feature;

use App\Models\IpAddress;
use App\Models\IpBlock;
use App\Models\IpSubnet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class IpInventoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_inventory_lists_are_paginated(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.view');
        IpBlock::factory()->count(26)->create();

        $this->actingAs($user)->get(route('ip-inventory.index'))
            ->assertOk()
            ->assertViewHas('blocks', fn (LengthAwarePaginator $blocks): bool => $blocks->total() === 26 && $blocks->count() === 25)
            ->assertViewHas('subnets', fn (LengthAwarePaginator $subnets): bool => $subnets->total() === 0)
            ->assertViewHas('addresses', fn (LengthAwarePaginator $addresses): bool => $addresses->total() === 0);
    }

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

    public function test_a_subnet_and_an_address_must_belong_to_their_parent_network(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.edit');
        $block = IpBlock::factory()->create(['cidr' => '10.0.0.0/24']);
        $subnet = IpSubnet::factory()->for($block, 'block')->create(['cidr' => '10.0.0.0/29']);

        $this->actingAs($user)->post(route('ip-inventory.subnets.store'), [
            'ip_block_id' => $block->id, 'cidr' => '10.0.1.0/24',
        ])->assertSessionHasErrors('cidr');

        $this->actingAs($user)->post(route('ip-inventory.addresses.store'), [
            'ip_subnet_id' => $subnet->id, 'address' => '10.0.0.99', 'type' => 'customer', 'status' => 'free',
        ])->assertSessionHasErrors('address');
    }

    public function test_an_address_cannot_be_registered_twice_in_the_same_subnet(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $user->givePermissionTo('ip_inventory.edit');
        $subnet = IpSubnet::factory()->create(['cidr' => '192.168.1.0/24']);

        IpAddress::factory()->for($subnet, 'subnet')->create(['address' => '192.168.1.10']);

        $this->actingAs($user)->post(route('ip-inventory.addresses.store'), [
            'ip_subnet_id' => $subnet->id, 'address' => '192.168.1.10', 'type' => 'customer', 'status' => 'free',
        ])->assertSessionHasErrors('address');
    }
}
