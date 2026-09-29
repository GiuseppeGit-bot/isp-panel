<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Support\Zammad\OrganizationMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkZammadOrganizationsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function fakeZammad(): void
    {
        config(['services.zammad.url' => 'https://wifire.zammad.example', 'services.zammad.token' => 'secret-token']);

        Http::fake(['https://wifire.zammad.example/api/v1/organizations?*' => Http::response([
            ['id' => 1, 'name' => 'Biocomp'],
            ['id' => 2, 'name' => 'Silan s.r.l'],
            ['id' => 3, 'name' => 'Silan SRL'],
            ['id' => 4, 'name' => 'Tecfi'],
            ['id' => 5, 'name' => 'Aerosoft Vincenzo tecfi'],
        ])]);
    }

    public function test_key_ignores_case_punctuation_and_legal_form(): void
    {
        $this->assertSame(OrganizationMatcher::key('O.T.M.'), OrganizationMatcher::key('OTM'));
        $this->assertSame(OrganizationMatcher::key('Silan s.r.l'), OrganizationMatcher::key('SILAN SRL'));
        $this->assertNotSame(OrganizationMatcher::key('En.vi'), OrganizationMatcher::key('En. Vi. Engineering s.r.l.'));
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'BIOCOMP']);

        $this->artisan('zammad:link-organizations')->assertSuccessful();

        $this->assertNull($customer->fresh()->zammad_organization_id);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_apply_links_only_exact_matches_and_never_ambiguous_or_similar_ones(): void
    {
        $this->fakeZammad();
        $exact = Customer::factory()->create(['name' => 'BIOCOMP']);
        $ambiguous = Customer::factory()->create(['name' => 'Silan']);
        $similar = Customer::factory()->create(['name' => 'Aerosoft Tecfi']);
        $unknown = Customer::factory()->create(['name' => 'Nuovo Cliente']);

        $this->artisan('zammad:link-organizations --apply')->assertSuccessful();

        $this->assertSame(1, $exact->fresh()->zammad_organization_id);
        $this->assertNull($ambiguous->fresh()->zammad_organization_id);
        $this->assertNull($similar->fresh()->zammad_organization_id);
        $this->assertNull($unknown->fresh()->zammad_organization_id);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET');
    }

    public function test_manual_map_resolves_an_ambiguous_customer(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'Silan']);

        $this->artisan("zammad:link-organizations --apply --map={$customer->id}=3")->assertSuccessful();

        $this->assertSame(3, $customer->fresh()->zammad_organization_id);
    }

    public function test_reset_clears_stale_ids_from_the_test_zammad(): void
    {
        $this->fakeZammad();
        $customer = Customer::factory()->create(['name' => 'Cliente Sconosciuto']);
        $customer->forceFill(['zammad_organization_id' => 999])->saveQuietly();

        $this->artisan('zammad:link-organizations --apply --reset')->assertSuccessful();

        $this->assertNull($customer->fresh()->zammad_organization_id);
    }

    public function test_a_manual_choice_wins_when_two_customers_point_to_the_same_organization(): void
    {
        $this->fakeZammad();
        $chosen = Customer::factory()->create(['name' => 'Biocomp S.R.L.']);
        $other = Customer::factory()->create(['name' => 'BIOCOMP SRL']);

        $this->artisan("zammad:link-organizations --apply --map={$chosen->id}=1")->assertSuccessful();

        $this->assertSame(1, $chosen->fresh()->zammad_organization_id);
        $this->assertNull($other->fresh()->zammad_organization_id);
    }

    public function test_two_exact_customers_on_the_same_organization_are_both_left_unlinked(): void
    {
        $this->fakeZammad();
        $first = Customer::factory()->create(['name' => 'Biocomp S.R.L.']);
        $second = Customer::factory()->create(['name' => 'BIOCOMP SRL']);

        $this->artisan('zammad:link-organizations --apply')->assertSuccessful();

        $this->assertNull($first->fresh()->zammad_organization_id);
        $this->assertNull($second->fresh()->zammad_organization_id);
    }

    public function test_sync_command_creates_missing_organizations_once_and_links_existing_ones(): void
    {
        config(['services.zammad.url' => 'https://wifire.zammad.example', 'services.zammad.token' => 'secret-token']);
        Http::fake([
            'https://wifire.zammad.example/api/v1/organizations?*' => Http::response([['id' => 1, 'name' => 'Biocomp']]),
            'https://wifire.zammad.example/api/v1/organizations' => Http::sequence()
                ->push(['id' => 50, 'name' => 'Marco Prota'], 201),
        ]);
        $existing = Customer::factory()->create(['name' => 'Biocomp S.R.L.']);
        $first = Customer::factory()->create(['name' => 'Marco Prota']);
        $second = Customer::factory()->create(['name' => 'Marco Prota']);

        $this->artisan('zammad:sync-organizations --apply')->assertSuccessful();

        $this->assertSame(1, $existing->fresh()->zammad_organization_id);
        $this->assertSame(50, $first->fresh()->zammad_organization_id);
        $this->assertSame(50, $second->fresh()->zammad_organization_id);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request->url() === 'https://wifire.zammad.example/api/v1/organizations' && $request['name'] === 'Marco Prota');
    }

    public function test_sync_command_dry_run_sends_nothing(): void
    {
        $this->fakeZammad();
        Customer::factory()->create(['name' => 'Nuovo Cliente']);

        $this->artisan('zammad:sync-organizations')->assertSuccessful();

        Http::assertNothingSent();
    }
}
