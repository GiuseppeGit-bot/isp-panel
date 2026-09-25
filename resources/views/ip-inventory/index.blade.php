@extends('layouts.app')

@section('title', 'IP pubblici e subnet')

@php($control = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100')
@php($button = 'inline-flex rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-500/30')

@section('content')
    @if ($errors->any())
        <div class="mb-5 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif
    <div class="mb-6">
        <h2 class="text-xl font-semibold text-ink-900">IP pubblici / subnet</h2>
        <p class="mt-1 text-sm text-ink-500">Inventario IPv4 di blocchi, subnet e indirizzi.</p>
    </div>

    @if (session('success'))
        <div class="mb-5 rounded-xl bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('success') }}</div>
    @endif

    <div class="space-y-8">
        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Blocchi IP</h3>

            @can('ip_inventory.edit')
                <form method="POST" action="{{ route('ip-inventory.blocks.store') }}" class="my-4 grid gap-3 md:grid-cols-4">
                    @csrf
                    <input name="name" required placeholder="Nome blocco" class="{{ $control }}">
                    <input name="cidr" required placeholder="79.16.100.0/22" class="{{ $control }}">
                    <select name="type" class="{{ $control }}">
                        <option value="public">Pubblico</option>
                        <option value="cgnat">CGNAT</option>
                        <option value="private">Privato</option>
                    </select>
                    <button class="{{ $button }}">Aggiungi</button>
                </form>
            @endcan

            @forelse ($blocks as $block)
                <div x-data="{ edit: false }" class="mb-2 rounded-xl bg-ink-50 px-4 py-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ $block->name }} · {{ $block->cidr }} · {{ $block->type }}</span>
                        <span class="flex items-center gap-2">{{ $block->subnets_count }} subnet
                            @can('ip_inventory.edit')
                                <button type="button" @click="edit = !edit" title="Modifica" aria-label="Modifica" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500 text-white"><x-icon name="edit" class="h-4 w-4" /></button>
                                <form method="POST" action="{{ route('ip-inventory.blocks.destroy', $block) }}" onsubmit="return confirm('Eliminare il blocco?')">@csrf @method('DELETE')<button title="Elimina" aria-label="Elimina" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-critical-500 text-white"><x-icon name="x" class="h-4 w-4" /></button></form>
                            @endcan
                        </span>
                    </div>
                    @can('ip_inventory.edit')
                        <form x-show="edit" x-cloak method="POST" action="{{ route('ip-inventory.blocks.update', $block) }}" class="mt-3 grid gap-3 md:grid-cols-4">
                            @csrf @method('PUT')
                            <input name="name" value="{{ $block->name }}" required class="{{ $control }}">
                            <input name="cidr" value="{{ $block->cidr }}" required class="{{ $control }}">
                            <select name="type" class="{{ $control }}">@foreach (['public' => 'Pubblico', 'cgnat' => 'CGNAT', 'private' => 'Privato'] as $value => $label)<option value="{{ $value }}" @selected($block->type === $value)>{{ $label }}</option>@endforeach</select>
                            <button class="{{ $button }}">Salva</button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="text-sm text-ink-400">Nessun blocco registrato.</p>
            @endforelse

            @if ($blocks->hasPages())
                <div class="mt-4">{{ $blocks->links() }}</div>
            @endif
        </section>

        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Subnet</h3>

            @can('ip_inventory.edit')
                <form method="POST" action="{{ route('ip-inventory.subnets.store') }}" class="my-4 grid gap-3 md:grid-cols-5">
                    @csrf
                    <select name="ip_block_id" required class="{{ $control }}">
                        <option value="">Blocco</option>
                        @foreach ($blockOptions as $block)
                            <option value="{{ $block->id }}">{{ $block->cidr }}</option>
                        @endforeach
                    </select>
                    <input name="cidr" required placeholder="79.16.100.0/29" class="{{ $control }}">
                    <input name="gateway" placeholder="Gateway" class="{{ $control }}">
                    <input name="vlan_id" type="number" placeholder="VLAN" class="{{ $control }}">
                    <button class="{{ $button }}">Aggiungi</button>
                </form>
            @endcan

            @forelse ($subnets as $subnet)
                <div x-data="{ edit: false }" class="mb-2 rounded-xl bg-ink-50 px-4 py-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ $subnet->cidr }} · {{ $subnet->block->name }}@if ($subnet->vlan_id) · VLAN {{ $subnet->vlan_id }}@endif</span>
                        <span class="flex items-center gap-2">{{ $subnet->addresses_count }} IP
                            @can('ip_inventory.edit')
                                <button type="button" @click="edit = !edit" title="Modifica" aria-label="Modifica" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-blue-500 text-white"><x-icon name="edit" class="h-4 w-4" /></button>
                                <form method="POST" action="{{ route('ip-inventory.subnets.destroy', $subnet) }}" onsubmit="return confirm('Eliminare la subnet?')">@csrf @method('DELETE')<button title="Elimina" aria-label="Elimina" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-critical-500 text-white"><x-icon name="x" class="h-4 w-4" /></button></form>
                            @endcan
                        </span>
                    </div>
                    @can('ip_inventory.edit')
                        <form x-show="edit" x-cloak method="POST" action="{{ route('ip-inventory.subnets.update', $subnet) }}" class="mt-3 grid gap-3 md:grid-cols-5">
                            @csrf @method('PUT')
                            <select name="ip_block_id" required class="{{ $control }}">@foreach ($blockOptions as $option)<option value="{{ $option->id }}" @selected($option->id === $subnet->ip_block_id)>{{ $option->cidr }}</option>@endforeach</select>
                            <input name="cidr" value="{{ $subnet->cidr }}" required class="{{ $control }}">
                            <input name="gateway" value="{{ $subnet->gateway }}" placeholder="Gateway" class="{{ $control }}">
                            <input name="vlan_id" type="number" value="{{ $subnet->vlan_id }}" placeholder="VLAN" class="{{ $control }}">
                            <button class="{{ $button }}">Salva</button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="text-sm text-ink-400">Nessuna subnet registrata.</p>
            @endforelse

            @if ($subnets->hasPages())
                <div class="mt-4">{{ $subnets->links() }}</div>
            @endif
        </section>

        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold">Indirizzi IP</h3>

            @can('ip_inventory.edit')
                <form method="POST" action="{{ route('ip-inventory.addresses.store') }}" class="my-4 grid gap-3 md:grid-cols-4">
                    @csrf
                    <select name="ip_subnet_id" required class="{{ $control }}">
                        <option value="">Subnet</option>
                        @foreach ($subnetOptions as $subnet)
                            <option value="{{ $subnet->id }}">{{ $subnet->cidr }}</option>
                        @endforeach
                    </select>
                    <input name="address" required placeholder="79.16.100.2" class="{{ $control }}">
                    <select name="type" class="{{ $control }}">
                        <option value="customer">Cliente</option>
                        <option value="infrastructure">Infrastruttura</option>
                        <option value="gateway">Gateway</option>
                        <option value="reserved">Riservato</option>
                    </select>
                    <select name="status" class="{{ $control }}">
                        <option value="free">Libero</option>
                        <option value="assigned">Assegnato</option>
                        <option value="reserved">Riservato</option>
                    </select>
                    <button class="{{ $button }} md:col-span-4">Aggiungi indirizzo</button>
                </form>
            @endcan

            @forelse ($addresses as $address)
                <div class="mb-2 flex justify-between rounded-xl bg-ink-50 px-4 py-3 text-sm">
                    <span class="font-mono">{{ $address->address }} · {{ $address->subnet->cidr }}</span>
                    <span>{{ $address->type }} · {{ $address->status }}</span>
                    @if ($address->status === 'free')
                        @can('ip_inventory.edit')
                            <form method="POST" action="{{ route('ip-inventory.addresses.destroy', $address) }}" onsubmit="return confirm('Eliminare l\'indirizzo?')">@csrf @method('DELETE')<button title="Elimina" aria-label="Elimina" class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-critical-500 text-white"><x-icon name="x" class="h-4 w-4" /></button></form>
                        @endcan
                    @endif
                    @can('ipam.assign')
                        @if ($address->status === 'free')
                            <form method="POST" action="{{ route('ip-inventory.addresses.assign', $address) }}" class="flex gap-2">@csrf<select name="site_assignment_id" required class="{{ $control }}"><option value="">Servizio</option>@foreach ($assignableServices as $service)<option value="{{ $service->id }}">#{{ $service->id }} {{ $service->label }} — {{ $service->site->name }}</option>@endforeach</select><input type="hidden" name="connection_type" value="static_ip"><button class="{{ $button }}">Assegna</button></form>
                        @elseif ($address->activeAssignment)
                            <form method="POST" action="{{ route('ip-inventory.assignments.release', $address->activeAssignment) }}">@csrf<button class="{{ $button }}">Rilascia</button></form>
                        @endif
                    @endcan
                </div>
            @empty
                <p class="text-sm text-ink-400">Nessun indirizzo registrato.</p>
            @endforelse

            @if ($addresses->hasPages())
                <div class="mt-4">{{ $addresses->links() }}</div>
            @endif
        </section>
    </div>
@endsection
