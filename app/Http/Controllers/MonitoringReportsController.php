<?php

namespace App\Http\Controllers;

use App\Actions\ArchiveMonitoringReportRawData;
use App\Actions\UpdateMonthlyMonitoringReport;
use App\Http\Requests\UpdateReportCustomerSettingsRequest;
use App\Models\AnalyticsSectionConfiguration;
use App\Models\MonitoringReport;
use App\Support\Analytics\AnalyticsConfigurationResolver;
use App\Support\BrandingManager;
use App\Support\BusinessInsightArchiver;
use App\Support\BusinessInsightDocumentRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringReportsController extends Controller
{
    public function show(MonitoringReport $monitoringReport, BusinessInsightArchiver $archiver, BrandingManager $branding, AnalyticsConfigurationResolver $sectionsConfig): View
    {
        $monitoringReport->load(['customer', 'preparer', 'approver', 'sender', 'autoSendAuthorizer']);

        // Collegamento diretto al documento ufficiale nelle Cartelle
        // (richiesto esplicitamente, 10/09/2026: "Le Cartelle
        // rappresentano ormai il repository ufficiale... ritengo corretto
        // che il report consenta di raggiungere direttamente il documento
        // ufficiale") - null se il report non è mai stato archiviato
        // (mai inviato, o ultima archiviazione non riuscita).
        return view('monitoring-reports.show', [
            'report' => $monitoringReport,
            'archivedItem' => $archiver->findArchivedItem($monitoringReport),
            // Spostamento impostazioni report (richiesto esplicitamente,
            // 11/09/2026): la pagina del singolo report diventa anche il
            // punto operativo per destinatari/branding/agente - il cliente
            // resta l'unica fonte dei dati (customer-settings.blade.php
            // legge/scrive solo $monitoringReport->customer), qui si passa
            // solo il branding già risolto per il riepilogo compatto.
            'customerBranding' => $branding->resolve($monitoringReport->customer),
            // Fase 2 "Attività utenti disattivabile" (14/09/2026): stato
            // corrente della sezione per precompilare il checkbox in
            // customer-settings.blade.php.
            'sectionsConfig' => $sectionsConfig->resolve($monitoringReport->customer),
        ]);
    }

    /**
     * Aggiorna le impostazioni del CLIENTE (destinatari email del report o
     * Branding Business Insight) da dentro la pagina del report - non crea
     * nessun dato nuovo, stessi campi/stessa tabella già usati da
     * ClientsController::update() ("Modifica cliente" resta l'altra porta
     * sullo stesso dato, non una fonte diversa). UpdateReportCustomerSettingsRequest
     * limita $data ai soli campi della sezione inviata (mai i toggle
     * dell'agente: un salvataggio "destinatari" non deve mai spegnere il
     * monitoraggio, bug reale a cui si andrebbe incontro riusando
     * ClientsController::update() così com'è).
     */
    public function updateCustomerSettings(UpdateReportCustomerSettingsRequest $request, MonitoringReport $monitoringReport, BrandingManager $branding): RedirectResponse
    {
        $customer = $monitoringReport->customer;
        $data = $request->validated();
        $section = $data['section'];
        unset($data['section']);

        // Fase 2 "Attività utenti disattivabile" (14/09/2026): non è un
        // campo di $customer ma una riga in analytics_section_configurations
        // (stessa tabella/chiave "digital_activity" già letta da
        // AnalyticsConfigurationResolver per l'intera pipeline Analytics) -
        // codice/tabelle/dati della sezione restano intatti, si spegne
        // solo la VISIBILITÀ nel prossimo report generato per questo
        // cliente. Riattivarla in futuro significa solo cambiare di nuovo
        // questo valore, nessun nuovo sviluppo.
        if ($section === 'sections') {
            AnalyticsSectionConfiguration::query()->updateOrCreate(
                ['customer_id' => $customer->id, 'section_key' => 'digital_activity'],
                ['enabled' => $request->boolean('digital_activity_enabled')],
            );

            return redirect()->route('monitoring-reports.show', $monitoringReport)
                ->with('status', 'Sezioni del report aggiornate.');
        }

        // Stessa normalizzazione di ClientsController::update() - un campo
        // colore HTML5 manda già il cancelletto, ma non ci si affida a
        // quello.
        foreach (['brand_primary_color', 'brand_secondary_color'] as $colorField) {
            if (filled($data[$colorField] ?? null) && ! str_starts_with($data[$colorField], '#')) {
                $data[$colorField] = '#'.$data[$colorField];
            }
        }

        if ($request->boolean('remove_brand_logo')) {
            $branding->deleteLogo($customer);
            $data['brand_logo_path'] = null;
        }
        unset($data['remove_brand_logo']);

        if ($request->hasFile('brand_logo')) {
            $data['brand_logo_path'] = $branding->storeLogo($customer, $request->file('brand_logo'))['path'];
        }
        unset($data['brand_logo']);

        $customer->update($data);

        return redirect()->route('monitoring-reports.show', $monitoringReport)
            ->with('status', $section === 'branding' ? 'Branding del report aggiornato.' : 'Destinatari email aggiornati.');
    }

    public function print(MonitoringReport $monitoringReport, BusinessInsightArchiver $archiver, BusinessInsightDocumentRenderer $renderer): View
    {
        // Fase 1 di "Wi-Fire Business Insight" (piano approvato il
        // 10/09/2026): nuova copertina direzionale PRIMA del report
        // esistente, che resta identico e intero sotto - calcolata al
        // volo qui, mai salvata (una sola fonte di verità: il
        // MonitoringReport corrente + quello del mese precedente).
        // Sprint di consolidamento interno (10/09/2026): la composizione
        // (dashboard + sintesi + branding) è delegata a
        // BusinessInsightDocumentRenderer, l'unico punto che la sa fare -
        // prima questo controller e SendMonitoringReport la ripetevano
        // ciascuno per conto proprio.
        return view('monitoring-reports.print', array_merge(
            [
                'report' => $monitoringReport,
                // Il repository è la fonte primaria per i report già
                // pubblicati; il fallback mantiene leggibili i report
                // storici che non hanno ancora un documento archiviato.
                'documentHtml' => $archiver->readArchivedHtml($monitoringReport) ?? $monitoringReport->html,
            ],
            $renderer->compose($monitoringReport),
        ));
    }

    public function destroy(MonitoringReport $monitoringReport): RedirectResponse
    {
        abort_if(in_array($monitoringReport->status, ['sending', 'sent'], true), 409, 'Un report già inviato non può essere eliminato.');

        $customer = $monitoringReport->customer;
        $monitoringReport->delete();

        return redirect()->route('clients.show', $customer)->with('status', 'Report eliminato.');
    }

    public function regenerate(MonitoringReport $monitoringReport, UpdateMonthlyMonitoringReport $regenerateReport): RedirectResponse
    {
        // BUG REALE trovato il 14/09/2026: "Allowed memory size of
        // 134217728 bytes exhausted" (i 128MB di default PHP-FPM) su
        // questa azione con macchine dal payload molto grande (es. log
        // attività Windows con migliaia di eventi). Stesso identico
        // problema già risolto per relay:pull-reports (vedi
        // ini_set() lì) ma quella fix copre solo il comando CLI, non le
        // richieste web - il limite di memoria di PHP-FPM è separato.
        // Alzato solo qui, dove sappiamo che la rigenerazione può
        // servirne parecchia (UpdateMonthlyMonitoringReport::regenerate()
        // ricalcola tutto da capo, incluso l'arricchimento Zabbix).
        ini_set('memory_limit', '1G');

        // BUG REALE trovato il 14/09/2026, subito dopo la fix sopra:
        // risolto l'errore di memoria, la stessa rigenerazione sbatteva
        // subito dopo contro "Maximum execution time of 30 seconds
        // exceeded" dentro il cast JSON di Eloquent - decodificare da solo
        // il payload di un MachineReport con migliaia di eventi di
        // attività Windows ci mette più di 30 secondi. Nessuna
        // configurazione PHP-FPM personalizzata in questo progetto (vedi
        // Dockerfile, immagine base senza pool custom) - è il classico
        // max_execution_time di php.ini, non un limite duro di PHP-FPM:
        // set_time_limit(0) qui lo disattiva solo per questa richiesta.
        set_time_limit(0);

        abort_if(in_array($monitoringReport->status, ['sending', 'sent'], true), 409, 'Un report già inviato non può essere rigenerato.');

        $regenerateReport->regenerate($monitoringReport);

        return redirect()->route('monitoring-reports.show', $monitoringReport)
            ->with('status', 'Report rigenerato con gli ultimi dati disponibili.');
    }

    /**
     * Mai automatico: solo su richiesta esplicita del tecnico. Zippa i
     * MachineReport/AuditReport sorgente e li cancella - il report finale
     * (content/html) resta intatto e inviabile come prima. Dopo
     * l'archiviazione, "Rigenera" non avrà più le fonti grezze da cui
     * ripartire (sono state cancellate): è un tradeoff accettato, serve
     * solo a liberare spazio su dati ormai storici.
     */
    public function archiveRawData(MonitoringReport $monitoringReport, ArchiveMonitoringReportRawData $archive): RedirectResponse
    {
        try {
            $archive->execute($monitoringReport);
        } catch (RuntimeException $exception) {
            return back()->with('status', $exception->getMessage());
        }

        return redirect()->route('monitoring-reports.show', $monitoringReport)
            ->with('status', 'Dati grezzi archiviati e liberati. Lo zip resta scaricabile qui sopra.');
    }

    public function downloadRawDataArchive(MonitoringReport $monitoringReport): StreamedResponse
    {
        abort_if($monitoringReport->raw_data_archive_path === null, 404);

        return Storage::disk('local')->download(
            $monitoringReport->raw_data_archive_path,
            'dati-grezzi-'.$monitoringReport->period_start->format('Y-m').'.zip',
        );
    }
}
