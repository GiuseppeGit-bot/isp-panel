@props(['title' => 'Dashboard'])

<header class="sticky top-0 z-30 flex h-16 shrink-0 items-center gap-4 border-b border-ink-100 bg-white/80 px-4 shadow-sm backdrop-blur-md sm:px-6">
    {{-- Hamburger mobile --}}
    <button
        @click="$store.ui.sidebarOpen = true"
        type="button"
        aria-label="Apri navigazione principale"
        class="flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-900 lg:hidden"
    >
        <x-icon name="menu" class="h-5 w-5" />
    </button>

    <div class="min-w-0">
        <h1 class="truncate text-lg font-semibold tracking-tight text-ink-900">{{ $title }}</h1>
    </div>

    @can('clients.view')
        <form method="GET" action="{{ route('clients.index') }}" role="search" class="relative ml-auto hidden max-w-sm flex-1 sm:block">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
            <input
                type="search"
                name="q"
                value="{{ request()->routeIs('clients.index') ? request('q') : '' }}"
                maxlength="100"
                placeholder="Cerca cliente o sede…"
                aria-label="Cerca cliente o sede"
                class="w-full rounded-xl border border-ink-200 bg-ink-50/60 py-2 pl-9 pr-3 text-sm text-ink-800 placeholder:text-ink-400
                    transition focus:border-brand-400 focus:bg-white focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
        </form>
    @endcan

    <div class="ml-auto flex items-center gap-2 sm:ml-0">
        {{-- Tour interattivo della pagina corrente --}}
        <button
            data-tour="topbar-tutorial"
            @click="$store.tour.start()"
            type="button"
            aria-label="Apri il tutorial di questa pagina"
            title="Tutorial di questa pagina"
            class="flex h-9 items-center gap-1.5 rounded-lg px-2.5 text-sm font-medium text-ink-500 transition hover:bg-ink-100 hover:text-ink-900"
        >
            <x-icon name="help-circle" class="h-5 w-5" />
            <span class="hidden sm:inline">Tutorial</span>
        </button>

        {{-- Notifiche --}}
        @php
            $unreadNotifications = auth()->user()?->unreadNotifications()->latest()->limit(8)->get() ?? collect();
            $unreadCount = auth()->user()?->unreadNotifications()->count() ?? 0;
        @endphp
        <div x-data="{ open: false }" class="relative">
            <button
                @click="open = !open"
                type="button"
                aria-label="Apri notifiche"
                :aria-expanded="open"
                class="relative flex h-9 w-9 items-center justify-center rounded-lg text-ink-500 transition hover:bg-ink-100 hover:text-ink-900"
            >
                <x-icon name="bell" class="h-5 w-5" />
                @if ($unreadCount > 0)
                    <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-brand-500 ring-2 ring-white"></span>
                @endif
            </button>

            <div
                x-show="open"
                x-cloak
                @click.outside="open = false"
                x-transition:enter="transition ease-spring duration-200"
                x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute right-0 z-40 mt-2 w-80 origin-top-right rounded-xl border border-ink-100 bg-white p-1.5 shadow-xl shadow-ink-900/10"
            >
                <div class="flex items-center justify-between px-2 py-1.5">
                    <span class="text-sm font-semibold text-ink-800">Notifiche</span>
                    @if ($unreadCount > 0)
                        <form method="POST" action="{{ route('notifications.read-all') }}">
                            @csrf
                            <button type="submit" class="text-xs font-medium text-brand-600 hover:text-brand-700">Segna tutte come lette</button>
                        </form>
                    @endif
                </div>

                @forelse ($unreadNotifications as $notification)
                    <a
                        href="{{ route('notifications.open', $notification->id) }}"
                        class="flex items-start gap-2.5 rounded-lg px-2.5 py-2 text-sm transition hover:bg-ink-50"
                    >
                        <x-icon
                            :name="$notification->data['level'] === 'critical' ? 'alert-triangle' : 'bell'"
                            class="mt-0.5 h-4 w-4 shrink-0 {{ $notification->data['level'] === 'critical' ? 'text-critical-600' : 'text-warning-600' }}"
                        />
                        <span class="min-w-0">
                            <span class="block truncate font-medium text-ink-800">{{ $notification->data['title'] }}</span>
                            <span class="block truncate text-xs text-ink-500">{{ $notification->data['message'] }}</span>
                        </span>
                    </a>
                @empty
                    <p class="px-2.5 py-3 text-center text-sm text-ink-400">Nessuna notifica</p>
                @endforelse
            </div>
        </div>

        {{-- Menu utente --}}
        <div x-data="{ open: false }" class="relative">
            <button
                @click="open = !open"
                type="button"
                aria-label="Apri menu utente"
                :aria-expanded="open"
                class="flex items-center gap-2 rounded-xl py-1.5 pl-1.5 pr-2.5 transition hover:bg-ink-100"
            >
                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-gradient-to-br from-brand-400 to-brand-600 text-xs font-semibold text-white">
                    {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 2)) }}
                </span>
                <span class="hidden text-sm font-medium text-ink-700 sm:block">{{ auth()->user()->name ?? 'Ospite' }}</span>
                <x-icon name="chevron-down" :class="'h-4 w-4 text-ink-400 transition-transform duration-200'" x-bind:class="{ 'rotate-180': open }" />
            </button>

            <div
                x-show="open"
                x-cloak
                @click.outside="open = false"
                x-transition:enter="transition ease-spring duration-200"
                x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition ease-in duration-100"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute right-0 z-40 mt-2 w-52 origin-top-right rounded-xl border border-ink-100 bg-white p-1.5 shadow-xl shadow-ink-900/10"
            >
                <a href="{{ route('profile.edit') }}" class="block rounded-lg px-3 py-2 text-sm text-ink-600 transition hover:bg-ink-50 hover:text-ink-900">Il mio profilo</a>
                <a href="#" class="block rounded-lg px-3 py-2 text-sm text-ink-600 transition hover:bg-ink-50 hover:text-ink-900">Impostazioni</a>
                <hr class="my-1 border-ink-100" />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-sm text-critical-600 transition hover:bg-critical-50">Esci</button>
                </form>
            </div>
        </div>
    </div>
</header>
