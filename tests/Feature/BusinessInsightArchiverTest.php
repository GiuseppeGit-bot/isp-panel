<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerFolderItem;
use App\Models\MonitoringReport;
use App\Support\BusinessInsightArchiver;
use App\Support\CustomerDriveDisk;
use App\Support\CustomerFolderManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

/**
 * "Evoluzione della gestione documentale del Business Insight Engine"
 * (10/09/2026): il documento va archiviato automaticamente nelle Cartelle
 * del cliente (repository documentale unico, Report/Business Insight/{anno}),
 * e distribuito via email dentro uno ZIP (contenitore, non un secondo
 * formato - il documento resta sempre l'HTML autosufficiente).
 */
class BusinessInsightArchiverTest extends TestCase
{
    use RefreshDatabase;

    private string $driveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        // Stesso pattern di CustomerFolderControllerTest: il disco delle
        // Cartelle è costruito con Storage::build() su un root assoluto da
        // config, Storage::fake('local') non lo intercetta.
        $this->driveRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wifire-business-insight-archive-'.Str::uuid();
        config(['filesystems.customer_drive_root' => $this->driveRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->driveRoot);
        parent::tearDown();
    }

    private function archiver(): BusinessInsightArchiver
    {
        return app(BusinessInsightArchiver::class);
    }

    public function test_archive_creates_the_report_business_insight_year_folder_structure(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
        ]);

        $item = $this->archiver()->archive($report, '<h1>Report</h1>');

        $this->assertSame('BusinessInsight-2026-09.html', $item->name);
        $this->assertSame('2026', $item->parent->name);
        $this->assertSame('Business Insight', $item->parent->parent->name);
        $this->assertSame('Report', $item->parent->parent->parent->name);
        $this->assertTrue($item->parent->parent->parent->parent->is_root);
    }

    public function test_archiving_the_same_month_again_replaces_the_file_instead_of_duplicating_it(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create([
            'period_start' => '2026-09-01',
        ]);

        $first = $this->archiver()->archive($report, '<h1>Prima versione</h1>');
        $firstDiskFilename = $first->disk_filename;

        $second = $this->archiver()->archive($report, '<h1>Versione rinviata</h1>');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CustomerFolderItem::query()->where('parent_id', $first->parent_id)->count());
        $this->assertNotSame($firstDiskFilename, $second->fresh()->disk_filename);

        $contents = app(CustomerDriveDisk::class)->forCustomer($customer)->get($second->fresh()->disk_filename);
        $this->assertStringContainsString('Versione rinviata', $contents);
        // Il vecchio file fisico va rimosso, non lasciato orfano sul disco.
        $this->assertFalse(app(CustomerDriveDisk::class)->forCustomer($customer)->exists($firstDiskFilename));
    }

    public function test_read_archived_html_returns_the_repository_document(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create(['period_start' => '2026-09-01']);
        $this->archiver()->archive($report, '<h1>Documento ufficiale</h1>');

        $this->assertSame('<h1>Documento ufficiale</h1>', $this->archiver()->readArchivedHtml($report));
    }

    public function test_read_archived_html_returns_null_when_the_report_is_not_archived(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create(['period_start' => '2026-09-01']);

        $this->assertNull($this->archiver()->readArchivedHtml($report));
    }

    /**
     * Bug trovato durante il collaudo finale (10/09/2026): il vincolo unico
     * (parent_id, active_name) su customer_folder_items non distingue file
     * da cartelle - se il cliente ha già un FILE chiamato esattamente
     * "Report" nella root (nome comunissimo), l'archiviazione automatica
     * scopriva il conflitto solo da un QueryException grezzo del database.
     * Ora deve fallire con un messaggio comprensibile, prima dell'insert.
     */
    public function test_archiving_fails_clearly_when_a_file_already_occupies_the_folder_name(): void
    {
        $customer = Customer::factory()->create();
        $report = MonitoringReport::factory()->for($customer)->create(['period_start' => '2026-09-01']);
        $manager = app(CustomerFolderManager::class);
        $root = $manager->rootFor($customer);
        $manager->createFile($customer, $root, 'Report', ['disk_filename' => (string) Str::uuid(), 'mime_type' => 'text/plain', 'size_bytes' => 1, 'extension' => 'txt'], null);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('esiste già un file con questo nome');

        $this->archiver()->archive($report, '<h1>Report</h1>');
    }

    public function test_build_email_zip_contains_a_single_self_contained_html_file(): void
    {
        $zipContents = $this->archiver()->buildEmailZip('<h1>Documento</h1>', 'BusinessInsight-2026-09.html');

        $zipPath = tempnam(sys_get_temp_dir(), 'test-zip-');
        file_put_contents($zipPath, $zipContents);
        $zip = new ZipArchive;
        $zip->open($zipPath);

        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('BusinessInsight-2026-09.html', $zip->getNameIndex(0));
        $this->assertStringContainsString('<h1>Documento</h1>', $zip->getFromIndex(0));

        $zip->close();
        unlink($zipPath);
    }
}
