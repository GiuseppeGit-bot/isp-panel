<?php

namespace App\Http\Requests;

use App\Models\Machine;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerMachineRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'machine_id' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Machine::class, 'machine_id')->where(
                    fn ($query) => $query->where('customer_id', $this->route('customer')->id),
                ),
            ],
            'hostname' => ['nullable', 'string', 'max:255'],
            'platform' => ['required', 'in:windows,linux'],
            'poll_interval_seconds' => ['required', 'integer', 'min:60', 'max:86400'],
        ];
    }
}
