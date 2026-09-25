<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreIpBlockRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'cidr' => ['required', 'string', 'max:43', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $this->isValidIpv4Cidr((string) $value)) {
                    $fail('Inserisci una rete IPv4 in formato CIDR valido.');
                }
            }],
            'type' => ['required', Rule::in(['public', 'cgnat', 'private'])],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    private function isValidIpv4Cidr(string $cidr): bool
    {
        [$address, $prefix] = array_pad(explode('/', $cidr, 2), 2, null);

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
            && filter_var($prefix, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32]]) !== false;
    }
}
