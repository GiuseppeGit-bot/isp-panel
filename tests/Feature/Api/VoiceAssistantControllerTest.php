<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\DaneaCustomerContact;
use App\Models\DaneaCustomerProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.voice_ai.token' => 'voice-token',
            'services.zammad.url' => 'https://zammad.example',
            'services.zammad.token' => 'secret-token',
        ]);
    }

    public function test_endpoints_require_the_bearer_token(): void
    {
        $this->postJson(route('api.voice.find-customer'), ['name' => 'Rossi'])->assertUnauthorized();
        $this->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])->assertUnauthorized();
        $this->postJson(route('api.voice.tickets'), [])->assertUnauthorized();
    }

    public function test_finds_a_customer_ignoring_legal_form_case_and_punctuation(): void
    {
        $customer = Customer::factory()->create(['name' => '2P Distribution s.r.l.']);
        Customer::factory()->create(['name' => 'Rossi Costruzioni Spa']);
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Sede Carinaro', 'city' => 'Carinaro']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'sono della 2 P distribution'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id)
            ->assertJsonPath('matches.0.sites.0.label', 'Sede Carinaro');
    }

    public function test_finds_a_customer_when_speech_recognition_joins_or_pads_the_name(): void
    {
        $customer = Customer::factory()->create(['name' => 'DE VIVO S.R.L.']);
        Customer::factory()->create(['name' => 'Rossi Costruzioni Spa']);

        foreach (['Sono DEVIVO.', 'Ciao con De Vivo!', 'pronto, sono De Vivo'] as $spoken) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer'), ['name' => $spoken])
                ->assertOk()
                ->assertJsonPath('status', 'found')
                ->assertJsonPath('matches.0.customer_id', $customer->id);
        }
    }

    public function test_finds_the_customer_from_the_caller_number_in_any_format(): void
    {
        $customer = Customer::factory()->create(['name' => 'De Vivo S.R.L.', 'phone' => '081 123 4567']);
        CustomerSite::factory()->create(['customer_id' => $customer->id, 'name' => 'Sede Aversa', 'city' => 'Aversa']);
        Customer::factory()->create(['name' => 'Altro Cliente', 'phone' => '081 999 9999']);

        foreach (['0811234567', '+39 081 1234567', '0039 081-1234567', '081/1234567'] as $number) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => $number])
                ->assertOk()
                ->assertJsonPath('status', 'found')
                ->assertJsonPath('matches.0.customer_id', $customer->id)
                ->assertJsonPath('matches.0.name', 'De Vivo S.R.L.')
                ->assertJsonPath('matches.0.sites.0.label', 'Sede Aversa');
        }
    }

    public function test_finds_the_customer_from_a_mobile_of_the_danea_profile_or_a_contact(): void
    {
        $byProfile = Customer::factory()->create(['phone' => null]);
        DaneaCustomerProfile::factory()->create(['customer_id' => $byProfile->id, 'phone' => null, 'mobile' => '333 111 2222']);
        $byContact = Customer::factory()->create(['phone' => null]);
        DaneaCustomerContact::factory()->create(['customer_id' => $byContact->id, 'phone' => '081 555 0000 / 340 777 8888', 'mobile' => null]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '+393331112222'])
            ->assertOk()
            ->assertJsonPath('matches.0.customer_id', $byProfile->id);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '3407778888'])
            ->assertOk()
            ->assertJsonPath('matches.0.customer_id', $byContact->id);
    }

    public function test_a_number_shared_by_two_customers_is_ambiguous(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567']);
        Customer::factory()->create(['phone' => '0811234567']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'matches');
    }

    public function test_unknown_hidden_or_too_short_numbers_match_nobody(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567']);

        foreach (['0819999999', 'anonymous', '', '402', '+39'] as $number) {
            $this->withToken('voice-token')
                ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => $number])
                ->assertOk()
                ->assertJsonPath('status', 'none')
                ->assertJsonCount(0, 'matches');
        }
    }

    public function test_customers_excluded_from_danea_are_not_matched_by_phone(): void
    {
        Customer::factory()->create(['phone' => '081 123 4567', 'danea_excluded_at' => now()]);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer-by-phone'), ['phone' => '0811234567'])
            ->assertOk()
            ->assertJsonPath('status', 'none');
    }

    public function test_finds_a_customer_from_the_name_of_a_contact(): void
    {
        $customer = Customer::factory()->create(['name' => 'Azienda Agricola Bianchi']);
        DaneaCustomerContact::factory()->create(['customer_id' => $customer->id, 'name' => 'Mario Verdi']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Verdi Mario'])
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('matches.0.customer_id', $customer->id);
    }

    public function test_reports_ambiguous_and_missing_customers(): void
    {
        Customer::factory()->create(['name' => 'Elettrica Sud Srl']);
        Customer::factory()->create(['name' => 'Elettrica Nord Srl']);

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Elettrica'])
            ->assertOk()
            ->assertJsonPath('status', 'ambiguous')
            ->assertJsonCount(2, 'matches');

        $this->withToken('voice-token')
            ->postJson(route('api.voice.find-customer'), ['name' => 'Pasticceria Zucchero'])
            ->assertOk()
            ->assertJsonPath('status', 'none')
            ->assertJsonCount(0, 'matches');
    }

    public function test_opens_an_informatica_ticket_for_a_general_internet_outage(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site, [
            'general_internet_outage' => true,
            'duration_seconds' => 240,
        ]))
            ->assertCreated()
            ->assertJsonPath('ticket_id', 501)
            ->assertJsonPath('ticket_number', '260501')
            ->assertJsonPath('warnings', []);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['group'] === 'Operatori'
            && $request['owner_id'] === 3
            && $request['state'] === 'open'
            && $request['priority'] === '2 normal'
            && $request['customer_id'] === 'guess:cliente@example.test'
            && $request['organization_id'] === 42
            && $request['wi_tipo_ticket'] === 'Informatica'
            && $request['wi_tempo_presa_in_carico'] === 10
            && $request['article']['attachments'][0]['mime-type'] === 'text/plain'
            && base64_decode($request['article']['attachments'][0]['data']) === "CLIENTE: ciao\nASSISTENTE: buongiorno");
    }

    public function test_pickup_time_uses_the_real_minutes_when_over_ten_and_type_falls_back_to_generica(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site, [
            'general_internet_outage' => false,
            'duration_seconds' => 12 * 60 + 5,
        ]))->assertCreated();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['wi_tipo_ticket'] === 'Generica'
            && $request['wi_tempo_presa_in_carico'] === 13);
    }

    public function test_ticket_is_still_created_with_warnings_when_zammad_fields_are_not_found(): void
    {
        [$customer, $site] = $this->customerWithSite();
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 502, 'number' => '260502', 'organization_id' => 42]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found', 'ticket_type_field_not_found', 'pickup_time_field_not_found']);
    }

    public function test_links_an_organization_that_already_exists_on_zammad_instead_of_creating_it(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $customer->forceFill(['name' => 'DE VIVO S.R.L.'])->save();
        Http::fake([
            'zammad.example/api/v1/organizations/search*' => Http::response([
                ['id' => 77, 'name' => 'De Vivo S.R.L.'],
                ['id' => 78, 'name' => 'De Vivo Smart S.R.L.'],
            ]),
            'zammad.example/api/v1/organizations*' => Http::response(['error' => 'Name has already been taken'], 422),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 503, 'number' => '260503', 'organization_id' => 77]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('ticket_id', 503);

        $this->assertSame(77, $customer->fresh()->zammad_organization_id);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://zammad.example/api/v1/tickets'
            && $request['organization_id'] === 77);
        // L'organizzazione trovata viene solo collegata, mai riscritta.
        Http::assertNotSent(fn ($request): bool => $request->method() === 'PUT');
    }

    public function test_puts_the_zammad_contact_in_the_organization_when_the_ticket_came_out_without_one(): void
    {
        [$customer, $site] = $this->customerWithSite();
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            // Il contatto creato da "guess:" non ha organizzazione.
            'zammad.example/api/v1/users/9' => fn ($request) => $request->method() === 'GET'
                ? Http::response(['id' => 9, 'organization_id' => null, 'organization_ids' => []])
                : Http::response(['id' => 9, 'organization_id' => 42]),
            'zammad.example/api/v1/tickets/504' => Http::response(['id' => 504, 'organization_id' => 42]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 504, 'number' => '260504', 'customer_id' => 9, 'organization_id' => null]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found', 'ticket_type_field_not_found', 'pickup_time_field_not_found']);

        Http::assertSent(fn ($request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://zammad.example/api/v1/users/9'
            && $request['organization_id'] === 42);
        Http::assertSent(fn ($request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://zammad.example/api/v1/tickets/504'
            && $request['organization_id'] === 42);
    }

    public function test_a_contact_that_already_has_another_organization_gets_the_new_one_as_secondary(): void
    {
        [$customer, $site] = $this->customerWithSite();
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/users/9' => fn ($request) => $request->method() === 'GET'
                ? Http::response(['id' => 9, 'organization_id' => 5, 'organization_ids' => [6]])
                : Http::response(['id' => 9]),
            'zammad.example/api/v1/tickets/505' => Http::response(['id' => 505, 'organization_id' => 42]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 505, 'number' => '260505', 'customer_id' => 9, 'organization_id' => 5]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated();

        Http::assertSent(fn ($request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://zammad.example/api/v1/users/9'
            && $request['organization_ids'] === [6, 42]
            && ! array_key_exists('organization_id', $request->data()));
    }

    public function test_warns_when_the_ticket_still_has_no_organization(): void
    {
        [$customer, $site] = $this->customerWithSite();
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/users/9' => Http::response(['id' => 9, 'organization_id' => null]),
            'zammad.example/api/v1/tickets/506' => Http::response(['id' => 506, 'organization_id' => null]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 506, 'number' => '260506', 'customer_id' => 9, 'organization_id' => null]),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertCreated()
            ->assertJsonPath('warnings', ['owner_not_found', 'ticket_type_field_not_found', 'pickup_time_field_not_found', 'organization_not_set']);
    }

    public function test_site_must_belong_to_the_customer(): void
    {
        [$customer] = $this->customerWithSite();
        $otherSite = CustomerSite::factory()->create();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $otherSite))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_site_id');
    }

    public function test_customer_without_any_email_cannot_get_a_ticket(): void
    {
        [$customer, $site] = $this->customerWithSite();
        $customer->forceFill(['email' => null])->save();
        $this->fakeZammad();

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'customer_without_email');
    }

    public function test_reports_a_gateway_error_when_zammad_does_not_create_the_ticket(): void
    {
        [$customer, $site] = $this->customerWithSite();
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([]),
            'zammad.example/api/v1/users/search*' => Http::response([]),
            'zammad.example/api/v1/tickets' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->withToken('voice-token')->postJson(route('api.voice.tickets'), $this->ticketPayload($customer, $site))
            ->assertStatus(502)
            ->assertJsonPath('message', 'zammad_ticket_not_created');
    }

    /** @return array{0: Customer, 1: CustomerSite} */
    private function customerWithSite(): array
    {
        $customer = Customer::factory()->create(['name' => '2P Distribution s.r.l.', 'email' => 'cliente@example.test']);
        $site = CustomerSite::factory()->create(['customer_id' => $customer->id]);

        return [$customer, $site];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function ticketPayload(Customer $customer, CustomerSite $site, array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $customer->id,
            'customer_site_id' => $site->id,
            'summary' => 'Il cliente non riesce a navigare da stamattina.',
            'transcript' => "CLIENTE: ciao\nASSISTENTE: buongiorno",
            'duration_seconds' => 120,
            'general_internet_outage' => true,
        ], $overrides);
    }

    private function fakeZammad(): void
    {
        Http::fake([
            'zammad.example/api/v1/organizations*' => Http::response(['id' => 42]),
            'zammad.example/api/v1/object_manager_attributes' => Http::response([
                ['object' => 'Ticket', 'name' => 'wi_tipo_ticket', 'display' => 'Tipo ticket'],
                ['object' => 'Ticket', 'name' => 'wi_tempo_presa_in_carico', 'display' => 'Tempo presa in carico'],
                ['object' => 'Organization', 'name' => 'wi_danea_code', 'display' => 'Codice Danea'],
            ]),
            'zammad.example/api/v1/users/search*' => Http::response([
                ['id' => 3, 'firstname' => 'Lello', 'lastname' => 'Esposito', 'login' => 'lello', 'email' => 'lello@example.test', 'active' => true],
            ]),
            'zammad.example/api/v1/tickets' => Http::response(['id' => 501, 'number' => '260501', 'organization_id' => 42]),
        ]);
    }
}
