@php
    $hardware = $pc['hardware'] ?? [];
    $formatCapacity = static function ($value): string {
        return is_numeric($value) && $value >= 0
            ? rtrim(rtrim(number_format((float) $value, 1, ',', ''), '0'), ',').' GiB'
            : 'N/D';
    };
@endphp
{{--
    Sottotesti (GB disco/RAM, tipo disco, modello CPU) commentati per ora
    (richiesto esplicitamente, 16/09/2026: "rendi più sottili le colonne,
    devono essere come l'ultimo screen mandato") - allargavano/appesantivano
    troppo le righe della tabella rispetto al layout compatto voluto. Il
    dato resta comunque disponibile in $hardware, solo non stampato qui -
    per riattivarlo basta togliere questo commento.

@if ($kind === 'disk')
    @if (isset($hardware['disk_free_gb']) || isset($hardware['disk_total_gb']))
        <small class="v2-hardware-value">{{ $formatCapacity($hardware['disk_free_gb'] ?? null) }} liberi / {{ $formatCapacity($hardware['disk_total_gb'] ?? null) }}</small>
    @endif
    @if (! empty($hardware['disk_type']))
        <small class="v2-hardware-value" data-insight-key="disk_type" data-insight-value="{{ $hardware['disk_type'] }}">{{ $hardware['disk_type'] }}</small>
    @endif
@elseif ($kind === 'ram')
    @if (isset($hardware['ram_used_gb']) || isset($hardware['ram_total_gb']))
        <small class="v2-hardware-value">{{ $formatCapacity($hardware['ram_used_gb'] ?? null) }} usati / {{ $formatCapacity($hardware['ram_total_gb'] ?? null) }}</small>
    @endif
@elseif (! empty($hardware['cpu_model']))
    <small class="v2-hardware-value">{{ $hardware['cpu_model'] }}</small>
@endif

--}}
