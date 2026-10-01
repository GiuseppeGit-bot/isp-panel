@php
    $navItems = [
        [
            'label' => 'Dashboard',
            'icon' => 'home',
            'href' => route('dashboard'),
            'active' => request()->routeIs('dashboard'),
        ],
        [
            'label' => 'NOC',
            'icon' => 'signal',
            'href' => route('noc.index'),
            'active' => request()->routeIs('noc.*'),
            'permission' => 'noc.view',
        ],
        [
            'label' => 'Clienti',
            'icon' => 'users',
            'href' => route('clients.index'),
            'active' => request()->routeIs('clients.*', 'map'),
            'children' => [
                ['label' => 'Mappa', 'href' => route('map'), 'active' => request()->routeIs('map'), 'permission' => 'map.view'],
                ['label' => 'Elenco', 'href' => route('clients.index'), 'active' => request()->routeIs('clients.*'), 'permission' => 'clients.view'],
            ],
        ],
        [
            'label' => 'Workorders',
            'icon' => 'document',
            'href' => route('work-orders.index'),
            'active' => request()->routeIs('work-orders.*', 'intervention-reports.*'),
            'permission' => 'work_orders.view',
        ],
        [
            'label' => 'Tickets',
            'icon' => 'receipt',
            'href' => route('tickets.index'),
            'active' => request()->routeIs('tickets.*'),
            'permission' => 'tickets.view',
        ],
        [
            'label' => 'Documenti',
            'icon' => 'document',
            'href' => route('documents.index'),
            'active' => request()->routeIs('documents.*'),
            'permission' => 'documents.view',
        ],
        [
            'label' => 'Network Status',
            'icon' => 'signal',
            'href' => route('network-status.index'),
            'active' => request()->routeIs('network-status.*'),
            'permission' => 'network_status.view',
        ],
    ];

    $menuSections = [
        [
            'label' => 'Impostazioni',
            'items' => [
                [
                    'label' => 'Posizioni sedi',
                    'icon' => 'map-pin',
                    'href' => route('settings.customer-site-positions.index'),
                    'active' => request()->routeIs('settings.customer-site-positions.*'),
                    'permission' => 'site_positions.view',
                ],
                [
                    'label' => 'Magazzino apparati',
                    'icon' => 'signal',
                    'href' => route('assets.index'),
                    'active' => request()->routeIs('assets.*'),
                    'permission' => 'assets.view',
                ],
                [
                    'label' => 'Fatturazione (Danea)',
                    'icon' => 'receipt',
                    'href' => route('danea.index'),
                    'active' => request()->routeIs('danea.*'),
                    'permission' => 'danea.view',
                ],
            ],
        ],
        ['label' => 'Catalogo clienti', 'items' => []],
        [
            'label' => 'Infrastruttura WiFire',
            'items' => [
                ['label' => 'Nodi infrastruttura', 'icon' => 'signal', 'href' => route('infrastructure.nodes.index'), 'active' => request()->routeIs('infrastructure.nodes.*'), 'permission' => 'network.view'],
                ['label' => 'POP', 'icon' => 'signal', 'href' => route('infrastructure.pops.index'), 'active' => request()->routeIs('infrastructure.pops.*'), 'permission' => 'network.view'],
                ['label' => 'Rack', 'icon' => 'signal', 'href' => route('infrastructure.racks.index'), 'active' => request()->routeIs('infrastructure.racks.*'), 'permission' => 'network.view'],
                ['label' => 'Uplink', 'icon' => 'bolt', 'href' => route('infrastructure.uplinks.index'), 'active' => request()->routeIs('infrastructure.uplinks.*'), 'permission' => 'network.view'],
                ['label' => 'Link topologia', 'icon' => 'signal', 'href' => route('infrastructure.links.index'), 'active' => request()->routeIs('infrastructure.links.*'), 'permission' => 'network.view'],
                ['label' => 'BRAS / NAS', 'icon' => 'signal', 'href' => route('infrastructure.bras.index'), 'active' => request()->routeIs('infrastructure.bras.*', 'infrastructure.kits.*', 'infrastructure.management-ips.*'), 'permission' => 'network.view'],
                ['label' => 'IP pubblici / subnet', 'icon' => 'signal', 'href' => route('ip-inventory.index'), 'active' => request()->routeIs('ip-inventory.*'), 'permission' => 'ip_inventory.view'],
                ['label' => 'Catalogo WiFire', 'icon' => 'receipt', 'href' => url('/settings/assignable-items?scope=internal'), 'disabled' => true],
            ],
        ],
        [
            'label' => 'Documenti',
            'items' => [
                [
                    'label' => 'Template documenti',
                    'icon' => 'document',
                    'href' => route('document-templates.index'),
                    'active' => request()->routeIs('document-templates.*'),
                    'permission' => 'documents.templates_manage',
                ],
                [
                    'label' => 'Placeholder e campi documento',
                    'icon' => 'document',
                    'href' => route('settings.document-placeholders.index'),
                    'active' => request()->routeIs('settings.document-placeholders.*'),
                    'permission' => 'documents.templates_manage',
                ],
                [
                    'label' => 'Sezioni di Contratto',
                    'icon' => 'document',
                    'href' => route('settings.contract-sections.index'),
                    'active' => request()->routeIs('settings.contract-sections.*'),
                    'permission' => 'documents.templates_manage',
                ],
                [
                    'label' => 'Documenti non associati',
                    'icon' => 'document',
                    'href' => route('documents.unassigned'),
                    'active' => request()->routeIs('documents.unassigned', 'documents.upload*'),
                    'permission' => 'documents.create',
                ],
            ],
        ],
        [
            'label' => 'Integrazioni',
            'items' => [
                [
                    'label' => 'FreeRADIUS',
                    'icon' => 'signal',
                    'href' => route('settings.freeradius'),
                    'active' => request()->routeIs('settings.freeradius'),
                    'permission' => 'freeradius_settings.view',
                ],
                ['label' => 'Zabbix', 'icon' => 'signal', 'href' => url('/settings/integrations/zabbix'), 'disabled' => true],
            ],
        ],
        [
            'label' => 'Sistema',
            'items' => [
                [
                    'label' => 'Database Danea',
                    'icon' => 'database',
                    'href' => route('system.danea-database.index'),
                    'active' => request()->routeIs('system.danea-database.*'),
                    'rootOnly' => true,
                ],
                [
                    'label' => 'Gestione utenti',
                    'icon' => 'cog',
                    'href' => route('admin.users.index'),
                    'active' => request()->routeIs('admin.users.*'),
                    'rootOnly' => true,
                ],
                [
                    'label' => 'Azioni e permessi',
                    'icon' => 'cog',
                    'href' => route('admin.roles.index'),
                    'active' => request()->routeIs('admin.roles.*'),
                    'rootOnly' => true,
                ],
                [
                    'label' => 'Log',
                    'icon' => 'document',
                    'href' => route('system.logs.index'),
                    'active' => request()->routeIs('system.logs.*'),
                    'rootOnly' => true,
                ],
            ],
        ],
    ];

    // Un item è visibile se: non ha un permesso richiesto (sempre visibile),
    // oppure l'utente ha quel permesso, oppure è root-only e l'utente è root
    // (il root passerebbe comunque qualunque can(), ma rootOnly evita di
    // dover creare un permesso "fittizio" solo per queste due voci sensibili
    // che nessuna azione personalizzata deve mai poter sbloccare).
    //
    // Le voci "disabled" (nessuna funzionalità vera dietro, solo un
    // segnaposto per una pagina non ancora costruita) seguono la stessa
    // regola del rootOnly: utili come promemoria di cosa manca ancora per
    // chi sta sviluppando (root), solo rumore per un Tecnico/PM che deve
    // solo lavorare - un menu con metà voci grigie e non cliccabili non
    // sembra un percorso guidato, sembra un cantiere aperto.
    $canSeeItem = function (array $item): bool {
        if (($item['rootOnly'] ?? false) || ($item['disabled'] ?? false)) {
            return auth()->user()?->isRoot() ?? false;
        }

        if ($item['permission'] ?? null) {
            return auth()->user()?->can($item['permission']) ?? false;
        }

        return true;
    };

    $navItems = collect($navItems)
        ->map(function (array $item) use ($canSeeItem): ?array {
            if (! empty($item['children'])) {
                $children = collect($item['children'])->filter($canSeeItem)->values()->all();

                if (empty($children)) {
                    return null;
                }

                return [...$item, 'children' => $children];
            }

            return $canSeeItem($item) ? $item : null;
        })
        ->filter()
        ->values()
        ->all();

    $menuSections = collect($menuSections)
        ->map(function (array $section) use ($canSeeItem): ?array {
            $items = collect($section['items'])
                ->filter($canSeeItem)
                ->values()
                ->all();

            // Una sezione rimasta senza nessuna voce (era già vuota in
            // partenza, tipo "Catalogo clienti", oppure lo è diventata dopo
            // aver tolto le voci disabled/senza permesso) non serve più a
            // nessuno come intestazione a sé stante - per root resta solo
            // se aveva DAVVERO qualcosa dentro da mostrare come promemoria.
            if (empty($items) && (empty($section['items']) || ! (auth()->user()?->isRoot() ?? false))) {
                return null;
            }

            return [
                ...$section,
                'items' => $items,
                'active' => collect($items)->contains(fn (array $item): bool => $item['active'] ?? false),
            ];
        })
        ->filter()
        ->values()
        ->all();
