<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureRackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'infrastructure_pop_id' => ['required', 'integer', 'exists:infrastructure_pops,id'],
            'name' => ['required', 'string', 'max:100'],
            'units_total' => ['required', 'integer', 'between:1,255'],
            'units_used' => ['required', 'integer', 'min:0', 'lte:units_total'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
