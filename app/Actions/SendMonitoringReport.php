<?php

namespace App\Actions;

use App\Models\MonitoringReport;
use App\Models\User;
use App\Support\BusinessInsightArchiver;
use App\Support\BusinessInsightDocumentRenderer;
use DomainException;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendMonitoringReport
{
    public function __construct(
        private readonly BusinessInsightDocumentRenderer $renderer,
        private readonly BusinessInsightArchiver $archiver,
    ) {}

    /**
     * @param  array<int, string>|null  $recipients  Destinatari scelti per QUESTO invio
     *                                               (checkbox + "aggiungi email" + "solo per questo invio" - vedi
     *                                               MonitoringReportWorkflowController) - se non passato (es. invio
     *                                               automatico programmato, nessun umano presente per scegliere), usa il
     *                                               magazzino del cliente (Customer::reportRecipientsList()).
     */
    public function execute(MonitoringReport $report, ?User $sender = null, ?array $recipients = null): void
    {
        // Anche da 'sent': un report già inviato si può rimandare (es. per
        // testare un cambiamento nel formato, o perché il primo invio è
        // arrivato a un indirizzo sbagliato) - richiesto esplicitamente
        // ("e come lo rinvio"), prima l'unico modo era rigenerare l'intero
        // report da zero (perdendo le modifiche a mano) solo per liberare
        // lo stato. $statusBeforeSending: se l'invio fallisce, si torna
        // allo stato di partenza (approved o sent), non sempre "approved".
        $statusBeforeSending = $report->status;
        $claimed = MonitoringReport::query()
            ->whereKey($report->id)
            ->whereIn('status', ['approved', 'sent'])
            ->where(fn ($query) => $query->whereNull('locked_until')->orWhere('locked_until', '<=', now()))
            ->update(['status' => 'sending', 'last_send_error' => null]);

        if ($claimed !== 1) {
            throw new DomainException('Il report non è più disponibile per l’invio.');
        }

        $report->refresh()->load('customer');

        try {
            $recipients ??= $report->customer->reportRecipientsList();
            if (empty($recipients)) {
                throw new DomainException('Il cliente non ha un indirizzo email configurato per il report.');
            }

            // Il corpo dell'email è solo una breve descrizione (vedi
            // emails/monitoring-report-sent.blade.php) - il report
            // completo (stessa vista di sempre) va allegato come file HTML
            // scaricabile, non più incollato nel messaggio: prima il
            // cliente si trovava l'intero report - grafici, tabelle,
            // presenze - come corpo grezzo dell'email (segnalato
            // esplicitamente: "si è inviato html nel report"). Sprint di
            // consolidamento interno (10/09/2026): la composizione del
            // documento (dashboard + sintesi + branding + rendering della
            // vista) è delegata a BusinessInsightDocumentRenderer, lo
            // stesso punto usato da MonitoringReportsController::print().
            $document = $this->renderer->render($report);
            $fullReportHtml = $document['html'];
            $archiveError = null;

            // Il documento viene pubblicato prima della distribuzione: da
            // questo punto il Repository è la sorgente ufficiale anche per
            // lo ZIP. In caso di errore manteniamo il fallback transitorio
            // al rendering appena prodotto, senza bloccare l'invio.
            try {
                $this->archiver->archive($report, $fullReportHtml);
                $fullReportHtml = $this->archiver->readArchivedHtml($report) ?? $fullReportHtml;
            } catch (Throwable $exception) {
                $archiveError = Str::limit($exception->getMessage(), 2000);
                Log::error('Archiviazione del Business Insight Report nelle Cartelle non riuscita prima dell’invio.', [
                    'monitoring_report_id' => $report->id,
                    'customer_id' => $report->customer_id,
                    'exception' => $exception,
                ]);
            }
            $emailBody = view('emails.monitoring-report-sent', ['report' => $report, 'branding' => $document['branding'], 'sectionsConfig' => $document['sectionsConfig']])->render();

            // Evoluzione della gestione documentale (10/09/2026): il
            // documento resta sempre l'HTML autosufficiente, ma molti
            // sistemi di posta bloccano gli allegati .html - per questo
            // viene inviato dentro uno ZIP (semplice contenitore, non un
            // secondo formato).
            $documentName = $this->archiver->documentName($report);
            $zipName = 'Report-'.Str::slug($report->customer->name).'-'.$report->period_start->format('Y-m').'.zip';
            $zipContents = $this->archiver->buildEmailZip($fullReportHtml, $documentName);

            Mail::html($emailBody, function (Message $message) use ($report, $recipients, $zipContents, $zipName): void {
                $message->to($recipients)
                    ->subject('Report di monitoraggio - '.$report->customer->name)
                    ->attachData($zipContents, $zipName, ['mime' => 'application/zip']);
            });
        } catch (Throwable $exception) {
            $failure = [
                'status' => $statusBeforeSending,
                'last_send_error' => Str::limit($exception->getMessage(), 2000),
            ];
            if ($report->scheduled_send_at?->lte(now())) {
                $failure['scheduled_send_at'] = now()->addHour();
            }
            $report->update($failure);

            throw $exception;
        }

        $report->update([
            'status' => 'sent',
            'sent_by' => $sender?->id ?? $report->auto_send_authorized_by,
            'sent_at' => now(),
            'scheduled_send_at' => null,
            'scheduled_send_format' => null,
            'last_send_error' => null,
            'archive_error' => $archiveError,
        ]);
    }
}
