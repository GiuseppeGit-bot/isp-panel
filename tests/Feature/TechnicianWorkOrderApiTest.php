<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderOperationMaterial;
use App\Models\WorkOrderOperationTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianWorkOrderApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_only_receives_assigned_work_orders(): void
    {
        $technician = User::factory()->create();
        $assigned = WorkOrder::factory()->create(['technician_id' => $technician->id]);
        WorkOrder::factory()->create();

        $this->actingAs($technician)->getJson('/api/technician/work-orders')
            ->assertOk()
            ->assertJsonPath('data.0.id', $assigned->id)
            ->assertJsonCount(1, 'data');
    }

    public function test_departure_is_not_blocked_by_the_material_checklist(): void
    {
        $technician = User::factory()->create();
        $template = WorkOrderOperationTemplate::query()->create(['name' => 'Installazione']);
        WorkOrderOperationMaterial::query()->create([
            'work_order_operation_template_id' => $template->id,
            'name' => 'Router',
            'is_required' => true,
        ]);
        $workOrder = WorkOrder::factory()->create([
            'technician_id' => $technician->id,
            'field_status' => 'destination_set',
            'work_order_operation_template_id' => $template->id,
        ]);

        $this->actingAs($technician)
            ->postJson("/api/technician/work-orders/{$workOrder->id}/events", ['type' => 'departed'])
            ->assertCreated()
            ->assertJsonPath('data.field_status', 'departed');
    }

    public function test_technician_cannot_confirm_materials_from_another_workflow(): void
    {
        $technician = User::factory()->create();
        $template = WorkOrderOperationTemplate::query()->create(['name' => 'Installazione']);
        $workOrder = WorkOrder::factory()->create(['technician_id' => $technician->id, 'work_order_operation_template_id' => $template->id]);
        $foreignMaterial = WorkOrderOperationMaterial::query()->create([
            'work_order_operation_template_id' => WorkOrderOperationTemplate::query()->create(['name' => 'Riparazione'])->id,
            'name' => 'Materiale estraneo',
        ]);

        $this->actingAs($technician)->putJson("/api/technician/work-orders/{$workOrder->id}/materials", [
            'material_ids' => [$foreignMaterial->id],
        ])->assertUnprocessable();
    }
}
