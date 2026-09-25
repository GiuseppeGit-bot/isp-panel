<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureUplinkRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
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
            'provider' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'capacity_mbps' => ['required', 'integer', 'between:1,1000000'],
            'handoff_type' => ['required', Rule::in(['ethernet', 'fiber', 'radio'])],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
