<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfrastructureLinkRequest extends FormRequest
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
            'source_pop_id' => ['required', 'integer', 'different:destination_pop_id', 'exists:infrastructure_pops,id'],
            'destination_pop_id' => ['required', 'integer', 'exists:infrastructure_pops,id'],
            'source_port_id' => ['nullable', 'integer', 'exists:infrastructure_node_ports,id'],
            'destination_port_id' => ['nullable', 'integer', 'exists:infrastructure_node_ports,id'],
            'name' => ['required', 'string', 'max:120'],
            'medium' => ['required', Rule::in(['fiber', 'radio', 'ethernet'])],
            'capacity_mbps' => ['required', 'integer', 'between:1,1000000'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
