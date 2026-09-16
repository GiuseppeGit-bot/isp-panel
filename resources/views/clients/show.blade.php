@extends('layouts.app')

@section('title', $customer->name)

@php
    // Stili condivisi per la state machine di provisioning (sedi e servizi) -
    // stesso vocabolario di 4 colori di stato usato in tutta l'app (vedi
    // resources/css/app.css), non più un colore diverso per ogni stato:
    // "sospeso" ed "errore" sono entrambi critical (si distinguono per
    // etichetta, non serviva un quinto colore solo per loro).
    $statusMeta = [
        'pending' => ['label' => 'In attesa', 'class' => 'bg-ink-100 text-ink-600'],
        'validating' => ['label' => 'Validazione', 'class' => 'bg-info-50 text-info-700'],
        'provisioning' => ['label' => 'Provisioning', 'class' => 'bg-warning-50 text-warning-700'],
        'active' => ['label' => 'Attivo', 'class' => 'bg-success-50 text-success-700'],
        'suspended' => ['label' => 'Sospeso', 'class' => 'bg-critical-50 text-critical-700'],
        'released' => ['label' => 'Rilasciato', 'class' => 'bg-ink-100 text-ink-500'],
        'error' => ['label' => 'Errore', 'class' => 'bg-critical-50 text-critical-700'],
    ];

    $workOrderMeta = [
        'scheduled' => ['label' => 'Pianificato', 'class' => 'bg-info-50 text-info-700'],
        'in_progress' => ['label' => 'In corso', 'class' => 'bg-warning-50 text-warning-700'],
        'completed' => ['label' => 'Completato', 'class' => 'bg-success-50 text-success-700'],
        'cancelled' => ['label' => 'Annullato', 'class' => 'bg-ink-100 text-ink-500'],
    ];

    $allWorkOrders = $customer->sites->flatMap->workOrders->sortByDesc('scheduled_start');
    $allIpAssignments = $customer->sites->flatMap->ipAssignments;
    $allAssetAssignments = $customer->sites->flatMap->activeAssetAssignments;

    $connectionTypeLabels = [
        'static_ip' => 'IP Statico',
        'pppoe' => 'PPPoE',
        'dhcp' => 'DHCP',
    ];

    $categoryLabels = [
        'router' => 'Router',
        'ont' => 'ONT',
        'antenna' => 'Antenna',
        'switch' => 'Switch',
        'access_point' => 'Access Point',
        'modem' => 'Modem',
    ];
