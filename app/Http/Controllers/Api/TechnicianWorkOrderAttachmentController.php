<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TechnicianWorkOrderAttachmentController extends Controller
{
    public function store(Request $request, WorkOrder $workOrder): JsonResponse
    {
        abort_unless($workOrder->technician_id === $request->user()->id, 404);
        $data = $request->validate(['photo' => ['required', 'image', 'max:10240'], 'event_id' => ['nullable', 'integer', 'exists:work_order_field_events,id']]);
        if (isset($data['event_id'])) {
            abort_unless($workOrder->fieldEvents()->whereKey($data['event_id'])->exists(), 404);
        }

        $file = $request->file('photo');
        $path = $file->store("work-orders/{$workOrder->id}/field", 'local');
        $attachment = $workOrder->attachments()->create(['work_order_field_event_id' => $data['event_id'] ?? null, 'uploaded_by_id' => $request->user()->id, 'path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size_bytes' => $file->getSize()]);

        return response()->json(['data' => ['id' => $attachment->id]], 201);
    }
}
