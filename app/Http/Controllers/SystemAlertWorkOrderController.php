<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAlertWorkOrderRequest;
use App\Models\SystemAlert;
use App\Models\WorkOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class SystemAlertWorkOrderController extends Controller
{
    public function store(StoreAlertWorkOrderRequest $request, SystemAlert $systemAlert): RedirectResponse
    {
        abort_unless($systemAlert->status === 'open', 409);
        $validated = $request->validated();
        abort_unless($systemAlert->customer->sites()->whereKey($validated['customer_site_id'])->exists(), 404);

        $workOrder = DB::transaction(function () use ($request, $systemAlert, $validated): WorkOrder {
            $workOrder = WorkOrder::query()->create([
                'customer_site_id' => $validated['customer_site_id'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? $systemAlert->message,
                'scheduled_start' => now(),
                'scheduled_end' => now()->addHour(),
                'status' => 'scheduled',
                'priority' => $systemAlert->severity === 'critical' ? 'urgent' : 'high',
                'technician_id' => $validated['technician_id'] ?? null,
                'assigned_by_id' => $request->user()->id,
            ]);
            $systemAlert->update(['status' => 'converted', 'work_order_id' => $workOrder->id]);

            return $workOrder;
        });

        return redirect()->route('clients.show', $systemAlert->customer_id)->with('status', "Attività #{$workOrder->id} creata dall'alert.");
    }
}
