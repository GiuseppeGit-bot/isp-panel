<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignIpAddressRequest extends FormRequest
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
        return [
            'site_assignment_id' => ['required', 'integer', 'exists:site_assignments,id'],
            'connection_type' => ['required', Rule::in(['static_ip', 'dhcp', 'pppoe'])],
        ];
    }
}
