<?php

namespace App\Support\Network;

final readonly class TopologyLinkData
{
    public function __construct(
        public int $sourcePopId,
        public int $destinationPopId,
        public string $name,
        public string $medium,
        public int $capacityMbps,
        public string $status,
        public ?int $sourcePortId = null,
        public ?int $destinationPortId = null,
        public ?string $notes = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Dati validati dalla FormRequest.
     */
    public static function fromValidated(array $data): self
    {
        return new self(
            (int) $data['source_pop_id'],
            (int) $data['destination_pop_id'],
            (string) $data['name'],
            (string) $data['medium'],
            (int) $data['capacity_mbps'],
            (string) $data['status'],
            isset($data['source_port_id']) ? (int) $data['source_port_id'] : null,
            isset($data['destination_port_id']) ? (int) $data['destination_port_id'] : null,
            $data['notes'] ?? null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'source_pop_id' => $this->sourcePopId,
            'destination_pop_id' => $this->destinationPopId,
            'source_port_id' => $this->sourcePortId,
            'destination_port_id' => $this->destinationPortId,
            'name' => $this->name,
            'medium' => $this->medium,
            'capacity_mbps' => $this->capacityMbps,
            'status' => $this->status,
            'notes' => $this->notes,
        ];
    }
}
