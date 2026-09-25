<?php

namespace App\Http\Requests;

use App\Models\IpSubnet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'address' => [
                'required',
                'ipv4',
                Rule::unique('ip_addresses', 'address')->where(fn ($query) => $query->where('ip_subnet_id', $this->integer('ip_subnet_id'))),
            ],
            'type' => ['required', Rule::in(['customer', 'infrastructure', 'gateway', 'reserved'])],
            'status' => ['required', Rule::in(['free', 'assigned', 'reserved'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['ip_subnet_id', 'address'])) {
                return;
            }

            $subnet = IpSubnet::query()->find($this->integer('ip_subnet_id'));
            if ($subnet === null || ! $this->belongsToSubnet((string) $this->input('address'), $subnet->cidr)) {
                $validator->errors()->add('address', 'L’indirizzo deve appartenere alla subnet selezionata.');
            }
        }];
    }

    private function belongsToSubnet(string $address, string $cidr): bool
    {
        [$networkAddress, $prefix] = explode('/', $cidr, 2);
        $mask = (int) $prefix === 0 ? 0 : ((-1 << (32 - (int) $prefix)) & 0xFFFFFFFF);

        return ($this->ipv4ToInteger($address) & $mask) === ($this->ipv4ToInteger($networkAddress) & $mask);
    }

    private function ipv4ToInteger(string $address): int
    {
        return unpack('N', inet_pton($address))[1];
    }
}
