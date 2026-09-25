@extends('layouts.app')

@section('title', 'Infrastruttura WiFire')

@php
    $statusMeta = [
        'active' => ['label' => 'Attivo', 'class' => 'bg-success-50 text-success-700'],
        'maintenance' => ['label' => 'Manutenzione', 'class' => 'bg-warning-50 text-warning-700'],
        'inactive' => ['label' => 'Non attivo', 'class' => 'bg-ink-100 text-ink-600'],
    ];
    $formControlClass = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100';
    $primaryButtonClass = 'inline-flex items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500 active:scale-[0.98]';
@endphp

@section('content')
    <div class="mb-6">
        @php $titles = ['all' => ['Infrastruttura WiFire', 'Anagrafica tecnica di nodi, punti di presenza e rack.'], 'nodes' => ['Nodi infrastruttura', 'Sedi fisiche e punti tecnici della rete.'], 'pops' => ['POP', 'Punti di presenza collegati ai nodi.'], 'racks' => ['Rack', 'Armadi e occupazione delle unità per POP.']]; @endphp
        <h2 class="text-xl font-semibold tracking-tight text-ink-900">{{ $titles[$section][0] }}</h2>
        <p class="mt-1 text-sm text-ink-500">{{ $titles[$section][1] }}</p>
    </div>

    @if (session('success'))
        <div class="mb-5 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('success') }}</div>
    @endif

    <div class="space-y-8">
        @if (in_array($section, ['all', 'nodes'], true))
        <section id="node" class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5">
            <div class="mb-4 flex items-center justify-between gap-4">
                <div>
                    <h3 class="font-semibold text-ink-900">Nodi infrastruttura</h3>
                    <p class="text-sm text-ink-500">Sedi fisiche e punti tecnici della rete.</p>
                </div>
                <span class="wf-badge bg-brand-50 text-brand-700">{{ $nodes->count() }} nodi</span>
            </div>

            @can('network.manage')
                <form action="{{ route('infrastructure.nodes.store') }}" method="POST" class="mb-5 grid gap-3 rounded-xl bg-ink-50 p-4 md:grid-cols-4">
                    @csrf
                    <input name="code" value="{{ old('code') }}" required placeholder="Codice (es. NODO-BARI)" class="{{ $formControlClass }}" />
                    <input name="name" value="{{ old('name') }}" required placeholder="Nome del nodo" class="{{ $formControlClass }}" />
                    <input name="city" value="{{ old('city') }}" placeholder="Città" class="{{ $formControlClass }}" />
                    <select name="status" class="{{ $formControlClass }}">
                        @foreach ($statusMeta as $value => $meta)<option value="{{ $value }}">{{ $meta['label'] }}</option>@endforeach
                    </select>
                    <input name="address" value="{{ old('address') }}" placeholder="Indirizzo (facoltativo)" class="{{ $formControlClass }} md:col-span-2" />
                    <input name="latitude" value="{{ old('latitude') }}" inputmode="decimal" placeholder="Latitudine" class="{{ $formControlClass }}" />
                    <input name="longitude" value="{{ old('longitude') }}" inputmode="decimal" placeholder="Longitudine" class="{{ $formControlClass }}" />
                    <div class="md:col-span-4"><button class="{{ $primaryButtonClass }}" type="submit">Aggiungi nodo</button></div>
                </form>
            @endcan

            <div class="overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead><tr class="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500"><th class="px-3 py-2">Codice</th><th class="px-3 py-2">Nodo</th><th class="px-3 py-2">Località</th><th class="px-3 py-2">POP</th><th class="px-3 py-2">Stato</th></tr></thead><tbody class="divide-y divide-ink-100">@forelse ($nodes as $node)<tr><td class="px-3 py-3 font-mono text-xs">{{ $node->code }}</td><td class="px-3 py-3 font-medium">{{ $node->name }}</td><td class="px-3 py-3 text-ink-600">{{ $node->city ?: '—' }}</td><td class="px-3 py-3">{{ $node->pops_count }}</td><td class="px-3 py-3"><span class="wf-badge {{ $statusMeta[$node->status]['class'] }}">{{ $statusMeta[$node->status]['label'] }}</span></td></tr>@empty<tr><td colspan="5" class="px-3 py-8 text-center text-ink-400">Nessun nodo registrato.</td></tr>@endforelse</tbody></table></div>
        </section>
        @endif

        @if (in_array($section, ['all', 'pops'], true))
        <section id="pop" class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5">
            <div class="mb-4 flex items-center justify-between gap-4"><div><h3 class="font-semibold text-ink-900">POP</h3><p class="text-sm text-ink-500">Punti di presenza ospitati nei nodi.</p></div><span class="wf-badge bg-brand-50 text-brand-700">{{ $pops->count() }} POP</span></div>
            @can('network.manage')
                <form action="{{ route('infrastructure.pops.store') }}" method="POST" class="mb-5 grid gap-3 rounded-xl bg-ink-50 p-4 md:grid-cols-4">@csrf
                    <select name="infrastructure_node_id" required class="{{ $formControlClass }}"><option value="">Seleziona nodo</option>@foreach ($nodes as $node)<option value="{{ $node->id }}">{{ $node->code }} — {{ $node->name }}</option>@endforeach</select><input name="code" required placeholder="Codice POP" class="{{ $formControlClass }}" /><input name="name" required placeholder="Nome POP" class="{{ $formControlClass }}" /><input name="power_capacity_kw" inputmode="decimal" placeholder="Potenza kW" class="{{ $formControlClass }}" /><select name="status" class="{{ $formControlClass }}">@foreach ($statusMeta as $value => $meta)<option value="{{ $value }}">{{ $meta['label'] }}</option>@endforeach</select><div class="md:col-span-3"><button class="{{ $primaryButtonClass }}" type="submit">Aggiungi POP</button></div>
                </form>
            @endcan
            <div class="overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead><tr class="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500"><th class="px-3 py-2">Codice</th><th class="px-3 py-2">POP</th><th class="px-3 py-2">Nodo</th><th class="px-3 py-2">Rack</th><th class="px-3 py-2">Stato</th></tr></thead><tbody class="divide-y divide-ink-100">@forelse ($pops as $pop)<tr><td class="px-3 py-3 font-mono text-xs">{{ $pop->code }}</td><td class="px-3 py-3 font-medium">{{ $pop->name }}</td><td class="px-3 py-3">{{ $pop->node->code }}</td><td class="px-3 py-3">{{ $pop->racks_count }}</td><td class="px-3 py-3"><span class="wf-badge {{ $statusMeta[$pop->status]['class'] }}">{{ $statusMeta[$pop->status]['label'] }}</span></td></tr>@empty<tr><td colspan="5" class="px-3 py-8 text-center text-ink-400">Crea prima un nodo, poi aggiungi un POP.</td></tr>@endforelse</tbody></table></div>
        </section>
        @endif

        @if (in_array($section, ['all', 'racks'], true))
        <section id="rack" class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5">
            <div class="mb-4 flex items-center justify-between gap-4"><div><h3 class="font-semibold text-ink-900">Rack</h3><p class="text-sm text-ink-500">Capacità e occupazione dei rack nei POP.</p></div><span class="wf-badge bg-brand-50 text-brand-700">{{ $racks->count() }} rack</span></div>
            @can('network.manage')
                <form action="{{ route('infrastructure.racks.store') }}" method="POST" class="mb-5 grid gap-3 rounded-xl bg-ink-50 p-4 md:grid-cols-5">@csrf
                    <select name="infrastructure_pop_id" required class="{{ $formControlClass }}"><option value="">Seleziona POP</option>@foreach ($pops as $pop)<option value="{{ $pop->id }}">{{ $pop->code }} — {{ $pop->name }}</option>@endforeach</select><input name="name" required placeholder="Nome rack" class="{{ $formControlClass }}" /><input name="units_total" required type="number" min="1" max="255" value="42" class="{{ $formControlClass }}" /><input name="units_used" required type="number" min="0" value="0" class="{{ $formControlClass }}" /><select name="status" class="{{ $formControlClass }}">@foreach ($statusMeta as $value => $meta)<option value="{{ $value }}">{{ $meta['label'] }}</option>@endforeach</select><div class="md:col-span-5"><button class="{{ $primaryButtonClass }}" type="submit">Aggiungi rack</button></div>
                </form>
            @endcan
            <div class="overflow-x-auto"><table class="w-full min-w-[620px] text-left text-sm"><thead><tr class="border-b border-ink-100 text-xs uppercase tracking-wide text-ink-500"><th class="px-3 py-2">Rack</th><th class="px-3 py-2">POP</th><th class="px-3 py-2">Nodo</th><th class="px-3 py-2">Occupazione</th><th class="px-3 py-2">Stato</th></tr></thead><tbody class="divide-y divide-ink-100">@forelse ($racks as $rack)<tr><td class="px-3 py-3 font-medium">{{ $rack->name }}</td><td class="px-3 py-3">{{ $rack->pop->code }}</td><td class="px-3 py-3">{{ $rack->pop->node->code }}</td><td class="px-3 py-3">{{ $rack->units_used }}U / {{ $rack->units_total }}U</td><td class="px-3 py-3"><span class="wf-badge {{ $statusMeta[$rack->status]['class'] }}">{{ $statusMeta[$rack->status]['label'] }}</span></td></tr>@empty<tr><td colspan="5" class="px-3 py-8 text-center text-ink-400">Crea prima un POP, poi aggiungi un rack.</td></tr>@endforelse</tbody></table></div>
        </section>
        @endif
    </div>
@endsection
