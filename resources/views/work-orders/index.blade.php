@extends('layouts.app')

@section('title', 'Workorders')

@section('content')
    @php
        $statusMeta = [
            'scheduled' => ['label' => 'Pianificato', 'class' => 'bg-info-50 text-info-700', 'dot' => 'bg-info-500'],
            'in_progress' => ['label' => 'In corso', 'class' => 'bg-warning-50 text-warning-700', 'dot' => 'bg-warning-500'],
            'completed' => ['label' => 'Completato', 'class' => 'bg-success-50 text-success-700', 'dot' => 'bg-success-500'],
            'cancelled' => ['label' => 'Annullato', 'class' => 'bg-ink-100 text-ink-500', 'dot' => 'bg-ink-400'],
        ];
        $priorityMeta = [
            'urgent' => ['label' => 'Urgente', 'class' => 'bg-critical-100 text-critical-700'],
            'high' => ['label' => 'Alta', 'class' => 'bg-warning-100 text-warning-700'],
            'medium' => ['label' => 'Media', 'class' => 'bg-ink-100 text-ink-500'],
            'low' => ['label' => 'Bassa', 'class' => 'bg-ink-50 text-ink-400'],
        ];

        $workOrdersById = $workOrders->getCollection()->keyBy('id')->map(fn ($wo) => [
            'id' => $wo->id,
            'customer_site_id' => $wo->customer_site_id,
            'title' => $wo->title,
            'description' => $wo->description,
            'scheduled_start' => $wo->scheduled_start->format('Y-m-d\TH:i'),
            'scheduled_end' => $wo->scheduled_end->format('Y-m-d\TH:i'),
            'priority' => $wo->priority,
            'technician_id' => $wo->technician_id,
        ]);
    @endphp

    @if ($errors->any() || request()->filled('site_id'))
        <div x-data x-init="$nextTick(() => $dispatch('open-modal', 'new-work-order'))"></div>
    @endif

    @php
        $tourSteps = [
            ['selector' => '[data-tour="workorders-list"]', 'title' => 'Elenco interventi', 'text' => 'Un ordine di lavoro per riga, con cliente/sede, servizi collegati, tecnico assegnato e stato - le azioni sulla destra dipendono da cosa puoi fare tu.'],
            ['selector' => '[data-tour="workorders-filters"]', 'title' => 'Cercare e filtrare', 'text' => 'Cerca per titolo, cliente, sede o tecnico, oppure filtra per stato.'],
            ['selector' => '[data-tour="workorders-calendar-link"]', 'title' => 'Vista calendario', 'text' => 'Stessi interventi, in vista calendario mensile/settimanale - pagina separata per non appesantire l\'elenco.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div
        x-data="workOrdersList({
            workOrdersById: @js($workOrdersById),
            canAssign: @js($canAssign),
        })"
    >
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-600">Assistenza</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Ordini di lavoro</h1>
                <p class="mt-1 text-sm text-ink-500">{{ $workOrders->total() }} interventi visibili a te.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    data-tour="workorders-calendar-link"
                    href="{{ route('work-orders.calendar') }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50"
                >
                    <x-icon name="signal" class="h-4 w-4" />
                    Vedi calendario
                </a>
                @if ($canAssign)
                    <button
                        @click="$dispatch('open-modal', 'new-work-order')"
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-500"
                    >
                        <x-icon name="plus" class="h-4 w-4" />
                        Nuovo workorder
                    </button>
                @endif
            </div>
        </div>

        <div data-tour="workorders-filters" class="mb-4 flex flex-col gap-2 sm:flex-row">
            <label class="relative min-w-0 flex-1">
                <span class="sr-only">Cerca ordine di lavoro</span>
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                <input
                    type="search" x-model="search"
                    placeholder="Cerca per titolo, cliente, sede o tecnico"
                    class="w-full rounded-xl border border-ink-200 bg-white py-2.5 pl-9 pr-3 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </label>
            <select x-model="statusFilter" class="rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm font-medium text-ink-700 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100 sm:w-48">
                <option value="">Tutti gli stati</option>
                @foreach ($statusMeta as $value => $meta)
                    <option value="{{ $value }}">{{ $meta['label'] }}</option>
                @endforeach
            </select>
        </div>

        <div data-tour="workorders-list" class="space-y-3">
            @forelse ($workOrders as $workOrder)
                @php
                    $isOverdue = in_array($workOrder->status, ['scheduled', 'in_progress'], true)
                        && $workOrder->scheduled_end->isPast();
                    $services = $workOrder->site?->assignments ?? collect();
                @endphp
                <article
                    x-show="matches(@js($workOrder->status), @js(mb_strtolower($workOrder->title.' '.($workOrder->site?->customer?->name ?? '').' '.($workOrder->site?->name ?? '').' '.($workOrder->technicianDisplayName() ?? ''))))"
                    @class([
                        'rounded-2xl border bg-white p-4 shadow-sm shadow-ink-900/5 sm:p-5',
                        'border-critical-200 ring-1 ring-critical-100' => $isOverdue,
                        'border-ink-100' => ! $isOverdue,
                    ])
                >
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('work-orders.show', $workOrder) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline">{{ $workOrder->code }}</a>
                                <h3 class="text-sm font-semibold text-ink-900">{{ $workOrder->title }}</h3>
                                @if ($workOrder->priority !== 'medium')
                                    <span class="wf-badge {{ $priorityMeta[$workOrder->priority]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                        {{ $priorityMeta[$workOrder->priority]['label'] ?? ucfirst($workOrder->priority) }}
                                    </span>
                                @endif
                                @if ($isOverdue)
                                    <span class="wf-badge bg-critical-50 text-critical-700">
                                        <x-icon name="bolt" class="h-3 w-3" />
                                        In ritardo
                                    </span>
                                @endif
                            </div>
                            <p class="mt-1 text-xs text-ink-500">
                                {{ $workOrder->site?->customer?->name ?? 'Cliente non disponibile' }} · {{ $workOrder->site?->name ?? 'Sede non disponibile' }}
                            </p>

                            @if ($services->isNotEmpty())
                                <div class="mt-2.5 flex flex-wrap gap-1.5">
                                    @foreach ($services->take(5) as $service)
                                        <span class="wf-badge bg-ink-100 text-ink-600">
                                            {{ $service->label ?? $service->service_type }}
                                        </span>
                                    @endforeach
                                    @if ($services->count() > 5)
                                        <span class="wf-badge bg-ink-50 text-ink-400">+{{ $services->count() - 5 }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <span class="wf-badge shrink-0 {{ $statusMeta[$workOrder->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $statusMeta[$workOrder->status]['dot'] ?? 'bg-ink-400' }}"></span>
                            {{ $statusMeta[$workOrder->status]['label'] ?? ucfirst($workOrder->status) }}
                        </span>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-ink-100 pt-3">
                        <div class="flex flex-wrap items-center gap-4 text-xs text-ink-500">
                            <span class="inline-flex items-center gap-1.5">
                                <x-icon name="users" class="h-3.5 w-3.5" />
                                {{ $workOrder->technicianDisplayName() ?? 'Da assegnare' }}
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <x-icon name="signal" class="h-3.5 w-3.5" />
                                {{ $workOrder->scheduled_start->translatedFormat('d M, H:i') }}
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @can('intervention_reports.create')
                                <a
                                    href="{{ route('intervention-reports.create', $workOrder) }}"
                                    class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                >
                                    {{ $workOrder->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}
                                </a>
                            @endcan

                            @if ($canMoveStatus && in_array($workOrder->status, ['scheduled', 'in_progress'], true))
                                <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $workOrder->status === 'scheduled' ? 'in_progress' : 'scheduled' }}">
                                    <button type="submit" class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-xs font-medium text-ink-600 transition hover:bg-ink-50">
                                        {{ $workOrder->status === 'scheduled' ? 'Segna in corso' : 'Rimetti in pianificazione' }}
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="cancelled">
                                    <button type="submit" class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-xs font-medium text-ink-500 transition hover:bg-ink-50">
                                        Annulla
                                    </button>
                                </form>
                            @endif

                            @if ($canComplete && $workOrder->status === 'in_progress')
                                <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="completed">
                                    <button type="submit" class="rounded-lg border border-success-200 bg-success-50 px-2.5 py-1.5 text-xs font-semibold text-success-700 transition hover:bg-success-100">
                                        Segna completato
                                    </button>
                                </form>
                            @endif

                            @if ($canAssign)
                                <button
                                    type="button"
                                    @click="openEdit({{ $workOrder->id }})"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-2.5 py-1.5 text-xs font-semibold text-white shadow-sm shadow-brand-500/25 transition hover:bg-brand-500"
                                >
                                    <x-icon name="cog" class="h-3.5 w-3.5" />
                                    Assegna / Modifica
                                </button>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">
                    Nessun ordine di lavoro visibile a te al momento.
                </div>
            @endforelse
        </div>

        @if ($workOrders->hasPages())
            <div class="mt-6">
                {{ $workOrders->links() }}
            </div>
        @endif

        @if ($canAssign)
            <x-modal name="new-work-order" max-width="2xl">
                <form method="POST" action="{{ route('work-orders.store') }}">
                    @csrf
                    <div class="flex items-start justify-between gap-4 border-b border-ink-100 px-6 py-5">
                        <div>
                            <h2 class="text-lg font-semibold text-ink-900">Nuovo ordine di lavoro</h2>
                            <p class="mt-1 text-sm text-ink-500">Il workorder sarà aggiunto subito all'elenco e al calendario.</p>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">
                        @if ($errors->any())
                            <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                                <p class="font-semibold">Correggi i campi indicati:</p>
                                <ul class="mt-1 list-disc pl-5">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label for="customer_site_id" class="mb-1.5 block text-sm font-medium text-ink-700">Cliente e sede</label>
                                <select id="customer_site_id" name="customer_site_id" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    <option value="">Seleziona una sede</option>
                                    @foreach ($customerSites as $site)
                                        <option value="{{ $site->id }}" @selected((string) old('customer_site_id', request('site_id')) === (string) $site->id)>
                                            {{ $site->customer?->name }} · {{ $site->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label for="title" class="mb-1.5 block text-sm font-medium text-ink-700">Titolo</label>
                                <input id="title" type="text" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="Es. Installazione FTTH" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label for="scheduled_start" class="mb-1.5 block text-sm font-medium text-ink-700">Inizio</label>
                                <input id="scheduled_start" type="datetime-local" name="scheduled_start" value="{{ old('scheduled_start', now()->addHour()->startOfHour()->format('Y-m-d\TH:i')) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label for="scheduled_end" class="mb-1.5 block text-sm font-medium text-ink-700">Fine</label>
                                <input id="scheduled_end" type="datetime-local" name="scheduled_end" value="{{ old('scheduled_end', now()->addHours(2)->startOfHour()->format('Y-m-d\TH:i')) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label for="technician_id" class="mb-1.5 block text-sm font-medium text-ink-700">Tecnico</label>
                                <select id="technician_id" name="technician_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    <option value="">Da assegnare</option>
                                    @foreach ($assignableUsers as $assignable)
                                        <option value="{{ $assignable->id }}" @selected((string) old('technician_id') === (string) $assignable->id)>{{ $assignable->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="priority" class="mb-1.5 block text-sm font-medium text-ink-700">Priorità</label>
                                <select id="priority" name="priority" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    <option value="low" @selected(old('priority') === 'low')>Bassa</option>
                                    <option value="medium" @selected(old('priority', 'medium') === 'medium')>Media</option>
                                    <option value="high" @selected(old('priority') === 'high')>Alta</option>
                                    <option value="urgent" @selected(old('priority') === 'urgent')>Urgente</option>
                                </select>
                            </div>

                            <input type="hidden" name="status" value="scheduled">

                            <div class="md:col-span-2">
                                <label for="description" class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione</label>
                                <textarea id="description" name="description" rows="3" maxlength="5000" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100" placeholder="Note operative per il tecnico">{{ old('description') }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 border-t border-ink-100 bg-ink-50/70 px-6 py-4">
                        <button @click="$dispatch('close-modal', 'new-work-order')" type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-ink-600 transition hover:bg-white">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-500">Crea workorder</button>
                    </div>
                </form>
            </x-modal>

            {{-- Un solo modale di modifica condiviso da tutte le righe (non uno
                 per ordine: con decine di workorder visibili sarebbe HTML
                 sprecato) - "editing" viene popolato da openEdit() leggendo
                 workOrdersById, passato una volta sola in x-data. --}}
            <x-modal name="edit-work-order" max-width="2xl">
                <form method="POST" :action="'{{ url('/work-orders') }}/' + editing.id">
                    @csrf
                    @method('PATCH')
                    <div class="flex items-start justify-between gap-4 border-b border-ink-100 px-6 py-5">
                        <div>
                            <h2 class="text-lg font-semibold text-ink-900">Assegna / Modifica ordine</h2>
                            <p class="mt-1 text-sm text-ink-500" x-text="editing.title"></p>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">
                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Cliente e sede</label>
                                <select name="customer_site_id" required x-model="editing.customer_site_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    @foreach ($customerSites as $site)
                                        <option value="{{ $site->id }}">{{ $site->customer?->name }} · {{ $site->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Titolo</label>
                                <input type="text" name="title" required maxlength="255" x-model="editing.title" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Inizio</label>
                                <input type="datetime-local" name="scheduled_start" required x-model="editing.scheduled_start" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Fine</label>
                                <input type="datetime-local" name="scheduled_end" required x-model="editing.scheduled_end" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Tecnico</label>
                                <select name="technician_id" x-model="editing.technician_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    <option value="">Da assegnare</option>
                                    @foreach ($assignableUsers as $assignable)
                                        <option value="{{ $assignable->id }}">{{ $assignable->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Priorità</label>
                                <select name="priority" required x-model="editing.priority" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100">
                                    <option value="low">Bassa</option>
                                    <option value="medium">Media</option>
                                    <option value="high">Alta</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione</label>
                                <textarea name="description" rows="3" maxlength="5000" x-model="editing.description" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 border-t border-ink-100 bg-ink-50/70 px-6 py-4">
                        <button @click="$dispatch('close-modal', 'edit-work-order')" type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-ink-600 transition hover:bg-white">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-500">Salva</button>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('workOrdersList', ({ workOrdersById, canAssign }) => ({
                search: '',
                statusFilter: '',
                workOrdersById,
                canAssign,
                editing: {},

                matches(status, searchText) {
                    const term = this.search.trim().toLocaleLowerCase('it');
                    return (this.statusFilter === '' || this.statusFilter === status)
                        && (term === '' || searchText.includes(term));
                },

                openEdit(id) {
                    this.editing = { ...this.workOrdersById[id] };
                    this.$dispatch('open-modal', 'edit-work-order');
                },
            }));
        });
    </script>
@endsection
