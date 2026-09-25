<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIpAddressRequest extends FormRequest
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
            'ip_subnet_id' => ['required', 'integer', 'exists:ip_subnets,id'],
            'address' => ['required', 'ipv4'],
            'type' => ['required', Rule::in(['customer', 'infrastructure', 'gateway', 'reserved'])],
            'status' => ['required', Rule::in(['free', 'assigned', 'reserved'])],
        ];
    }
}
