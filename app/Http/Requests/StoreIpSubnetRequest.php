<?php

namespace App\Http\Requests;

use App\Models\IpBlock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreIpSubnetRequest extends FormRequest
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
            'ip_block_id' => ['required', 'integer', 'exists:ip_blocks,id'],
            'cidr' => ['required', 'string', 'max:43', function (string $attribute, mixed $value, \Closure $fail): void {
                [$address, $prefix] = array_pad(explode('/', (string) $value, 2), 2, null);
                if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false || filter_var($prefix, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 32]]) === false) {
                    $fail('Inserisci una subnet IPv4 in formato CIDR valido.');
                }
            }],
            'gateway' => ['nullable', 'ipv4'],
            'vlan_id' => ['nullable', 'integer', 'between:1,4094'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['ip_block_id', 'cidr'])) {
                return;
            }

            $block = IpBlock::query()->find($this->integer('ip_block_id'));
            if ($block === null || ! $this->isSubnetOf((string) $this->input('cidr'), $block->cidr)) {
                $validator->errors()->add('cidr', 'La subnet deve essere contenuta nel blocco IP selezionato.');
            }
        }];
    }

    private function isSubnetOf(string $subnet, string $block): bool
    {
        [$subnetAddress, $subnetPrefix] = explode('/', $subnet, 2);
        [$blockAddress, $blockPrefix] = explode('/', $block, 2);
        $prefix = (int) $blockPrefix;
        $mask = $prefix === 0 ? 0 : ((-1 << (32 - $prefix)) & 0xFFFFFFFF);

        return (int) $subnetPrefix >= $prefix
            && (($this->ipv4ToInteger($subnetAddress) & $mask) === ($this->ipv4ToInteger($blockAddress) & $mask));
    }

    private function ipv4ToInteger(string $address): int
    {
        return unpack('N', inet_pton($address))[1];
    }
}
