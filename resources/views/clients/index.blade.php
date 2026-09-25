@extends('layouts.app')

@section('title', 'Clienti')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="clients-table"]', 'title' => 'Anagrafica clienti', 'text' => 'L\'elenco di tutti i clienti, con il numero di sedi collegate. Clicca su una riga per aprire la scheda completa.'],
            ['selector' => '[data-tour="clients-new-button"]', 'title' => 'Creare un nuovo cliente', 'text' => 'Apre il form di creazione: anagrafica. Una volta salvato, dalla scheda cliente puoi aggiungere sedi, ordini di lavoro, diagnostica di rete.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    {{-- Header pagina --}}
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold tracking-tight text-ink-900">Anagrafica clienti</h2>
            <p class="mt-1 text-sm text-ink-500">
                @if ($search !== '')
                    {{ $customers->total() }} risultati per “{{ $search }}”
                    · <a href="{{ route('clients.index') }}" class="font-medium text-brand-600 hover:underline">Azzera ricerca</a>
                @else
                    {{ $customers->total() }} clienti totali · anagrafica centralizzata
                @endif
            </p>
        </div>

        @can('clients.create')
            <a
                data-tour="clients-new-button"
                href="{{ route('clients.create') }}"
                class="inline-flex items-center gap-2 self-start rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500 active:scale-[0.98]"
            >
                <x-icon name="plus" class="h-4 w-4" />
                Nuovo cliente
            </a>
        @endcan
    </div>

    {{-- Card tabella con reveal animato all'ingresso (Alpine x-transition) --}}
    <div
        data-tour="clients-table"
        x-data="{ ready: false }"
        x-init="$nextTick(() => ready = true)"
        class="overflow-hidden rounded-2xl border border-ink-100 bg-white/70 shadow-sm shadow-ink-900/5 backdrop-blur-sm"
    >
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1000px] text-left text-sm">
                <thead>
                    <tr class="border-b border-ink-100 bg-ink-50/60 text-xs font-semibold uppercase tracking-wide text-ink-500">
                        <th class="w-8 px-4 py-3"></th>
                        <th class="px-4 py-3">Cliente</th>
                        <th class="px-4 py-3">Contatti</th>
                        <th class="px-4 py-3">Sede principale</th>
                        <th class="px-4 py-3">Servizio / IP</th>
                        <th class="px-4 py-3">Danea</th>
                        <th class="px-4 py-3">Stato</th>
                        <th class="px-4 py-3 text-right">Azioni</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($customers as $i => $customer)
                        <tr
                            x-data="{ open: false }"
                            x-show="ready"
                            x-transition:enter="transition ease-spring duration-300"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            style="transition-delay: {{ $i * 40 }}ms"
                            class="group align-top hover:bg-ink-50/60"
                        >
                            <td class="px-4 py-3.5">
                                @if ($customer->sites_count > 0)
                                    <button
                                        @click="open = !open"
                                        type="button"
                                        class="flex h-6 w-6 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
                                    >
                                        <x-icon
                                            name="chevron-down"
                                            class="h-4 w-4 transition-transform duration-200 ease-spring"
                                            x-bind:class="{ 'rotate-180': open }"
                                        />
                                    </button>
                                @endif
                            </td>

                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-600 text-xs font-semibold text-white shadow-md shadow-brand-500/20">
                                        {{ strtoupper(substr($customer->name, 0, 2)) }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <a href="{{ route('clients.show', $customer) }}" class="truncate font-medium text-ink-900 hover:text-brand-600 hover:underline">{{ $customer->name }}</a>
                                            @if ($customer->has_connectivity_services)
                                                <span
                                                    data-wifire-connectivity-indicator="{{ $customer->id }}"
                                                    role="img"
                                                    aria-label="Connettività WiFire attiva"
                                                    title="Connettività WiFire attiva"
                                                    class="h-2.5 w-2.5 shrink-0 rounded-full bg-success-500 shadow-[0_0_0_4px_rgb(16_185_129_/_0.14)]"
                                                ></span>
                                            @endif
                                        </div>
                                        <p class="truncate text-xs text-ink-500">{{ $customer->vat_number ?? '-' }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-4 py-3.5">
                                <p class="truncate text-ink-700">{{ $customer->email ?? '-' }}</p>
                                <p class="truncate text-xs text-ink-500">{{ $customer->phone ?? '-' }}</p>
                            </td>

                            @php
                                $primarySite = $customer->listPrimarySite();
                                $activeService = $customer->listActiveService();
                                $sync = $customer->daneaSyncSummary();
                            @endphp
                            <td class="px-4 py-3.5">
                                @if ($primarySite)
                                    <p class="max-w-[16rem] truncate text-ink-700">{{ $primarySite->fullAddress() ?? $primarySite->name }}</p>
                                    <p class="text-xs text-ink-500">
                                        @if ($primarySite->lat !== null && $primarySite->lng !== null)
                                            {{ number_format((float) $primarySite->lat, 5) }}, {{ number_format((float) $primarySite->lng, 5) }}
                                        @else
                                            <span class="text-warning-700">senza coordinate</span>
                                        @endif
                                        · {{ $customer->sites_count }} {{ $customer->sites_count === 1 ? 'sede' : 'sedi' }}
                                    </p>
                                @else
                                    <span class="text-ink-400">-</span>
                                @endif
                            </td>

                            <td class="px-4 py-3.5">
                                @if ($activeService)
                                    <p class="text-ink-700">{{ $activeService->servicePlan?->name ?? $activeService->label }}</p>
                                    <p class="font-mono text-xs text-ink-500">{{ $activeService->ipAssignment?->ipAddress?->address ?? $activeService->ipAssignment?->pppoe_username ?? 'IP non assegnato' }}</p>
                                @else
                                    <span class="wf-badge bg-ink-100 text-ink-500">Nessun servizio attivo</span>
                                @endif
                            </td>

                            <td class="px-4 py-3.5">
                                <p class="text-ink-700">{{ $customer->danea_code ?? '-' }}</p>
                                <span class="wf-badge {{ $sync['class'] }}" @if ($sync['at']) title="{{ $sync['at']->format('d/m/Y H:i') }}" @endif>{{ $sync['label'] }}</span>
                            </td>

                            <td class="px-4 py-3.5">
                                @php
                                    $statusStyles = [
                                        'active' => 'bg-success-50 text-success-700',
                                        'suspended' => 'bg-warning-50 text-warning-700',
                                        'archived' => 'bg-ink-100 text-ink-500',
                                    ];
                                    $statusLabels = [
                                        'active' => 'Attivo',
                                        'suspended' => 'Sospeso',
                                        'archived' => 'Archiviato',
                                    ];
                                @endphp
                                <span class="wf-badge {{ $statusStyles[$customer->status] ?? 'bg-ink-100 text-ink-500' }}">
                                    {{ $statusLabels[$customer->status] ?? $customer->status }}
                                </span>
                            </td>

                            <td class="px-4 py-3.5 text-right">
                                <div x-data="{ menuOpen: false }" class="relative inline-block text-left">
                                    <button
                                        @click="menuOpen = !menuOpen"
                                        type="button"
                                        class="flex h-8 w-8 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
                                    >
                                        <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5">
                                            <path d="M12 6.5a1 1 0 100-2 1 1 0 000 2zM12 13a1 1 0 100-2 1 1 0 000 2zM12 19.5a1 1 0 100-2 1 1 0 000 2z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                                        </svg>
                                    </button>

                                    <div
                                        x-show="menuOpen"
                                        x-cloak
                                        @click.outside="menuOpen = false"
                                        x-transition:enter="transition ease-spring duration-200"
                                        x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                        x-transition:leave="transition ease-in duration-100"
                                        x-transition:leave-start="opacity-100 scale-100"
                                        x-transition:leave-end="opacity-0 scale-95"
                                        class="absolute right-0 z-20 mt-1 w-40 origin-top-right rounded-xl border border-ink-100 bg-white p-1.5 text-left shadow-xl shadow-ink-900/10"
                                    >
                                        <a href="{{ route('clients.show', $customer) }}" class="block rounded-lg px-3 py-1.5 text-sm text-ink-600 transition hover:bg-ink-50">Visualizza</a>
                                        @if ($primarySite)
                                            @can('services.view')
                                                <a href="{{ route('customer-services.index', [$customer, $primarySite]) }}" class="block rounded-lg px-3 py-1.5 text-sm text-ink-600 transition hover:bg-ink-50">Servizi</a>
                                            @endcan
                                            @can('work_orders.assign')
                                                <a href="{{ route('work-orders.index', ['site_id' => $primarySite->id]) }}" class="block rounded-lg px-3 py-1.5 text-sm text-ink-600 transition hover:bg-ink-50">Crea workorder</a>
                                            @endcan
                                        @endif
                                        @can('map.view')
                                            <a href="{{ route('map') }}" class="block rounded-lg px-3 py-1.5 text-sm text-ink-600 transition hover:bg-ink-50">Mappa</a>
                                        @endcan
                                        @can('clients.edit')
                                            <a href="{{ route('clients.edit', $customer) }}" class="block rounded-lg px-3 py-1.5 text-sm text-ink-600 transition hover:bg-ink-50">Modifica</a>
                                            <a href="#" class="block rounded-lg px-3 py-1.5 text-sm text-critical-600 transition hover:bg-critical-50">Elimina</a>
                                        @endcan
                                    </div>
                                </div>
                            </td>
                        </tr>

                        {{-- Riga espandibile: elenco sedi collegate (dimostra la gerarchia parent_id) --}}
                        @if ($customer->sites_count > 0)
                            <tr x-show="open" x-cloak>
                                <td colspan="8" class="p-0">
                                    <div
                                        x-show="open"
                                        x-transition:enter="transition ease-spring duration-250"
                                        x-transition:enter-start="opacity-0 -translate-y-2"
                                        x-transition:enter-end="opacity-100 translate-y-0"
                                        x-transition:leave="transition ease-in duration-150"
                                        x-transition:leave-start="opacity-100"
                                        x-transition:leave-end="opacity-0"
                                        class="bg-ink-50/70 px-4 py-3 pl-14"
                                    >
                                        <ul class="space-y-2">
                                            @foreach ($customer->sites as $site)
                                                @php
                                                    $siteStatusStyles = [
                                                        'active' => 'bg-success-50 text-success-700',
                                                        'pending' => 'bg-ink-100 text-ink-500',
                                                        'validating' => 'bg-info-50 text-info-700',
                                                        'provisioning' => 'bg-warning-50 text-warning-700',
                                                        'suspended' => 'bg-critical-50 text-critical-700',
                                                        'released' => 'bg-ink-100 text-ink-500',
                                                        'error' => 'bg-critical-50 text-critical-700',
                                                    ];
                                                @endphp
                                                <li class="flex flex-wrap items-center gap-3 rounded-xl bg-white px-3 py-2 shadow-sm shadow-ink-900/5">
                                                    <x-icon name="map-pin" class="h-4 w-4 shrink-0 text-brand-500" />
                                                    <span class="font-medium text-ink-800">{{ $site->name }}</span>
                                                    <span class="wf-badge {{ $site->site_type === 'legal' ? 'bg-violet-50 text-violet-700' : 'bg-info-50 text-info-700' }}">
                                                        {{ $site->site_type === 'legal' ? 'Legale' : 'Operativa' }}
                                                    </span>
                                                    <span class="text-xs text-ink-500">
                                                        {{ collect([$site->address, $site->city, $site->province])->filter()->implode(', ') ?: '-' }}
                                                    </span>
                                                    @if ($site->bandwidth_down_mbps)
                                                        <span class="text-xs text-ink-400">{{ $site->bandwidth_down_mbps }}/{{ $site->bandwidth_up_mbps }} Mbps</span>
                                                    @endif
                                                    <span class="ml-auto shrink-0 wf-badge {{ $siteStatusStyles[$site->status] ?? 'bg-ink-100 text-ink-500' }}">
                                                        {{ ucfirst($site->status) }}
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-10 text-center text-sm text-ink-400">
                                @if ($search !== '')
                                    Nessun cliente o sede corrisponde a “{{ $search }}”.
                                @else
                                    Nessun cliente presente.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="border-t border-ink-100 px-4 py-3">
                {{ $customers->links() }}
            </div>
        @endif
    </div>

@endsection