@endphp

<div
    x-show="$store.ui.sidebarOpen"
    x-cloak
    @click="$store.ui.sidebarOpen = false"
    class="fixed inset-0 z-40 bg-ink-950/60 backdrop-blur-sm lg:hidden"
></div>

<aside
    x-data
    :class="{
        'translate-x-0': $store.ui.sidebarOpen,
        '-translate-x-full lg:translate-x-0': !$store.ui.sidebarOpen,
        'lg:w-16': $store.ui.sidebarCollapsed,
        'lg:w-64': !$store.ui.sidebarCollapsed,
    }"
    class="fixed inset-y-0 left-0 z-50 flex w-64 shrink-0 flex-col bg-nav-800 text-white transition-all duration-300 ease-spring lg:static lg:translate-x-0"
>
    {{-- Testata: ricerca + logo --}}
    <div class="flex h-12 shrink-0 items-center gap-2 bg-nav-900 px-3">
        @can('clients.view')
            <form x-show="!$store.ui.sidebarCollapsed" x-cloak method="GET" action="{{ route('clients.index') }}" role="search" class="relative min-w-0 flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-nav-300" />
                <input
                    type="search"
                    name="q"
                    value="{{ request()->routeIs('clients.index') ? request('q') : '' }}"
                    maxlength="100"
                    placeholder="Cerca cliente o sede…"
                    aria-label="Cerca cliente o sede"
                    class="w-full rounded border-0 bg-nav-700/60 py-1.5 pl-8 pr-2 text-sm text-white placeholder:text-nav-300
                        transition focus:bg-nav-700 focus:outline-none focus:ring-2 focus:ring-accent-300"
                />
            </form>
        @endcan
        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-white">
            <img src="{{ asset('images/wifire-logo.png') }}" alt="Wi-Fire" class="h-6 w-6 object-contain">
        </span>
    </div>

    <nav data-tour="sidebar-nav" aria-label="Navigazione principale" class="scrollbar-thin flex-1 overflow-y-auto py-1">
        @foreach ($navItems as $item)
            <div x-data="{ expanded: {{ ($item['active'] ?? false) ? 'true' : 'false' }} }">
                <a
                    href="{{ $item['href'] }}"
                    aria-label="{{ $item['label'] }}"
                    @if (($item['active'] ?? false) === true) aria-current="page" @endif
                    @if ($item['disabled'] ?? false) title="Funzionalità non disponibile" @else title="{{ $item['label'] }}" @endif
                    @if (! empty($item['children']))
                        @click.prevent="expanded = !expanded"
                    @endif
                    @if ($item['disabled'] ?? false)
                        aria-disabled="true"
                        @click.prevent
                    @endif
                    class="group flex h-12 items-center gap-3.5 px-4 text-[15px] transition-colors
                        {{ ($item['active'] ?? false) ? 'bg-brand-600 font-medium text-white' : 'text-white/85 hover:bg-nav-700/70 hover:text-white' }}
                        {{ ($item['disabled'] ?? false) ? 'cursor-not-allowed opacity-40' : '' }}"
                >
                    <x-icon :name="$item['icon']" class="h-5 w-5 shrink-0 {{ ($item['active'] ?? false) ? 'text-white' : 'text-nav-300 group-hover:text-white' }}" />
                    <span x-show="!$store.ui.sidebarCollapsed" x-cloak class="truncate">{{ $item['label'] }}</span>

                    @if (! empty($item['children']))
                        <svg x-show="!$store.ui.sidebarCollapsed" :class="{ 'rotate-180': expanded }" class="ml-auto h-4 w-4 text-white/60 transition-transform" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    @endif
                </a>

                @if (! empty($item['children']))
                    <div x-show="expanded && !$store.ui.sidebarCollapsed" x-cloak class="bg-nav-900/50">
                        @foreach ($item['children'] as $child)
                            <a
                                href="{{ $child['href'] }}"
                                @if (($child['active'] ?? false) === true) aria-current="page" @endif
                                title="{{ $child['label'] }}"
                                class="block py-2 pl-[3.25rem] pr-4 text-sm transition {{ ($child['active'] ?? false) ? 'bg-brand-600/80 font-medium text-white' : 'text-white/75 hover:bg-nav-700/60 hover:text-white' }}"
                            >
                                {{ $child['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        @foreach ($menuSections as $section)
            <div x-data="{ expanded: {{ $section['active'] ? 'true' : 'false' }} }" class="mt-2 border-t border-white/10 pt-1">
                <button
                    type="button"
                    aria-label="{{ $section['label'] }}"
                    :aria-expanded="expanded"
                    @if (count($section['items']) > 0)
                        @click="expanded = !expanded"
                    @endif
                    class="flex w-full items-center justify-between px-4 py-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-nav-300 {{ count($section['items']) === 0 ? 'cursor-default opacity-50' : 'hover:text-white' }}"
                >
                    <span x-show="!$store.ui.sidebarCollapsed" x-cloak>{{ $section['label'] }}</span>
                    @if (count($section['items']) > 0)
                        <svg :class="{ 'rotate-180': expanded }" class="h-3.5 w-3.5 transition-transform" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    @endif
                </button>

                @if (count($section['items']) > 0)
                    <div x-show="expanded && !$store.ui.sidebarCollapsed" x-cloak>
                        @foreach ($section['items'] as $item)
                            <a
                                href="{{ $item['disabled'] ?? false ? '#' : $item['href'] }}"
                                aria-label="{{ $item['label'] }}"
                                @if (($item['active'] ?? false) === true) aria-current="page" @endif
                                @if ($item['disabled'] ?? false) title="Funzionalità non disponibile" @else title="{{ $item['label'] }}" @endif
                                @if ($item['disabled'] ?? false)
                                    aria-disabled="true"
                                    @click.prevent
                                @endif
                                class="group flex items-center gap-3.5 px-4 py-2.5 text-sm transition {{ ($item['active'] ?? false) ? 'bg-brand-600 font-medium text-white' : 'text-white/80 hover:bg-nav-700/70 hover:text-white' }} {{ ($item['disabled'] ?? false) ? 'cursor-not-allowed opacity-40' : '' }}"
                            >
                                <x-icon :name="$item['icon']" class="h-4.5 w-4.5 shrink-0 {{ ($item['active'] ?? false) ? 'text-white' : 'text-nav-300 group-hover:text-white' }}" />
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </nav>

    {{-- Barra inferiore: utente, tutorial, comprimi --}}
    <div class="flex h-14 shrink-0 items-center gap-1 bg-nav-950 px-3" :class="{ 'lg:h-auto lg:flex-col lg:gap-2 lg:py-3': $store.ui.sidebarCollapsed }">
        <div x-data="{ open: false }" class="relative">
            <button
                @click="open = !open"
                type="button"
                aria-label="Apri menu utente"
                :aria-expanded="open"
                class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white ring-2 ring-white/20 transition hover:ring-white/50"
            >
                {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 2)) }}
            </button>

            <div
                x-show="open"
                x-cloak
                @click.outside="open = false"
                x-transition:enter="transition ease-spring duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-1"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute bottom-full left-0 z-50 mb-2 w-56 origin-bottom-left rounded border border-ink-200 bg-white py-1 text-ink-700 shadow-xl shadow-ink-900/15"
            >
                <p class="truncate border-b border-ink-100 px-3 py-2 text-sm font-semibold text-ink-900">{{ auth()->user()->name ?? 'Ospite' }}</p>
                <a href="{{ route('profile.edit') }}" class="block px-3 py-2 text-sm transition hover:bg-ink-50 hover:text-ink-900">Il mio profilo</a>
                <hr class="my-1 border-ink-100" />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="block w-full px-3 py-2 text-left text-sm text-critical-600 transition hover:bg-critical-50">Esci</button>
                </form>
            </div>
        </div>

        <button
            data-tour="topbar-tutorial"
            @click="$store.tour.start()"
            type="button"
            aria-label="Apri il tutorial di questa pagina"
            title="Tutorial di questa pagina"
            class="flex h-9 w-9 items-center justify-center rounded text-nav-300 transition hover:bg-nav-700 hover:text-white"
        >
            <x-icon name="help-circle" class="h-5 w-5" />
        </button>

        <button
            @click="$store.ui.toggleCollapsed()"
            type="button"
            class="ml-auto hidden h-9 w-9 items-center justify-center rounded text-nav-300 transition hover:bg-nav-700 hover:text-white lg:flex"
            :class="{ 'ml-0': $store.ui.sidebarCollapsed }"
            aria-label="Comprimi o espandi il menu"
        >
            <svg :class="{ 'rotate-180': $store.ui.sidebarCollapsed }" class="h-5 w-5 transition-transform duration-300 ease-spring" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
    </div>
</aside>
