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
        'lg:w-20': $store.ui.sidebarCollapsed,
        'lg:w-72': !$store.ui.sidebarCollapsed,
    }"
    class="fixed inset-y-0 left-0 z-50 flex w-72 shrink-0 flex-col border-r border-ink-200/70 bg-ink-50 text-ink-800 shadow-xl shadow-ink-900/5 transition-all duration-300 ease-spring lg:static lg:translate-x-0"
>
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-ink-200/70 px-4">
        <img src="{{ asset('images/wifire-logo.png') }}" alt="Wi-Fire" class="h-9 w-9 shrink-0 object-contain">
        <span x-show="!$store.ui.sidebarCollapsed" x-cloak class="truncate text-[15px] font-semibold tracking-tight text-ink-900">
            Wi-Fire Panel
        </span>
    </div>

    <nav data-tour="sidebar-nav" aria-label="Navigazione principale" class="scrollbar-thin flex-1 space-y-0.5 overflow-y-auto px-3 py-5">
        <p x-show="!$store.ui.sidebarCollapsed" x-cloak class="px-3 pb-2 text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-400">
            Menu
        </p>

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
                    class="group relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors
                        {{ ($item['active'] ?? false) ? 'bg-brand-600 text-white shadow-sm shadow-brand-500/25' : 'text-ink-600 hover:bg-white hover:text-ink-900' }}
                        {{ ($item['disabled'] ?? false) ? 'cursor-not-allowed opacity-40' : '' }}"
                >
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center {{ ($item['active'] ?? false) ? 'text-white' : 'text-ink-400 group-hover:text-ink-600' }}">
                        <x-icon :name="$item['icon']" class="h-5 w-5" />
                    </span>
                    <span x-show="!$store.ui.sidebarCollapsed" x-cloak class="truncate">{{ $item['label'] }}</span>

                    @if (! empty($item['children']))
                        <svg x-show="!$store.ui.sidebarCollapsed" :class="{ 'rotate-180': expanded }" class="ml-auto h-4 w-4 {{ ($item['active'] ?? false) ? 'text-white/70' : 'text-ink-400' }} transition-transform" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    @endif
                </a>

                @if (! empty($item['children']))
                    <div x-show="expanded && !$store.ui.sidebarCollapsed" x-cloak class="space-y-0.5 py-1 pl-4">
                        @foreach ($item['children'] as $child)
                            <a
                                href="{{ $child['href'] }}"
                                @if (($child['active'] ?? false) === true) aria-current="page" @endif
                                title="{{ $child['label'] }}"
                                class="block rounded-lg border-l-2 py-1.5 pl-4 pr-3 text-sm transition {{ ($child['active'] ?? false) ? 'border-brand-500 font-medium text-brand-700' : 'border-transparent text-ink-500 hover:border-ink-300 hover:text-ink-900' }}"
                            >
                                {{ $child['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        @foreach ($menuSections as $section)
            <div x-data="{ expanded: {{ $section['active'] ? 'true' : 'false' }} }" class="pt-4 first:pt-2">
                <button
                    type="button"
                    aria-label="{{ $section['label'] }}"
                    :aria-expanded="expanded"
                    @if (count($section['items']) > 0)
                        @click="expanded = !expanded"
                    @endif
                    class="flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-400 {{ count($section['items']) === 0 ? 'cursor-default opacity-50' : 'hover:bg-white hover:text-ink-700' }}"
                >
                    <span x-show="!$store.ui.sidebarCollapsed" x-cloak>{{ $section['label'] }}</span>
                    @if (count($section['items']) > 0)
                        <svg :class="{ 'rotate-180': expanded }" class="h-3.5 w-3.5 transition-transform" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    @endif
                </button>

                @if (count($section['items']) > 0)
                    <div x-show="expanded && !$store.ui.sidebarCollapsed" x-cloak class="mt-0.5 space-y-0.5">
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
                                class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm transition {{ ($item['active'] ?? false) ? 'bg-white font-medium text-brand-700 shadow-sm ring-1 ring-ink-100' : 'text-ink-600 hover:bg-white hover:text-ink-900' }} {{ ($item['disabled'] ?? false) ? 'cursor-not-allowed opacity-40' : '' }}"
                            >
                                <x-icon :name="$item['icon']" class="h-4.5 w-4.5 {{ ($item['active'] ?? false) ? 'text-brand-600' : 'text-ink-400' }}" />
                                {{ $item['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </nav>

    <div class="hidden shrink-0 border-t border-ink-200/70 p-3 lg:block">
        <button
            @click="$store.ui.toggleCollapsed()"
            type="button"
            class="flex w-full items-center justify-center rounded-xl px-3 py-2 text-ink-400 transition hover:bg-white hover:text-ink-900"
            aria-label="Comprimi o espandi il menu"
        >
            <svg :class="{ 'rotate-180': $store.ui.sidebarCollapsed }" class="h-5 w-5 transition-transform duration-300 ease-spring" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
    </div>
</aside>