@endphp

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="client-header"]', 'title' => 'Scheda cliente', 'text' => 'Anagrafica, contatti e numero di sedi. Da qui apri anche la Diagnostica Rete e la modifica dei dati, se hai i permessi.'],
            ['selector' => '[data-tour="client-tabs"]', 'title' => 'Le sezioni del cliente', 'text' => 'Raggruppate in 3 aree: Anagrafica & sedi, Assistenza (ordini di lavoro, agenti, apparati), Audit & Sicurezza. Quest\'ultima è visibile solo con un permesso specifico.'],
            ['selector' => '[data-tour="client-sites"]', 'title' => 'Sedi e servizi', 'text' => 'Ogni sede del cliente, con i servizi attivi e il loro stato. Da qui, se hai i permessi, configuri anche Zabbix/RADIUS per ogni sede.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    {{-- Breadcrumb / back --}}
    <a href="{{ route('clients.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna all'elenco clienti
    </a>

    @if (session('agent_token'))
        <div class="mb-6 rounded-2xl border border-warning-600/20 bg-warning-50 p-5 text-sm text-warning-700">
            <p class="font-semibold">Token agente per {{ session('agent_machine_id') }}</p>
            <p class="mt-1 text-xs">Copialo ora: per sicurezza non sarà più mostrato.</p>
            <code class="mt-3 block select-all break-all rounded-xl bg-white px-4 py-3 font-mono text-xs text-ink-800">{{ session('agent_token') }}</code>
        </div>
    @endif

    {{-- Header cliente --}}
    <div data-tour="client-header" class="mb-6 flex flex-col gap-6 rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-400 to-brand-600 text-lg font-semibold text-white shadow-lg shadow-brand-500/25">
                {{ strtoupper(substr($customer->name, 0, 2)) }}
            </span>
            <div>
                <h2 class="text-xl font-semibold tracking-tight text-ink-900">{{ $customer->name }}</h2>
                <p class="mt-0.5 text-sm text-ink-500">
                    {{ $customer->vat_number ?? '-' }} · Cod. Danea {{ $customer->danea_code ?? '-' }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4 text-sm text-ink-600 sm:gap-6">
            <div>
                <p class="text-xs uppercase tracking-wide text-ink-400">Email</p>
                <p class="font-medium">{{ $customer->email ?? '-' }}</p>
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-ink-400">Telefono</p>
                <p class="font-medium">{{ $customer->phone ?? '-' }}</p>
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-ink-400">Sedi</p>
                <p class="font-medium">{{ $customer->sites->count() }}</p>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            @can('view', $folderRoot)
                <a
                    href="{{ route('customer-folders.index', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="folder" class="h-4 w-4" />
                    Cartelle
                </a>
            @endcan
            @can('diagnostics.view')
                <a
                    href="{{ route('diagnostics.show', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3.5 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="signal" class="h-4 w-4" />
                    Diagnostica Rete
                </a>
            @endcan
            @can('clients.edit')
                <a
                    href="{{ route('clients.edit', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-3.5 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500"
                >
                    <x-icon name="cog" class="h-4 w-4" />
                    Modifica
                </a>
            @endcan
        </div>
    </div>

    {{-- Tabs (Alpine): 3 aree invece delle 6 di prima - ogni area raggruppa
         sezioni che si consultano insieme nella pratica (una sede e le sue
         credenziali di connessione; un intervento, l'agente installato e
         gli apparati sul campo), non solo "una tabella per ogni tabella
         che avevamo". Vedi sezione 9 della guida per il ragionamento. --}}
    <div x-data="{ tab: 'profile' }">
        <div data-tour="client-tabs" class="mb-5 flex gap-1 rounded-xl bg-ink-100/70 p-1 sm:inline-flex">
            <button
                @click="tab = 'profile'"
                type="button"
                class="relative rounded-lg px-4 py-2 text-sm font-medium transition-colors duration-200"
                :class="tab === 'profile' ? 'text-ink-900' : 'text-ink-500 hover:text-ink-700'"
            >
                <span x-show="tab === 'profile'" x-transition class="absolute inset-0 rounded-lg bg-white shadow-sm shadow-ink-900/10"></span>
                <span class="relative">Anagrafica & sedi</span>
            </button>
            <button
                @click="tab = 'assistance'"
                type="button"
                class="relative rounded-lg px-4 py-2 text-sm font-medium transition-colors duration-200"
                :class="tab === 'assistance' ? 'text-ink-900' : 'text-ink-500 hover:text-ink-700'"
            >
                <span x-show="tab === 'assistance'" x-transition class="absolute inset-0 rounded-lg bg-white shadow-sm shadow-ink-900/10"></span>
                <span class="relative">Assistenza
                    <span class="ml-1 rounded-full bg-brand-100 px-1.5 py-0.5 text-xs font-semibold text-brand-700">{{ $allWorkOrders->count() + $allAssetAssignments->count() }}</span>
                </span>
            </button>
            @canany(['monitoring_reports.view', 'alerts.view'])
                <button
                    @click="tab = 'audit'"
                    type="button"
                    class="relative rounded-lg px-4 py-2 text-sm font-medium transition-colors duration-200"
                    :class="tab === 'audit' ? 'text-ink-900' : 'text-ink-500 hover:text-ink-700'"
                >
                    <span x-show="tab === 'audit'" x-transition class="absolute inset-0 rounded-lg bg-white shadow-sm shadow-ink-900/10"></span>
                    <span class="relative">Monitoraggio & sicurezza
                        {{-- Conta solo gli alert Safety Scanner (l'unico tipo
                             ancora mostrato in questa scheda): gli altri
                             SystemAlert (Zabbix, macchina offline) restano
                             nel database ma non sono più visibili qui - Zabbix
                             resta il posto giusto per controllarli. --}}
                        <span class="ml-1 rounded-full bg-brand-100 px-1.5 py-0.5 text-xs font-semibold text-brand-700">{{ $customer->monitoringReports->count() + $customer->systemAlerts->where('status', 'open')->where('title', 'Minaccia rilevata (Safety Scanner)')->count() }}</span>
                    </span>
                </button>
            @endcanany
        </div>

        {{-- Tab "Anagrafica & sedi", sotto-sezione 1: Sedi e servizi --}}
        <div
            data-tour="client-sites"
            x-show="tab === 'profile'"
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="space-y-4"
        >
            <h3 class="text-sm font-semibold text-ink-900">Sedi e servizi</h3>
            @forelse ($customer->sites as $site)
                <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 bg-ink-50/50 px-5 py-3.5">
                        <div class="flex items-center gap-2.5">
                            <x-icon name="map-pin" class="h-4.5 w-4.5 text-brand-500" />
                            <span class="font-medium text-ink-900">{{ $site->name }}</span>
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">
                                {{ $site->site_type === 'legal' ? 'Sede legale' : 'Sede operativa' }}
                            </span>
                            <span class="text-xs text-ink-500">
                                {{ collect([$site->address, $site->city, $site->province])->filter()->implode(', ') ?: '-' }}
                            </span>
                        </div>
                        <div class="flex items-center gap-3">
                            @can('clients.edit')
                                {{-- Info secondaria (non uno stato): testo discreto, non una
                                     pillola colorata - la pillola resta riservata allo stato
                                     vero della sede, subito a destra. --}}
                                <span class="hidden items-center gap-1.5 text-xs text-ink-400 sm:inline-flex">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $site->hasNetworkDiagnostics() ? 'bg-success-600' : 'bg-ink-300' }}"></span>
                                    {{ $site->hasNetworkDiagnostics() ? 'Diagnostica attiva' : 'Diagnostica non configurata' }}
                                </span>
                                <button
                                    type="button"
                                    @click="$dispatch('open-modal', 'site-diagnostics-{{ $site->id }}')"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                >
                                    <x-icon name="signal" class="h-3.5 w-3.5" />
                                    Zabbix/RADIUS
                                </button>
                                <button
                                    type="button"
                                    @click="$dispatch('open-modal', 'site-ucm-{{ $site->id }}')"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                >
                                    <x-icon name="phone" class="h-3.5 w-3.5" />
                                    Centralino UCM
                                </button>
                                @if ($site->hasUcmIntegration())
                                    <a
                                        href="{{ route('clients.sites.ucm-extensions', [$customer, $site]) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                    >
                                        <x-icon name="link" class="h-3.5 w-3.5" />
                                        Interni → PC
                                    </a>
                                @endif
                            @endcan
                            <span class="wf-badge {{ $statusMeta[$site->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                {{ $statusMeta[$site->status]['label'] ?? ucfirst($site->status) }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2.5 px-5 py-4">
                        @forelse ($site->assignments as $assignment)
                            <div class="group inline-flex items-center gap-2 rounded-xl border border-ink-100 bg-ink-50/40 px-3 py-2 transition hover:border-ink-200 hover:bg-white hover:shadow-sm">
                                <span class="text-sm font-medium text-ink-800">{{ $assignment->label ?? $assignment->service_type }}</span>
                                <span class="wf-badge {{ $statusMeta[$assignment->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                    {{ $statusMeta[$assignment->status]['label'] ?? ucfirst($assignment->status) }}
                                </span>
                            </div>
                        @empty
                            <p class="text-sm text-ink-400">Nessun servizio assegnato a questa sede.</p>
                        @endforelse
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">
                    Nessuna sede registrata per questo cliente.
                </div>
            @endforelse
        </div>

        @can('clients.edit')
            @foreach ($customer->sites as $site)
                <x-modal name="site-diagnostics-{{ $site->id }}" max-width="lg">
                    <form method="POST" action="{{ route('clients.sites.diagnostics.update', [$customer, $site]) }}">
                        @csrf
                        @method('patch')

                        <div class="border-b border-ink-100 px-6 py-5">
                            <h3 class="text-base font-semibold text-ink-900">Diagnostica di rete: {{ $site->name }}</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Parametri Zabbix e RADIUS di questa sede, usati sia da "Diagnostica Rete" qui nel
                                gestionale sia dal bot Audit Centralizzato. Tutti facoltativi.
                            </p>
                        </div>

                        <div class="space-y-4 px-6 py-5">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">URL server Zabbix</label>
                                <input
                                    type="text" name="zabbix_url"
                                    value="{{ old('zabbix_url', $site->zabbix_url) }}"
                                    placeholder="https://zabbix.esempio.it/api_jsonrpc.php"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Gruppo host Zabbix</label>
                                <input
                                    type="text" name="zabbix_host_group"
                                    value="{{ old('zabbix_host_group', $site->zabbix_host_group) }}"
                                    placeholder="Es. rossi-sede-legale"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                                <p class="mt-1 text-xs text-ink-400">Il gruppo Zabbix con tutti i PC monitorati in questa sede.</p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Token API Zabbix</label>
                                <input
                                    type="password" name="zabbix_auth_token"
                                    {{-- Nessun old() qui di proposito: un campo sensibile come un
                                         token non va mai ripresentato in chiaro nell'HTML, nemmeno
                                         dopo un errore di validazione su un altro campo del form. --}}
                                    placeholder="{{ $site->zabbix_auth_token ? '••••••••••• (invariato se lasci vuoto)' : '' }}"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Username RADIUS</label>
                                <input
                                    type="text" name="radius_username"
                                    value="{{ old('radius_username', $site->radius_username) }}"
                                    placeholder="Es. cliente123-sede1@wifire"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                            <button
                                type="button"
                                @click="$dispatch('close-modal', 'site-diagnostics-{{ $site->id }}')"
                                class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                            >
                                Annulla
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500"
                            >
                                Salva
                            </button>
                        </div>
                    </form>
                </x-modal>

                <x-modal name="site-ucm-{{ $site->id }}" max-width="lg">
                    <form method="POST" action="{{ route('clients.sites.ucm.update', [$customer, $site]) }}">
                        @csrf
                        @method('patch')

                        <div class="border-b border-ink-100 px-6 py-5">
                            <h3 class="text-base font-semibold text-ink-900">Centralino UCM: {{ $site->name }}</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Centralino telefonico Grandstream UCM di questa sede: chiamate in entrata/uscita/perse
                                per interno nel report mensile. Tutti facoltativi - senza questi valori la sezione
                                "Telefonia" del report non compare.
                            </p>
                        </div>

                        <div class="space-y-4 px-6 py-5">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Indirizzo del centralino</label>
                                <input
                                    type="text" name="ucm_url"
                                    value="{{ old('ucm_url', $site->ucm_url) }}"
                                    placeholder="Es. 10.88.88.23 (solo IP/host, senza https:// né porta)"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Porta CDR API</label>
                                    <input
                                        type="number" name="ucm_port"
                                        value="{{ old('ucm_port', $site->ucm_port) }}"
                                        placeholder="8443"
                                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                    />
                                    <p class="mt-1 text-xs text-ink-400">Per le statistiche chiamate.</p>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Porta API generale</label>
                                    <input
                                        type="number" name="ucm_api_port"
                                        value="{{ old('ucm_api_port', $site->ucm_api_port) }}"
                                        placeholder="8089"
                                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                    />
                                    <p class="mt-1 text-xs text-ink-400">Per l'elenco interni (porta diversa dalla CDR).</p>
                                </div>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Utente API</label>
                                <input
                                    type="text" name="ucm_username"
                                    value="{{ old('ucm_username', $site->ucm_username) }}"
                                    placeholder="Da Value-added Features → API Configuration sul centralino"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Password API</label>
                                <input
                                    type="password" name="ucm_password"
                                    placeholder="{{ $site->ucm_password ? '••••••••••• (invariata se lasci vuoto)' : '' }}"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                            <button
                                type="button"
                                @click="$dispatch('close-modal', 'site-ucm-{{ $site->id }}')"
                                class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                            >
                                Annulla
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500"
                            >
                                Salva
                            </button>
                        </div>
                    </form>
                </x-modal>
            @endforeach
        @endcan

        @can('tickets.view')
            <div
                x-show="tab === 'assistance'"
                x-cloak
                class="rounded-2xl border border-brand-100 bg-brand-50/60 p-5 shadow-sm"
            >
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-brand-600 shadow-sm"><x-icon name="receipt" class="h-5 w-5" /></span>
                        <div><h3 class="text-sm font-semibold text-ink-900">Ticket assistenza</h3><p class="text-xs text-ink-500">Richieste, conversazioni e stato lavorazione collegati al cliente.</p></div>
                    </div>
                    <a href="{{ route('tickets.index', ['customer_id' => $customer->id]) }}" class="rounded-xl bg-brand-600 px-4 py-2 text-xs font-semibold text-white hover:bg-brand-500">Apri elenco ticket</a>
                </div>
            </div>
        @endcan

        {{-- Tab "Assistenza", sotto-sezione 1: Ordini di lavoro --}}
        <div
            x-show="tab === 'assistance'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5"
        >
            <div class="flex items-center justify-between border-b border-ink-100 px-5 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-ink-900">Interventi tecnici</h3>
                    <p class="text-xs text-ink-500">Storico e pianificazione per tutte le sedi del cliente</p>
                </div>
                <a href="{{ route('work-orders.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Vai al calendario tecnici →</a>
            </div>

            <ul class="divide-y divide-ink-100">
                @forelse ($allWorkOrders as $wo)
                    <li class="flex flex-wrap items-center gap-4 px-5 py-4">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                            <x-icon name="bolt" class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink-900">{{ $wo->title }}</p>
                            <p class="truncate text-xs text-ink-500">{{ $wo->site->name }} · {{ $wo->technician_name ?? 'Non assegnato' }}</p>
                        </div>
                        <span class="shrink-0 text-xs text-ink-500">
                            {{ $wo->scheduled_start->translatedFormat('d M, H:i') }}
                        </span>
                        <span class="shrink-0 wf-badge {{ $workOrderMeta[$wo->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                            {{ $workOrderMeta[$wo->status]['label'] ?? ucfirst($wo->status) }}
                        </span>
                        <a href="{{ route('intervention-reports.create', $wo) }}" class="shrink-0 text-xs font-medium text-brand-600 hover:underline">
                            {{ $wo->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-ink-400">Nessun ordine di lavoro per questo cliente.</li>
                @endforelse
            </ul>
        </div>

        {{-- Tab "Anagrafica & sedi", sotto-sezione 2: Credenziali PPPoE/IP -
             dati sensibili: non renderizzata nemmeno lato server per chi
             non ha il permesso clients_credentials.view (non basta
             nasconderla via CSS/Alpine, il markup non deve proprio
             arrivare al browser). --}}
        @can('clients_credentials.view')
        <div
            x-show="tab === 'profile'"
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-4 overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5"
        >
            <div class="border-b border-ink-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-ink-900">Connettività IP</h3>
                <p class="text-xs text-ink-500">Credenziali PPPoE e indirizzi IP statici assegnati alle sedi</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-ink-100 bg-ink-50/60 text-xs font-semibold uppercase tracking-wide text-ink-500">
                            <th class="px-5 py-3">Sede</th>
                            <th class="px-5 py-3">Tipo</th>
                            <th class="px-5 py-3">Indirizzo IP</th>
                            <th class="px-5 py-3">Utente PPPoE</th>
                            <th class="px-5 py-3">Password</th>
                            <th class="px-5 py-3">Stato</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($allIpAssignments as $ip)
                            <tr x-data="{ reveal: false }" class="hover:bg-ink-50/60">
                                <td class="px-5 py-3.5 font-medium text-ink-800">{{ $ip->site->name }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge bg-ink-100 text-ink-600">
                                        {{ $connectionTypeLabels[$ip->connection_type] ?? $ip->connection_type }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-700">
                                    {{ $ip->ipAddress->address ?? '-' }}
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-700">
                                    {{ $ip->pppoe_username ?? '-' }}
                                </td>
                                <td class="px-5 py-3.5">
                                    @if ($ip->pppoe_password)
                                        <div class="flex items-center gap-2 font-mono text-xs text-ink-700">
                                            <span x-show="!reveal">••••••••••</span>
                                            <span x-show="reveal" x-cloak>{{ $ip->pppoe_password }}</span>
                                            <button
                                                @click="reveal = !reveal"
                                                type="button"
                                                class="flex h-6 w-6 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
                                                title="Mostra/nascondi password"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4">
                                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.6"/>
                                                </svg>
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-ink-400">-</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge {{ $statusMeta[$ip->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $statusMeta[$ip->status]['dot'] ?? 'bg-ink-400' }}"></span>
                                        {{ $statusMeta[$ip->status]['label'] ?? ucfirst($ip->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">Nessuna connessione IP/PPPoE registrata per questo cliente.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endcan

        @canany(['monitoring_reports.view', 'alerts.view'])
        <div
            x-show="tab === 'audit'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="space-y-4"
        >
            @can('clients.view')
            @if ($customer->security_scan_enabled)
            @php($securityScanAlerts = $customer->systemAlerts->where('title', 'Minaccia rilevata (Safety Scanner)'))
            <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
                <div class="border-b border-ink-100 px-5 py-4">
                    <h3 class="text-sm font-semibold text-ink-900">Safety Scanner</h3>
                    <p class="text-xs text-ink-500">Un giorno al giorno, non un PC alla volta: la scansione gira una volta al giorno per tutti - "Tutto ok" quando nessun PC trova nulla, altrimenti solo i PC con qualcosa da segnalare. Per il resto (rete, apparati) si guarda Zabbix.</p>
                </div>
                {{-- Altezza fissa e scroll interno, come "Macchine
                     autorizzate": la prima visuale mostra circa 3 giorni,
                     poi si scorre dentro al riquadro per lo storico. --}}
                <div class="max-h-[11rem] overflow-y-auto">
                    {{-- Le minacce trovate restano qui sopra, con la possibilità di
                         creare un'attività - la sezione "Alert del cliente"
                         generica è stata tolta (Zabbix copre già gli altri
                         avvisi), ma questo alert specifico non viene da Zabbix. --}}
                    @can('alerts.view')
                        @foreach ($securityScanAlerts as $alert)
                            <div class="border-b border-critical-100 bg-critical-50/40 p-5">
                                <div class="flex flex-wrap items-center gap-3">
                                    <span class="wf-badge bg-critical-50 text-critical-700">Critico</span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-medium text-ink-900">{{ $alert->title }}</p>
                                        <p class="text-xs text-ink-500">{{ $alert->message }}</p>
                                    </div>
                                    <span class="text-xs text-ink-400">{{ $alert->detected_at?->translatedFormat('d M Y, H:i') }}</span>
                                </div>
                                @if ($alert->workOrder)
                                    <p class="mt-2 text-xs font-medium text-success-700">Trasformato nell'attività #{{ $alert->workOrder->id }}</p>
                                @elseif ($alert->status === 'open')
                                    @can('alerts.create_work_order')
                                        <details class="mt-3 rounded-xl bg-white p-3">
                                            <summary class="cursor-pointer text-xs font-semibold text-brand-700">Crea attività da questo alert</summary>
                                            <form method="POST" action="{{ route('system-alerts.work-order', $alert) }}" class="mt-3 grid gap-3 md:grid-cols-2" onsubmit="return confirm('Confermi la creazione dell’attività da questo alert?')">
                                                @csrf
                                                <select required name="customer_site_id" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                                                    <option value="">Scegli sede</option>
                                                    @foreach ($customer->sites as $site)<option value="{{ $site->id }}">{{ $site->name }}</option>@endforeach
                                                </select>
                                                <select name="technician_id" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                                                    <option value="">Tecnico da assegnare dopo</option>
                                                    @foreach ($assignableUsers as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach
                                                </select>
                                                <input required name="title" value="{{ $alert->title }}" class="rounded-xl border border-ink-200 px-3 py-2 text-sm md:col-span-2" />
                                                <textarea name="description" rows="2" class="rounded-xl border border-ink-200 px-3 py-2 text-sm md:col-span-2">{{ $alert->message }}</textarea>
                                                <button class="w-fit rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Conferma e crea attività</button>
                                            </form>
                                        </details>
                                    @endcan
                                @endif
                            </div>
                        @endforeach
                    @endcan
                    <div class="divide-y divide-ink-100">
                        @forelse ($securityScanDailySummary as $day)
                            <div class="px-5 py-3">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <span class="text-sm font-medium text-ink-900">{{ $day['date']->translatedFormat('l j F Y') }}</span>
                                    <div class="flex items-center gap-3">
                                        <span class="wf-badge {{ $day['all_clean'] ? 'bg-success-50 text-success-700' : 'bg-critical-50 text-critical-700' }}">
                                            {{ $day['all_clean'] ? 'Tutto ok' : 'Trovato' }}
                                        </span>
                                        <span class="text-xs text-ink-400">Scansione delle {{ $day['scanned_at']->translatedFormat('H:i') }}</span>
                                    </div>
                                </div>
                                @unless ($day['all_clean'])
                                    <ul class="mt-2 space-y-1.5">
                                        @foreach ($day['findings'] as $finding)
                                            <li class="flex flex-wrap items-center gap-2 rounded-xl bg-critical-50/40 px-3 py-2 text-xs">
                                                <span class="font-semibold text-ink-900">{{ $finding['hostname'] }}</span>
                                                <span class="text-ink-600">{{ $finding['message'] }}</span>
                                                <span class="wf-badge {{ $finding['resolved'] ? 'bg-success-50 text-success-700' : 'bg-critical-50 text-critical-700' }}">
                                                    {{ $finding['resolved'] ? 'Risolto' : 'Da risolvere' }}
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endunless
                            </div>
                        @empty
                            <p class="px-5 py-8 text-center text-sm text-ink-400">Nessuna scansione ricevuta ancora per questo cliente.</p>
                        @endforelse
                    </div>
                </div>
            </div>
            @endif
            @endcan

            @can('monitoring_reports.view')
            <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
                <div class="border-b border-ink-100 px-5 py-4">
                    <h3 class="text-sm font-semibold text-ink-900">Report mensili unificati</h3>
                    <p class="text-xs text-ink-500">Un solo documento per mese, modificabile prima dell'approvazione e dell'invio.</p>
                </div>

                {{-- Altezza fissa e scroll interno, stesso comportamento di
                     "Macchine autorizzate": il blocco dei report non deve
                     far scorrere tutta la pagina. --}}
                <div class="max-h-[50vh] overflow-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead><tr class="border-b border-ink-100 bg-ink-50/60 text-xs font-semibold uppercase tracking-wide text-ink-500"><th class="px-5 py-3">Periodo</th><th class="px-5 py-3">Stato</th><th class="px-5 py-3">Preparato</th><th class="px-5 py-3">Approvato</th><th class="px-5 py-3">Inviato</th><th class="px-5 py-3">Azioni</th></tr></thead>
                        <tbody class="divide-y divide-ink-100">
                            @forelse ($customer->monitoringReports as $report)
                                <tr class="hover:bg-ink-50/60">
                                    <td class="px-5 py-3.5 font-medium text-ink-800">{{ $report->period_start->translatedFormat('F Y') }}</td>
                                    <td class="px-5 py-3.5 text-ink-700">{{ match ($report->status) { 'draft' => 'Bozza', 'prepared' => 'Preparato', 'approved' => 'Approvato', 'sent' => 'Inviato', default => $report->status } }}</td>
                                    <td class="px-5 py-3.5 text-xs text-ink-500">{{ $report->prepared_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="px-5 py-3.5 text-xs text-ink-500">{{ $report->approved_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="px-5 py-3.5 text-xs text-ink-500">{{ $report->sent_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td class="px-5 py-3.5"><a href="{{ route('monitoring-reports.show', $report) }}" class="text-xs font-semibold text-brand-600 hover:underline">Apri</a></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">La prima raccolta dati creerà automaticamente la bozza del mese.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @endcan
        </div>
        @endcanany

        {{-- Le macchine sono parte del monitoraggio, non dell'assistenza operativa. --}}
        @can('monitoring_reports.view')
        <div x-show="tab === 'audit'" x-cloak class="mt-4 space-y-4">
            <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-ink-900">Macchine autorizzate</h3>
                        <p class="mt-1 text-xs text-ink-500">La licenza cliente è {{ $customer->hasActiveAgentLicense() ? 'attiva' : 'disattivata o scaduta' }}.</p>
                    </div>
                    @can('clients.edit')
                        @if ($customer->machines->isNotEmpty())
                            <form
                                method="POST"
                                action="{{ route('clients.machines.request-full-check-all', $customer) }}"
                                x-data="{ customPeriod: false }"
                                onsubmit="return confirm('Manda ora i dati per TUTTE le macchine di questo cliente ({{ $customer->machines->count() }})?')"
                                class="flex flex-wrap items-center gap-2"
                            >
                                @csrf
                                <label class="flex items-center gap-1.5 text-xs text-ink-600">
                                    <input type="checkbox" x-model="customPeriod" class="h-3.5 w-3.5 rounded border-ink-300 text-brand-600">
                                    Periodo specifico
                                </label>
                                <template x-if="customPeriod">
                                    <div class="flex items-center gap-1.5">
                                        <input type="date" name="period_from" class="rounded-lg border border-ink-200 px-2 py-1.5 text-xs">
                                        <span class="text-xs text-ink-400">→</span>
                                        <input type="date" name="period_to" class="rounded-lg border border-ink-200 px-2 py-1.5 text-xs">
                                    </div>
                                </template>
                                <button class="rounded-xl border border-brand-200 bg-brand-50 px-4 py-2 text-sm font-semibold text-brand-700 hover:bg-brand-100">Manda ora i dati di tutti</button>
                            </form>
                        @endif
                    @endcan
                </div>

                {{-- Altezza fissa e scroll interno invece di allungare tutta la
                     pagina - richiesto esplicitamente ("che non scorro la
                     pagina ma il blocco"), stesso pattern già usato per
                     "Safety Scanner per PC" più sotto in questa pagina. --}}
                <div class="mt-5 max-h-[50vh] space-y-3 overflow-y-auto pr-1">
                    @forelse ($customer->machines as $machine)
                        <div class="flex flex-col gap-3 rounded-xl border border-ink-100 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium text-ink-900">
                                    {{ $machine->hostname ?: $machine->machine_id }}
                                    @if ($machine->assigned_user)
                                        <span class="font-normal text-ink-500">· {{ $machine->assigned_user }}</span>
                                        @unless ($machine->assigned_user_is_manual)
                                            <span class="wf-badge bg-ink-100 text-ink-500 align-middle text-[10px]" title="Suggerito automaticamente dall'utente loggato sul PC - non ancora confermato a mano">suggerito</span>
                                        @endunless
                                    @endif
                                </p>
                                <p class="mt-1 text-xs text-ink-500">{{ $machine->platform }} · {{ $machine->status }} · ultimo contatto {{ $machine->last_seen_at?->diffForHumans() ?? 'mai' }} · {{ $machine->reports_count }} report</p>
                                @can('clients.edit')
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-xs font-medium text-brand-600">Modifica utente assegnato</summary>
                                        <form method="POST" action="{{ route('clients.machines.assigned-user', [$customer, $machine]) }}" class="mt-2 flex items-center gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <input type="text" name="assigned_user" value="{{ $machine->assigned_user }}" placeholder="Nome e cognome" class="rounded-lg border border-ink-200 px-2 py-1 text-xs" />
                                            <button class="rounded-lg bg-brand-600 px-2.5 py-1 text-xs font-semibold text-white">Salva</button>
                                        </form>
                                    </details>
                                @endcan
                                @if ($machine->reports->isNotEmpty())
                                    {{-- Raggruppati per giorno invece di un link per ogni singolo
                                         report - richiesto esplicitamente ("compattiamoli fai
                                         report giornaliero"): con l'agente che può mandare più
                                         report nella stessa giornata (anche diversi, prima di un
                                         bug sul proxy relay corretto il 9/9 - vedi
                                         wifire-relay-proxy/relay_proxy.py), il blocco diventava
                                         una fila lunghissima di link quasi identici.

                                         La riga sotto usa la forma php inline con parentesi
                                         invece del blocco su più righe (che invece va chiuso con
                                         la direttiva "fine php"): con il blocco, il compilatore
                                         Blade smetteva di riconoscere le condizioni "if"/"can" di
                                         TUTTO il resto della pagina (bug reale del parser di Blade
                                         su questo file - troppe condizioni "can" ripetute per
                                         'clients.edit' confondono il suo algoritmo di
                                         bilanciamento delle parentesi) - la pagina andava in 500
                                         su ogni cliente. Nota per chi modifica questo commento:
                                         mai scrivere qui dentro parole con la chiocciola seguite
                                         da una parola Blade reale (if, can, php, endphp, ecc.) -
                                         Blade le compila anche se sono dentro un commento. --}}
                                    @php($reportsByDay = $machine->reports->groupBy(fn ($machineReport) => $machineReport->generated_at?->timezone('Europe/Rome')->toDateString() ?? 'sconosciuto'))
                                    <div class="mt-2 flex flex-col gap-1.5">
                                        @foreach ($reportsByDay as $day => $dayReports)
                                            <details>
                                                <summary class="cursor-pointer text-xs font-medium text-brand-600">
                                                    {{ $day === 'sconosciuto' ? 'Data sconosciuta' : \Illuminate\Support\Carbon::parse($day)->translatedFormat('d/m/Y') }}
                                                    ({{ $dayReports->count() }} report)
                                                </summary>
                                                <div class="mt-1.5 flex flex-wrap gap-2 pl-3">
                                                    @foreach ($dayReports as $machineReport)
                                                        <a href="{{ route('clients.machines.reports.show', [$customer, $machine, $machineReport]) }}" class="text-xs font-medium text-brand-600 hover:underline">
                                                            {{-- Il server tiene le date in UTC (config app.timezone) -
                                                                 senza ->timezone() qui l'orario risultava indietro di 2
                                                                 ore rispetto a quello reale in Italia (segnalato: "i
                                                                 giorni corretti, gli orari no"). --}}
                                                            {{ $machineReport->generated_at?->timezone('Europe/Rome')->format('H:i') ?? '#'.$machineReport->id }}
                                                        </a>
                                                    @endforeach
                                                </div>
                                            </details>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            @can('clients.edit')
                                <div class="flex gap-2">
                                    <form
                                        method="POST"
                                        action="{{ route('clients.machines.request-full-check', [$customer, $machine]) }}"
                                        x-data="{ customPeriod: false }"
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        @csrf
                                        {{-- Periodo facoltativo: senza spuntarlo, resta il comportamento
                                             di sempre (dal primo del mese corrente ad ora). --}}
                                        <label class="flex items-center gap-1.5 text-xs text-ink-600">
                                            <input type="checkbox" x-model="customPeriod" class="h-3.5 w-3.5 rounded border-ink-300 text-brand-600">
                                            Periodo specifico
                                        </label>
                                        <template x-if="customPeriod">
                                            <div class="flex items-center gap-1.5">
                                                <input type="date" name="period_from" class="rounded-lg border border-ink-200 px-2 py-1.5 text-xs">
                                                <span class="text-xs text-ink-400">→</span>
                                                <input type="date" name="period_to" class="rounded-lg border border-ink-200 px-2 py-1.5 text-xs">
                                            </div>
                                        </template>
                                        <button
                                            class="rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-xs font-medium text-brand-700 transition hover:bg-brand-100"
                                            title="La scansione completa parte entro un minuto, se l'agente è attivo su questo PC"
                                        >
                                            Manda ora i dati
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('clients.machines.token', [$customer, $machine]) }}">
                                        @csrf
                                        @method('patch')
                                        <button class="rounded-lg border border-ink-200 px-3 py-2 text-xs font-medium text-ink-700">Rigenera token</button>
                                    </form>
                                    <form method="POST" action="{{ route('clients.machines.revoke', [$customer, $machine]) }}" onsubmit="return confirm('Rimuovere questa macchina? Verranno cancellati anche tutti i suoi report ricevuti, in modo permanente.')">
                                        @csrf
                                        @method('delete')
                                        <button class="rounded-lg border border-critical-600/25 px-3 py-2 text-xs font-medium text-critical-700 transition hover:bg-critical-50">Revoca</button>
                                    </form>
                                </div>
                            @endcan
                        </div>
                    @empty
                        <p class="text-sm text-ink-400">Nessuna macchina registrata.</p>
                    @endforelse
                </div>
            </div>

            @can('clients.edit')
                <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                    <h3 class="text-sm font-semibold text-ink-900">Token di iscrizione automatica</h3>
                    <p class="mt-1 text-sm text-ink-500">
                        Un solo token da distribuire uguale a tutti i PC del cliente (es. via GPO): ogni PC lo usa
                        una sola volta per auto-registrarsi e riceve il proprio token macchina - non serve più
                        registrare ogni macchina a mano una per una.
                    </p>
                    @if ($customer->agent_enrollment_token)
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <code class="rounded-xl border border-ink-200 bg-ink-50 px-3 py-2.5 text-sm">{{ $customer->agent_enrollment_token }}</code>
                            <form method="POST" action="{{ route('clients.agent-enrollment-token.regenerate', $customer) }}" onsubmit="return confirm('I PC che non si sono ancora iscritti con il token attuale non potranno più farlo. Rigenerare?');">
                                @csrf
                                <button class="rounded-xl border border-ink-200 px-3 py-2 text-sm font-semibold text-ink-700 hover:bg-ink-50">Rigenera</button>
                            </form>
                        </div>
                    @else
                        <form method="POST" action="{{ route('clients.agent-enrollment-token.regenerate', $customer) }}" class="mt-4">
                            @csrf
                            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Genera token di iscrizione</button>
                        </form>
                    @endif
                </div>

                <form method="POST" action="{{ route('clients.machines.store', $customer) }}" class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                    @csrf
                    <h3 class="text-sm font-semibold text-ink-900">Registra una macchina</h3>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <input required name="machine_id" placeholder="ID macchina univoco" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm" />
                        <input name="hostname" placeholder="Hostname" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm" />
                        <select name="platform" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm"><option value="windows">Windows</option><option value="linux">Linux</option></select>
                        <input required type="number" min="60" max="86400" name="poll_interval_seconds" value="300" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm" />
                    </div>
                    <button class="mt-4 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Registra e genera token</button>
                </form>
            @endcan
        </div>
        @endcan

        {{-- Tab "Assistenza", sotto-sezione 3: Apparati installati --}}
        <div
            x-show="tab === 'assistance'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-4 overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5"
        >
            <div class="border-b border-ink-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-ink-900">Apparati installati</h3>
                <p class="text-xs text-ink-500">Inventario fisico attualmente in campo presso le sedi del cliente</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-ink-100 bg-ink-50/60 text-xs font-semibold uppercase tracking-wide text-ink-500">
                            <th class="px-5 py-3">Sede</th>
                            <th class="px-5 py-3">Apparato</th>
                            <th class="px-5 py-3">Categoria</th>
                            <th class="px-5 py-3">Seriale</th>
                            <th class="px-5 py-3">MAC</th>
                            <th class="px-5 py-3">Installato il</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($allAssetAssignments as $aa)
                            <tr class="hover:bg-ink-50/60">
                                <td class="px-5 py-3.5 font-medium text-ink-800">{{ $aa->site->name }}</td>
                                <td class="px-5 py-3.5 text-ink-700">{{ $aa->asset->profile->label }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge bg-brand-50 text-brand-700">
                                        {{ $categoryLabels[$aa->asset->profile->category] ?? $aa->asset->profile->category }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-600">{{ $aa->asset->serial_number }}</td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-500">{{ $aa->asset->mac_address ?? '-' }}</td>
                                <td class="px-5 py-3.5 text-xs text-ink-500">{{ $aa->assigned_at?->translatedFormat('d M Y') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">Nessun apparato installato per questo cliente.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection
