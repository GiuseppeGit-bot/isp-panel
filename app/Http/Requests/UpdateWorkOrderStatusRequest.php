<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Nessun middleware 'permission:...' sulla rotta: il permesso
        // richiesto dipende dallo stato di destinazione (move_status vs
        // complete) - controllato dentro WorkOrdersController::updateStatus().
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['scheduled', 'in_progress', 'completed', 'cancelled'])],
        ];
    }
}
