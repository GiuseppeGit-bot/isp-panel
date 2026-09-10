@props(['label', 'value', 'icon' => 'check-circle', 'trend' => null, 'accent' => 'brand'])

@php
    // Card piatta chiara, coerente con lo stile del resto del gestionale (che
    // è già chiaro/piatto ovunque - queste erano le uniche card scure con
    // gradiente/bagliore al passaggio del mouse dell'intera app, un pezzo
    // visivamente scollegato dal resto). Stessa logica delle pillole di
    // stato già usate altrove: sfondo tinta chiara + testo della stessa
    // famiglia di colore, mai bianco su sfondo scuro.
    $accents = [
        'brand' => ['bg' => 'bg-brand-50', 'text' => 'text-brand-600'],
        'emerald' => ['bg' => 'bg-success-50', 'text' => 'text-success-600'],
        'amber' => ['bg' => 'bg-warning-50', 'text' => 'text-warning-600'],
        'rose' => ['bg' => 'bg-critical-50', 'text' => 'text-critical-600'],
    ][$accent] ?? ['bg' => 'bg-brand-50', 'text' => 'text-brand-600'];
@endphp

<div
    {{ $attributes->merge(['class' => 'rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5 transition hover:border-ink-200']) }}
>
    <div class="flex items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="truncate text-xs font-medium uppercase tracking-[0.08em] text-ink-500">{{ $label }}</p>
            <p class="mt-2 text-3xl font-semibold tracking-tight text-ink-900">{{ $value }}</p>
        </div>

        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $accents['bg'] }} {{ $accents['text'] }}">
            <x-icon :name="$icon" class="h-5 w-5" />
        </span>
    </div>

    @if ($trend)
        <p class="mt-4 flex items-center gap-1 text-xs font-medium {{ str_starts_with($trend, '-') ? 'text-critical-600' : 'text-success-600' }}">
            {{ $trend }}
            <span class="font-normal text-ink-400">vs mese scorso</span>
        </p>
    @endif
</div>
