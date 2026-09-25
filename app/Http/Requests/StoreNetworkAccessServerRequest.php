<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNetworkAccessServerRequest extends FormRequest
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
            'freeradius_server_id' => ['nullable', 'integer', 'exists:freeradius_servers,id'],
            'name' => ['required', 'string', 'max:120', Rule::unique('network_access_servers', 'name')->ignore($this->route('networkAccessServer'))],
            'hostname' => ['nullable', 'string', 'max:255'],
            'management_ip' => ['nullable', 'ip'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
