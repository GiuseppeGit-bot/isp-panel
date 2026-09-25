<?php

namespace App\Http\Requests;

use App\Models\InfrastructureNodePort;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreNodePortRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $port = $this->route('port');

        return [
            'infrastructure_node_id' => ['required', 'integer', 'exists:infrastructure_nodes,id'],
            'name' => ['required', 'string', 'max:60', Rule::unique('infrastructure_node_ports', 'name')
                ->where('infrastructure_node_id', $this->integer('infrastructure_node_id'))->ignore($port)],
            'port_type' => ['required', Rule::in(InfrastructureNodePort::TYPES)],
            'speed_mbps' => ['nullable', 'integer', 'between:1,1000000'],
            'status' => ['required', Rule::in(['enabled', 'disabled'])],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
