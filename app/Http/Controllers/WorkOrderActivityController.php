<?php

namespace App\Http\Controllers;

use App\Http\Requests\LinkWorkOrderTicketRequest;
use App\Http\Requests\StoreWorkOrderNoteRequest;
use App\Http\Requests\StoreWorkOrderTimeEntryRequest;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use App\Services\WorkOrderTimeTrackingService;
use App\Services\WorkOrderVisibilityService;
use App\Services\ZammadApiService;
use App\Services\ZammadTicketCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dettaglio operativo dell'ordine di lavoro: tempo lavorato, registro delle
 * note tecniche con allegati e collegamento a un ticket Zammad.
 */
class WorkOrderActivityController extends Controller
{
    public function __construct(private readonly WorkOrderVisibilityService $visibility) {}

    public function show(WorkOrder $workOrder): View
    {
        $this->authorizeVisibility($workOrder);

        $workOrder->load(['site.customer', 'technician', 'notes.user', 'notes.attachments', 'timeEntries.user']);

        return view('work-orders.show', [
            'workOrder' => $workOrder,
            'workedSeconds' => $workOrder->workedSeconds(),
            'runningEntry' => $workOrder->timeEntries->first(fn ($entry) => $entry->ended_at === null && $entry->user_id === Auth::id()),
        ]);
    }

    public function startTimer(WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->start($workOrder, Auth::user());

        return back()->with('status', 'Timer avviato.');
    }

    public function stopTimer(WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->stop($workOrder, Auth::user());

        return back()->with('status', 'Timer fermato.');
    }

    public function storeTimeEntry(StoreWorkOrderTimeEntryRequest $request, WorkOrder $workOrder, WorkOrderTimeTrackingService $time): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $time->logManual($workOrder, $request->user(), $request->integer('minutes'), $request->validated('note'));

        return back()->with('status', 'Ore registrate.');
    }

    public function storeNote(StoreWorkOrderNoteRequest $request, WorkOrder $workOrder): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);

        $stored = [];
        try {
            DB::transaction(function () use ($request, $workOrder, &$stored): void {
                $note = $workOrder->notes()->create(['user_id' => $request->user()->id, 'body' => $request->validated('body')]);

                foreach ($request->file('files', []) as $file) {
                    $path = $file->store("work-orders/{$workOrder->id}", 'local');
                    $stored[] = $path;
                    $note->attachments()->create([
                        'work_order_id' => $workOrder->id,
                        'uploaded_by_id' => $request->user()->id,
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getClientMimeType(),
                        'size_bytes' => $file->getSize(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }

        return back()->with('status', 'Nota registrata.');
    }

    public function downloadAttachment(WorkOrder $workOrder, WorkOrderAttachment $attachment): StreamedResponse
    {
        $this->authorizeVisibility($workOrder);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function linkTicket(LinkWorkOrderTicketRequest $request, WorkOrder $workOrder, ZammadApiService $zammad, ZammadTicketCache $cache): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $ticketId = $request->integer('zammad_ticket_id');

        $ticket = $zammad->isConfigured()
            ? ($zammad->ticket($ticketId) ?? collect($cache->tickets()->data)->firstWhere('id', $ticketId))
            : null;
        if ($ticket === null) {
            throw ValidationException::withMessages(['zammad_ticket_id' => 'Ticket non trovato o Zammad non raggiungibile.']);
        }

        $workOrder->update(['zammad_ticket_id' => $ticketId, 'zammad_ticket_number' => $ticket['number'] ?? null]);

        return back()->with('status', 'Ticket collegato.');
    }

    public function unlinkTicket(WorkOrder $workOrder): RedirectResponse
    {
        $this->authorizeVisibility($workOrder);
        $workOrder->update(['zammad_ticket_id' => null, 'zammad_ticket_number' => null]);

        return back()->with('status', 'Ticket scollegato.');
    }

    private function authorizeVisibility(WorkOrder $workOrder): void
    {
        abort_unless($this->visibility->canSee(Auth::user(), $workOrder), 404);
    }
}
