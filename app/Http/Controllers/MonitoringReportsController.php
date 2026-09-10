<?php

namespace App\Http\Controllers;

use App\Actions\ArchiveMonitoringReportRawData;
use App\Actions\UpdateMonthlyMonitoringReport;
use App\Models\MonitoringReport;
use App\Support\BusinessInsightArchiver;
use App\Support\BusinessInsightDocumentRenderer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitoringReportsController extends Controller
{
    public function show(MonitoringReport $monitoringReport, BusinessInsightArchiver $archiver): View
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
        ]);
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
