<?php

namespace Tests\Feature;

use App\Models\IpAddress;
use App\Models\IpSubnet;
use App\Models\SystemAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NocDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_noc_requires_the_noc_permission(): void
    {
        $this->actingAs(User::factory()->create())->get(route('noc.index'))->assertForbidden();

        $user = User::factory()->create();
        $user->givePermissionTo('noc.view');
        $this->actingAs($user)->get(route('noc.index'))->assertOk()->assertSee('Network Operations Center');
    }

    public function test_it_summarises_open_alerts_by_severity(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('noc.view');
        SystemAlert::factory()->count(2)->create(['status' => 'open', 'severity' => 'critical']);
        SystemAlert::factory()->create(['status' => 'open', 'severity' => 'warning']);
        SystemAlert::factory()->create(['status' => 'resolved', 'severity' => 'critical']);

        $this->actingAs($user)->get(route('noc.index'))
            ->assertViewHas('alerts', fn (array $alerts) => $alerts['critical'] === 2 && $alerts['warning'] === 1 && $alerts['total'] === 3);
    }

    public function test_it_reports_ipam_usage_per_pool_with_levels(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('noc.view');
        // /28 = 14 indirizzi utilizzabili, 13 senza il gateway: 12 assegnati = 92%.
        $subnet = IpSubnet::factory()->create(['cidr' => '10.9.0.0/28', 'gateway' => '10.9.0.1']);
        foreach (range(2, 13) as $host) {
            IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'address' => "10.9.0.{$host}", 'status' => 'assigned']);
        }
        IpAddress::factory()->create(['ip_subnet_id' => $subnet->id, 'address' => '10.9.0.14', 'status' => 'free']);

        $this->actingAs($user)->get(route('noc.index'))->assertOk()->assertSee('10.9.0.0/28')
            ->assertViewHas('ipam', function (array $ipam) {
                $pool = $ipam['pools']->firstWhere('cidr', '10.9.0.0/28');

                return $pool['percent'] === 92 && $pool['level'] === 'warning' && $pool['total'] === 13 && $ipam['totals']['free'] === 1;
            });
    }

    public function test_ticket_counts_come_from_the_cache_and_survive_a_zammad_outage(): void
    {
        config(['services.zammad.url' => 'https://zammad.example', 'services.zammad.token' => 't']);
        Cache::flush();
        Http::fake([
            '*/tickets/search*' => Http::response([
                ['id' => 1, 'state_id' => 2, 'priority_id' => 2, 'updated_at' => now()->subDays(5)->toIso8601String()],
                ['id' => 2, 'state_id' => 2, 'priority_id' => 2, 'updated_at' => now()->toIso8601String()],
                ['id' => 3, 'state_id' => 4, 'priority_id' => 2, 'updated_at' => now()->toIso8601String()],
            ]),
            '*/ticket_states*' => Http::response([['id' => 2, 'name' => 'open'], ['id' => 4, 'name' => 'closed']]),
            '*/ticket_priorities*' => Http::response([['id' => 2, 'name' => '2 normal']]),
            '*/groups*' => Http::response([]),
            '*/users*' => Http::response([]),
        ]);
        $user = User::factory()->create();
        $user->givePermissionTo('noc.view');

        $this->actingAs($user)->get(route('noc.index'))
            ->assertViewHas('tickets', fn (array $t) => $t['open'] === 2 && $t['unresolved'] === 1 && ! $t['stale']);

        $this->travel(10)->minutes();
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->actingAs($user)->get(route('noc.index'))->assertOk()
            ->assertViewHas('tickets', fn (array $t) => $t['open'] === 2 && $t['stale'] === true);
    }
}
