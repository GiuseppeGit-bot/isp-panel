<?php

namespace App\Support;

use App\Models\CustomerFolderItem;
use App\Models\MonitoringReport;
use ZipArchive;

/**
 * Riflessione architetturale "Evoluzione della gestione documentale" (10/09/2026):
 * il Business Insight Report non è più un semplice report, ma un documento
 * del fascicolo digitale del cliente - al termine del workflow (invio) va
 * archiviato automaticamente nelle Cartelle, che restano il repository
 * documentale UNICO (nessuna copia duplicata). Il documento principale
 * resta sempre l'HTML autosufficiente (branding/logo/CSS/contenuti già
 * incorporati) - niente motore PDF dedicato, l'eventuale PDF continua a
 * passare dalla stampa del browser.
 */
class BusinessInsightArchiver
{
    public function __construct(
        private readonly CustomerFolderManager $folders,
        private readonly CustomerDriveDisk $drive,
    ) {}

    /**
     * Archivia il documento HTML del report nella cartella
     * Report/Business Insight/{anno} del cliente. Se per lo stesso mese
     * esiste già un file archiviato (es. un rinvio), lo sostituisce invece
     * di crearne una copia - "Non voglio copie duplicate".
     */
    public function archive(MonitoringReport $report, string $html): CustomerFolderItem
    {
        $customer = $report->customer;
        $parent = $this->folders->resolvePath($customer, ['Report', 'Business Insight', (string) $report->period_start->year]);
        $filename = $this->documentName($report);
        $stored = $this->drive->putContents($customer, $html, 'html', 'text/html');

        return $this->folders->putFile($customer, $parent, $filename, $stored, null);
    }

    public function documentName(MonitoringReport $report): string
    {
        return 'BusinessInsight-'.$report->period_start->format('Y-m').'.html';
    }

    /**
     * Trova (senza creare nulla) il documento già archiviato per questo
     * report - null se non è mai stato inviato con successo, o se
     * l'archiviazione dell'ultimo invio non è riuscita. Usata dalla pagina
     * del report per collegarsi direttamente al documento ufficiale nelle
     * Cartelle del cliente (richiesto esplicitamente, 10/09/2026: "Le
     * Cartelle rappresentano ormai il repository ufficiale... ritengo
     * corretto che il report consenta di raggiungere direttamente il
     * documento ufficiale").
     */
    public function findArchivedItem(MonitoringReport $report): ?CustomerFolderItem
    {
        $customer = $report->customer;
        $parent = $this->folders->findPath($customer, ['Report', 'Business Insight', (string) $report->period_start->year]);
        if ($parent === null) {
            return null;
        }

        $normalizedName = $this->folders->normalizedName($this->documentName($report));

        return CustomerFolderItem::query()
            ->where('parent_id', $parent->id)
            ->where('type', 'file')
            ->where('active_name', $normalizedName)
            ->first();
    }

    /**
     * Legge il contenuto del documento ufficiale archiviato, se presente.
     * Durante la migrazione restituisce null per i report storici non ancora
     * archiviati o per un riferimento fisico non più disponibile: i chiamanti
     * possono quindi mantenere il fallback compatibile al campo legacy html.
     */
    public function readArchivedHtml(MonitoringReport $report): ?string
    {
        $item = $this->findArchivedItem($report);

        if ($item === null || $item->disk_filename === null) {
            return null;
        }

        $disk = $this->drive->forCustomer($report->customer);

        if (! $disk->exists($item->disk_filename)) {
            return null;
        }

        return $disk->get($item->disk_filename);
    }

    /**
     * Molti sistemi di posta bloccano gli allegati .html - lo ZIP è solo un
     * contenitore per evitare quel blocco, il documento resta comunque
     * l'HTML autonomo al suo interno (un solo file, nessun asset esterno).
     */
    public function buildEmailZip(string $html, string $htmlFilename): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'business-insight-zip-');

        $zip = new ZipArchive;
        $zip->open($tempPath, ZipArchive::OVERWRITE);
        $zip->addFromString($htmlFilename, $html);
        $zip->close();

        $contents = file_get_contents($tempPath);
        unlink($tempPath);

        return $contents;
    }
}
