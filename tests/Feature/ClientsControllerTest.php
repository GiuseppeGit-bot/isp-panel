<?php

namespace Tests\Feature;

use App\Models\AuditReport;
use App\Models\Customer;
use App\Models\CustomerSite;
use App\Models\Machine;
use App\Models\MachineReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_audit_tab_and_report_history_on_client_page(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => true,
            'audit_osint_enabled' => false,
        ]);
        AuditReport::factory()->for($customer)->create();

        $response = $this->actingAs($admin)->get(route('clients.show', $customer));

        $response
            ->assertOk()
            ->assertSee('Monitoraggio & sicurezza', false)
            ->assertSee('Report mensili unificati');
    }

    public function test_technician_does_not_see_audit_tab_on_client_page(): void
    {
        $technician = User::factory()->create(['role' => 'user']);
        $technician->givePermissionTo('clients.view');
        $customer = Customer::factory()->create();

        $response = $this->actingAs($technician)->get(route('clients.show', $customer));

        $response->assertOk()->assertDontSee('Report mensili unificati');
    }

    public function test_base_customer_without_any_audit_module_renders_without_errors(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => false,
            'audit_osint_enabled' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('clients.show', $customer));

        $response->assertOk()->assertSee('La prima raccolta dati creerà automaticamente la bozza del mese.');
    }

    public function test_client_page_does_not_load_machine_report_payloads_in_the_machine_list(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['agent_monitoring_enabled' => true]);
        $machine = Machine::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => 'pc-heavy',
            'hostname' => 'PC-HEAVY',
            'platform' => 'windows',
        ]);

        MachineReport::query()->create([
            'customer_id' => $customer->id,
            'machine_id' => $machine->id,
            'payload' => ['raw' => str_repeat('x', 256_000)],
            'generated_at' => '2026-09-14 07:30:00',
        ]);

        $response = $this->actingAs($admin)->get(route('clients.show', $customer));

        $response
            ->assertOk()
            ->assertSee('PC-HEAVY')
            ->assertSee('14/09/2026');

        $loadedReport = $response->viewData('customer')->machines->first()->reports->first();
        $this->assertFalse(array_key_exists('payload', $loadedReport->getAttributes()));
    }

    public function test_client_list_shows_green_indicator_only_for_wifire_connectivity_customers(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $wifireCustomer = Customer::factory()->create([
            'name' => 'Cliente con WiFire',
            'has_connectivity_services' => true,
        ]);
        $customerWithoutConnectivity = Customer::factory()->create([
            'name' => 'Cliente senza connettività',
            'has_connectivity_services' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('clients.index'));

        $response
            ->assertOk()
            ->assertSee('data-wifire-connectivity-indicator="'.$wifireCustomer->id.'"', false)
            ->assertDontSee('data-wifire-connectivity-indicator="'.$customerWithoutConnectivity->id.'"', false)
            ->assertSee('Connettività WiFire attiva');
    }

    public function test_client_list_searches_customer_fields(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        Customer::factory()->create(['name' => 'Alfa Impianti']);
        Customer::factory()->create(['name' => 'Beta Servizi', 'vat_number' => 'IT12345678901']);

        $response = $this->actingAs($admin)->get(route('clients.index', ['q' => '123456']));

        $response
            ->assertOk()
            ->assertSee('Beta Servizi')
            ->assertDontSee('Alfa Impianti')
            ->assertSee('1 risultati per');
    }

    public function test_client_list_searches_customer_sites(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $matchingCustomer = Customer::factory()->create(['name' => 'Cliente con magazzino']);
        $otherCustomer = Customer::factory()->create(['name' => 'Cliente non collegato']);
        CustomerSite::factory()->for($matchingCustomer)->create(['city' => 'Marcianise']);
        CustomerSite::factory()->for($otherCustomer)->create(['city' => 'Napoli']);

        $response = $this->actingAs($admin)->get(route('clients.index', ['q' => 'Marcianise']));

        $response
            ->assertOk()
            ->assertSee('Cliente con magazzino')
            ->assertDontSee('Cliente non collegato');
    }

    public function test_client_page_distinguishes_legal_and_operational_sites(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Sede principale',
            'site_type' => 'legal',
        ]);
        CustomerSite::factory()->for($customer)->create([
            'name' => 'Magazzino',
            'site_type' => 'operational',
        ]);

        $this->actingAs($admin)
            ->get(route('clients.show', $customer))
            ->assertOk()
            ->assertSee('Sede legale')
            ->assertSee('Sede operativa');
    }

    public function test_store_normalizes_unchecked_audit_checkboxes_to_false(): void
    {
        $admin = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($admin)->post(route('clients.store'), [
            'name' => 'Cliente Base Srl',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customers', [
            'name' => 'Cliente Base Srl',
            'audit_zabbix_enabled' => false,
            'audit_osint_enabled' => false,
            'audit_email_enabled' => false,
        ]);
    }

    public function test_store_can_enable_email_sending_to_the_customer_main_address(): void
    {
        $admin = User::factory()->create(['role' => 'root']);

        $response = $this->actingAs($admin)->post(route('clients.store'), [
            'name' => 'Cliente Con Email Srl',
            'email' => 'cliente@esempio.it',
            'audit_zabbix_enabled' => '1',
            'audit_email_enabled' => '1',
            'audit_email_source' => 'primary',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customers', [
            'name' => 'Cliente Con Email Srl',
            'audit_email_enabled' => true,
            'audit_email_source' => 'primary',
        ]);

        $customer = Customer::where('name', 'Cliente Con Email Srl')->firstOrFail();
        $this->assertSame(['cliente@esempio.it'], $customer->auditRecipientsList());
    }

    public function test_danea_code_cannot_be_assigned_to_two_customers(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        Customer::factory()->create(['danea_code' => '00042']);

        $this->actingAs($admin)->post(route('clients.store'), [
            'name' => 'Cliente duplicato',
            'danea_code' => '00042',
        ])->assertSessionHasErrors('danea_code');

        $this->assertSame(1, Customer::query()->where('danea_code', '00042')->count());
    }

    public function test_customer_can_keep_its_own_danea_code_when_updated(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create(['danea_code' => '00042']);

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => 'Cliente aggiornato',
            'danea_code' => '00042',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Cliente aggiornato',
            'danea_code' => '00042',
        ]);
    }

    public function test_update_can_disable_a_previously_enabled_audit_module(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create([
            'audit_zabbix_enabled' => true,
            'audit_osint_enabled' => true,
        ]);

        // Nessuna delle due checkbox viene inviata: simula l'utente che le
        // deseleziona entrambe nel form (il browser non manda le checkbox
        // deselezionate, quindi la request non contiene questi campi).
        $response = $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'audit_zabbix_enabled' => false,
            'audit_osint_enabled' => false,
            'audit_email_enabled' => false,
        ]);
    }

    /**
     * "Il bot" (agent_monitoring_enabled) con sotto-opzioni spuntabili
     * singolarmente per cliente: controllo ore (presenze) e sicurezza
     * (Safety Scanner), richiesto esplicitamente - un cliente può avere
     * l'agente attivo ma senza tracciare le ore, o senza scansioni.
     */
    public function test_update_can_toggle_the_bots_sub_options_independently(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create([
            'agent_monitoring_enabled' => true,
            'presence_tracking_enabled' => true,
            'security_scan_enabled' => true,
        ]);

        $response = $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'agent_monitoring_enabled' => '1',
            'security_scan_enabled' => '1',
            // presence_tracking_enabled non inviata: l'utente l'ha deselezionata.
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'agent_monitoring_enabled' => true,
            'presence_tracking_enabled' => false,
            'security_scan_enabled' => true,
        ]);
    }

    /**
     * Branding Manager (10/09/2026): logo, colori, footer, disclaimer e
     * contatti sono per-cliente - richiesto esplicitamente per rendere il
     * report un "documento autosufficiente" personalizzato.
     */
    public function test_update_can_set_customer_branding_fields(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $response = $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'brand_display_name' => 'ACME Informatica',
            'brand_primary_color' => '113ea8',
            'brand_secondary_color' => '#eef5ff',
            'brand_footer_text' => 'Documento riservato ACME',
            'brand_disclaimer_text' => 'Uso interno esclusivo.',
            'brand_contact_phone' => '02 1234567',
            'brand_contact_email' => 'info@acme.it',
            'brand_website' => 'www.acme.it',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'brand_display_name' => 'ACME Informatica',
            // Il colore senza # viene normalizzato aggiungendolo.
            'brand_primary_color' => '#113ea8',
            'brand_secondary_color' => '#eef5ff',
            'brand_footer_text' => 'Documento riservato ACME',
            'brand_disclaimer_text' => 'Uso interno esclusivo.',
            'brand_contact_phone' => '02 1234567',
            'brand_contact_email' => 'info@acme.it',
            'brand_website' => 'www.acme.it',
        ]);
    }

    public function test_update_can_upload_and_replace_customer_logo(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'brand_logo' => UploadedFile::fake()->create('logo.png', 10, 'image/png'),
        ]);

        $customer->refresh();
        $this->assertNotNull($customer->brand_logo_path);
        Storage::disk('local')->assertExists($customer->brand_logo_path);
        $firstLogoPath = $customer->brand_logo_path;

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'brand_logo' => UploadedFile::fake()->create('logo2.png', 10, 'image/png'),
        ]);

        $customer->refresh();
        $this->assertNotNull($customer->brand_logo_path);
        $this->assertNotSame($firstLogoPath, $customer->brand_logo_path);
        Storage::disk('local')->assertExists($customer->brand_logo_path);
        // Il vecchio file va rimosso quando se ne carica uno nuovo.
        Storage::disk('local')->assertMissing($firstLogoPath);
    }

    public function test_update_can_remove_customer_logo(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'brand_logo' => UploadedFile::fake()->create('logo.png', 10, 'image/png'),
        ]);
        $customer->refresh();
        $storedPath = $customer->brand_logo_path;

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'remove_brand_logo' => '1',
        ]);

        $customer->refresh();
        $this->assertNull($customer->brand_logo_path);
        Storage::disk('local')->assertMissing($storedPath);
    }

    public function test_update_rejects_a_logo_with_a_disallowed_extension(): void
    {
        $admin = User::factory()->create(['role' => 'root']);
        $customer = Customer::factory()->create();

        $this->actingAs($admin)->put(route('clients.update', $customer), [
            'name' => $customer->name,
            'brand_logo' => UploadedFile::fake()->create('logo.exe', 10),
        ])->assertSessionHasErrors('brand_logo');

        $this->assertNull($customer->fresh()->brand_logo_path);
    }
}
