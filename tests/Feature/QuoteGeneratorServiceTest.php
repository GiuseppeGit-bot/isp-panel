<?php

namespace Tests\Feature;

use App\Enums\DocumentVersionStatus;
use App\Models\CustomerSite;
use App\Models\DocumentTemplate;
use App\Models\ServicePlan;
use App\Models\User;
use App\Services\Documents\QuoteGeneratorService;
use App\Support\Documents\DefaultDocumentPlaceholders;
use App\Support\Documents\QuoteGenerationRequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class QuoteGeneratorServiceTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-quote-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    public function test_it_generates_a_quote_pdf_and_archives_it_in_the_customer_folders(): void
    {
        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::ensureDefaultQuoteTemplate();
        Storage::fake('local');

        $site = CustomerSite::factory()->create();
        $customer = $site->customer;
        $template = DocumentTemplate::query()->where('slug', 'preventivo-connettivita')->firstOrFail();
        $plan = ServicePlan::factory()->create(['name' => 'Fibra 1G', 'monthly_price' => 49.9]);
        $operator = User::factory()->create();

        $version = app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest(
            $template, $site, $plan, $operator, 150.0, CarbonImmutable::parse('2026-12-31'), 'Attivazione entro 15gg',
        ));

        $this->assertSame(1, $version->version_number);
        $this->assertSame(DocumentVersionStatus::Active, $version->status);
        Storage::disk('local')->assertExists($version->path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($version->path));
        $this->assertSame('quote', $version->document->type);
        $this->assertSame($customer->id, $version->document->customer_id);

        $folderItem = $version->folderItem;
        $this->assertNotNull($folderItem);
        $this->assertSame((string) now()->year, $folderItem->parent->name);
        $this->assertSame('Preventivi', $folderItem->parent->parent->name);
        $this->assertSame('Documenti', $folderItem->parent->parent->parent->name);
    }

    public function test_each_generation_creates_a_new_document_instead_of_a_new_version(): void
    {
        DefaultDocumentPlaceholders::sync();
        DefaultDocumentPlaceholders::ensureDefaultQuoteTemplate();
        Storage::fake('local');

        $site = CustomerSite::factory()->create();
        $template = DocumentTemplate::query()->where('slug', 'preventivo-connettivita')->firstOrFail();
        $plan = ServicePlan::factory()->create();
        $operator = User::factory()->create();
        $request = new QuoteGenerationRequest($template, $site, $plan, $operator);

        $first = app(QuoteGeneratorService::class)->generate($request);
        $second = app(QuoteGeneratorService::class)->generate($request);

        $this->assertNotSame($first->document_id, $second->document_id);
        $this->assertSame(1, $second->version_number);
    }

    public function test_an_inactive_template_is_rejected(): void
    {
        $site = CustomerSite::factory()->create();
        $template = DocumentTemplate::factory()->create(['is_active' => false]);
        $plan = ServicePlan::factory()->create();

        $this->expectException(\InvalidArgumentException::class);

        app(QuoteGeneratorService::class)->generate(new QuoteGenerationRequest($template, $site, $plan, User::factory()->create()));
    }
}
