<?php

namespace App\Http\Controllers;

use App\Actions\SendMonitoringReport;
use App\Models\MonitoringReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class MonitoringReportWorkflowController extends Controller
{
    public function update(Request $request, MonitoringReport $monitoringReport, string $transition, SendMonitoringReport $sendReport): RedirectResponse
    {
        $monitoringReport->load('customer');

        if ($transition === 'prepare') {
            abort_unless($request->user()->can('monitoring_reports.edit'), 403);
            abort_unless($monitoringReport->status === 'draft', 409);
            $monitoringReport->update(['status' => 'prepared', 'prepared_by' => $request->user()->id, 'prepared_at' => now(), 'locked_by' => null, 'locked_until' => null]);
        } elseif ($transition === 'approve') {
            abort_unless($request->user()->can('monitoring_reports.approve'), 403);
            abort_unless($monitoringReport->status === 'prepared', 409);
            $validated = $request->validate([
                'auto_send' => ['nullable', 'boolean'],
                'auto_send_day' => ['required_if:auto_send,1', 'nullable', 'integer', 'between:1,28'],
            ]);
            $automatic = $request->boolean('auto_send');
            abort_if($automatic && empty($monitoringReport->customer->reportRecipientsList()), 422, 'Il cliente non ha nessun indirizzo email configurato per il report.');
            $monitoringReport->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'scheduled_send_at' => $automatic ? $this->nextScheduledSendAt((int) $validated['auto_send_day']) : null,
                'scheduled_send_format' => $automatic ? 'html' : null,
                'auto_send_authorized_by' => $automatic ? $request->user()->id : null,
                'auto_send_authorized_at' => $automatic ? now() : null,
                'last_send_error' => null,
            ]);
        } elseif ($transition === 'send') {
            abort_unless($request->user()->can('monitoring_reports.send'), 403);
            // Anche da 'sent': permette di rimandare un report già
            // spedito (richiesto esplicitamente: "e come lo rinvio") -
            // prima l'unico modo era rigenerarlo da zero solo per
            // sbloccare lo stato, perdendo le modifiche a mano.
            abort_unless(in_array($monitoringReport->status, ['approved', 'sent'], true), 409);

            $customer = $monitoringReport->customer;
            $pool = $customer->reportRecipientsList();

            $validated = $request->validate([
                // Spuntabili tra quelle già in "magazzino" (email
                // principale + aggiuntive salvate sulla scheda cliente).
                'recipients' => ['nullable', 'array'],
                'recipients.*' => ['string', Rule::in($pool)],
                // Aggiunge un indirizzo nuovo E lo salva sul cliente per i
                // prossimi invii (richiesto esplicitamente: "aggiungi
                // email" - a differenza del campo sotto, che NON si salva).
                'new_email' => ['nullable', 'email'],
                // Usato SOLO per questo invio, mai salvato da nessuna
                // parte - richiesto esplicitamente come campo separato.
                'one_time_email' => ['nullable', 'email'],
            ]);

            if (filled($validated['new_email'] ?? null)) {
                $customer->update([
                    'audit_recipients' => collect(explode(',', (string) $customer->audit_recipients))
                        ->push($validated['new_email'])
                        ->map(fn (string $email) => trim($email))
                        ->filter()
                        ->unique()
                        ->implode(', '),
                ]);
            }

            // Se il form non manda affatto 'recipients' (nessuna spunta
            // tra le checkbox del "magazzino" mai stata sottoposta - es.
            // un invio via API/test senza passare dalla schermata) si
            // manda comunque all'intero magazzino, invece di rifiutare
            // l'invio: solo un'esplicita selezione parziale (checkbox
            // sottoposte anche se vuota) restringe davvero i destinatari.
            $selectedFromPool = $request->has('recipients') ? ($validated['recipients'] ?? []) : $pool;

            $recipients = collect($selectedFromPool)
                ->push($validated['new_email'] ?? null)
                ->push($validated['one_time_email'] ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();

            abort_if(empty($recipients), 422, 'Seleziona o aggiungi almeno un destinatario.');

            $sendReport->execute($monitoringReport, $request->user(), $recipients);
        } elseif ($transition === 'revert-to-draft') {
            // Riporta un report preparato/approvato/inviato in bozza -
            // richiesto esplicitamente ("essendo che ho mandato il
            // report... la possibilità di riportarlo come bozza"). Con la
            // separazione dall'Editor Documentale (10/09/2026) non serve
            // più a "sbloccare per modificare a mano" (non esiste più
            // modifica manuale, il contenuto è sempre generato dal motore)
            // - serve ad annullare preparazione/approvazione/invio per
            // poter rigenerare i dati (UpdateMonthlyMonitoringReport) prima
            // di una nuova verifica/approvazione, da rifare daccapo.
            abort_unless($request->user()->can('monitoring_reports.approve'), 403);
            abort_unless(in_array($monitoringReport->status, ['prepared', 'approved', 'sent'], true), 409);
            $monitoringReport->update([
                'status' => 'draft',
                'prepared_by' => null, 'prepared_at' => null,
                'approved_by' => null, 'approved_at' => null,
                'sent_by' => null, 'sent_at' => null,
                'scheduled_send_at' => null, 'scheduled_send_format' => null,
                'auto_send_authorized_by' => null, 'auto_send_authorized_at' => null,
                'last_send_error' => null, 'archive_error' => null,
                'locked_by' => null, 'locked_until' => null,
            ]);
        } elseif ($transition === 'cancel-auto-send') {
            abort_unless($request->user()->can('monitoring_reports.approve'), 403);
            abort_unless($monitoringReport->status === 'approved', 409);
            $monitoringReport->update([
                'scheduled_send_at' => null,
                'scheduled_send_format' => null,
                'auto_send_authorized_by' => null,
                'auto_send_authorized_at' => null,
                'last_send_error' => null,
            ]);
        } else {
            abort(404);
        }

        return back()->with('status', 'Stato del report aggiornato.');
    }

    private function nextScheduledSendAt(int $day): Carbon
    {
        $now = now();
        if ($now->day === $day) {
            return $now;
        }

        $scheduled = $now->copy()->startOfMonth()->day($day)->startOfDay();

        return $scheduled->isPast() ? $scheduled->addMonthNoOverflow() : $scheduled;
    }
}
