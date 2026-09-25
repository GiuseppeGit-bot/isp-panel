<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructurePopRequest extends FormRequest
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
            'infrastructure_node_id' => ['required', 'integer', 'exists:infrastructure_nodes,id'],
            'code' => ['required', 'string', 'max:30', 'alpha_dash', Rule::unique('infrastructure_pops', 'code')->ignore($this->route('pop'))],
            'name' => ['required', 'string', 'max:120'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'power_capacity_kw' => ['nullable', 'numeric', 'min:0', 'max:99999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
