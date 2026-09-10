@extends('layouts.app')

@section('title', 'Mappa clienti')

@php
    $statusLabels = [
        'active' => 'Attiva',
        'provisioning' => 'In attivazione',
        'pending' => 'In attesa',
        'suspended' => 'Sospesa',
        'error' => 'Errore',
    ];

    $sitesPayload = $sites->map(function ($site) use ($canManage, $statusLabels): array {
        return [
            'id' => (int) $site->id,
            'customer_id' => (int) $site->customer_id,
            'customer_name' => $site->customer?->name ?? 'Cliente',
            'site_name' => $site->name ?: 'Sede',
            'address' => $site->fullAddress() ?? 'Indirizzo non disponibile',
            'status' => $site->status ?? 'pending',
            'status_label' => $statusLabels[$site->status] ?? ucfirst((string) $site->status),
            'lat' => $site->lat !== null ? (float) $site->lat : null,
            'lng' => $site->lng !== null ? (float) $site->lng : null,
            'position_source' => $site->position_source,
            'client_url' => $site->customer ? route('clients.show', $site->customer) : route('clients.index'),
            'diagnostics_url' => $canManage && $site->customer ? route('diagnostics.show', $site->customer) : null,
        ];
    })->values();
@endphp

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" crossorigin="">
    <style>
        .customer-map-pin {
            position: relative;
            width: 26px;
            height: 26px;
            transform: rotate(45deg);
            border: 3px solid #fff;
            border-radius: 50% 50% 50% 0;
            box-shadow: 0 3px 10px rgb(15 23 42 / 35%);
        }

        .customer-map-pin::after {
            position: absolute;
            inset: 6px;
            content: '';
            border-radius: 9999px;
            background: #fff;
        }

        .customer-map-cluster {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border: 4px solid rgb(255 255 255 / 78%);
            border-radius: 9999px;
            background: rgb(101 181 47 / 86%);
            color: #12370a;
            font-size: 13px;
            font-weight: 800;
            box-shadow: 0 3px 12px rgb(15 23 42 / 25%);
            backdrop-filter: blur(2px);
        }

        .leaflet-popup-content-wrapper {
            border-radius: 14px;
        }

        .leaflet-popup-content {
            margin: 15px 16px;
        }

        .leaflet-control-attribution {
            font-size: 9px;
        }
    </style>
@endpush

@section('content')
    @php
        $tourSteps = [
            ['selector' => '#customerSitesMap', 'title' => 'Tutte le sedi sulla mappa', 'text' => 'Ogni pallino è una sede cliente, colorata per cliente. Clicca un pallino per aprirne i dettagli e i link rapidi (cliente, diagnostica, indicazioni stradali).'],
            ['selector' => '[data-tour="map-search"]', 'title' => 'Cercare e filtrare', 'text' => 'Cerca per nome cliente, sede o indirizzo, oppure filtra per stato della sede (attiva, in attivazione, sospesa...).'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="flex h-[calc(100dvh-6rem)] min-h-[34rem] flex-col gap-3 lg:h-[calc(100dvh-8rem)]">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-600">Copertura clienti</p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">Mappa sedi</h1>
                <p class="mt-1 text-sm text-ink-500">
                    {{ $mappedCustomerCount }} clienti · {{ $mappedCount }} sedi visibili
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($unmappedCount > 0)
                    <button id="toggleUnmapped" type="button" class="inline-flex items-center gap-2 rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 text-sm font-semibold text-warning-800 transition hover:bg-warning-100">
                        <x-icon name="map-pin" class="h-4 w-4" />
                        {{ $unmappedCount }} senza posizione
                    </button>
                @endif

                @if ($canManage)
                    <a href="{{ route('settings.customer-site-positions.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold text-ink-700 transition hover:bg-ink-50">
                        <x-icon name="cog" class="h-4 w-4" />
                        Gestisci posizioni
                    </a>
                @endif

                <a href="{{ route('clients.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/25 transition hover:bg-brand-500">
                    <x-icon name="users" class="h-4 w-4" />
                    Elenco clienti
                </a>
            </div>
        </div>

        <div class="relative min-h-0 flex-1 overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-sm shadow-ink-900/5">
            <div id="customerSitesMap" class="h-full min-h-[28rem] w-full bg-ink-50"></div>

            <div data-tour="map-search" class="absolute left-3 right-3 top-3 z-[500] flex flex-col gap-2 sm:right-auto sm:w-[23rem] sm:flex-row">
                <label class="relative min-w-0 flex-1 rounded-xl bg-white shadow-lg shadow-ink-900/10">
                    <span class="sr-only">Cerca cliente, sede o indirizzo</span>
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                    <input id="mapSearch" type="search" placeholder="Cerca cliente, sede o indirizzo" class="w-full rounded-xl border-0 bg-transparent py-2.5 pl-9 pr-3 text-sm text-ink-800 outline-none ring-1 ring-ink-200 placeholder:text-ink-400 focus:ring-2 focus:ring-brand-400">
                </label>

                <label class="rounded-xl bg-white shadow-lg shadow-ink-900/10">
                    <span class="sr-only">Filtra per stato</span>
                    <select id="mapStatus" class="w-full rounded-xl border-0 bg-transparent px-3 py-2.5 text-sm font-medium text-ink-700 outline-none ring-1 ring-ink-200 focus:ring-2 focus:ring-brand-400 sm:w-32">
                        <option value="">Tutti gli stati</option>
                        @foreach ($statusLabels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="absolute bottom-7 left-3 z-[500] flex gap-2">
                <button id="fitAllMarkers" type="button" class="inline-flex items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-ink-700 shadow-lg shadow-ink-900/10 ring-1 ring-ink-200 transition hover:bg-ink-50">
                    <x-icon name="map-pin" class="h-4 w-4" />
                    Mostra tutti
                </button>
                <span id="visibleMarkerCount" class="inline-flex items-center rounded-xl bg-ink-900/85 px-3 py-2 text-xs font-semibold text-white shadow-lg backdrop-blur"></span>
            </div>

            @if ($unmappedCount > 0)
                <aside id="unmappedPanel" class="absolute inset-y-0 right-0 z-[520] hidden w-full max-w-sm translate-x-full border-l border-ink-200 bg-white/95 p-4 shadow-2xl backdrop-blur transition-transform duration-300">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">Sedi senza posizione</p>
                            <p class="mt-1 text-xs text-ink-500">Completa le coordinate per mostrarle sulla mappa.</p>
                        </div>
                        <button id="closeUnmapped" type="button" class="rounded-lg p-2 text-ink-500 transition hover:bg-ink-100 hover:text-ink-800" aria-label="Chiudi pannello">
                            <x-icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="mt-4 h-[calc(100%-4.5rem)] space-y-2 overflow-y-auto pr-1">
                        @foreach ($sites->filter(fn ($site) => $site->lat === null || $site->lng === null) as $site)
                            <a href="{{ route('clients.show', $site->customer) }}" class="block rounded-xl border border-warning-100 bg-warning-50/70 px-3 py-2.5 transition hover:border-warning-200 hover:bg-warning-50">
                                <span class="block text-sm font-semibold text-ink-800">{{ $site->customer?->name }} · {{ $site->name }}</span>
                                <span class="mt-1 block text-xs leading-5 text-ink-500">{{ $site->fullAddress() ?? 'Indirizzo non disponibile' }}</span>
                            </a>
                        @endforeach
                    </div>
                </aside>
            @endif

            <div id="mapLoadingState" class="pointer-events-none absolute inset-0 z-[600] flex items-center justify-center bg-ink-50/90 p-6 text-center backdrop-blur-sm">
                <div>
                    <div class="mx-auto h-8 w-8 animate-spin rounded-full border-2 border-brand-200 border-t-brand-600"></div>
                    <p class="mt-3 text-sm font-semibold text-ink-700">Caricamento mappa…</p>
                </div>
            </div>

            <div id="mapErrorState" class="absolute inset-0 z-[610] hidden items-center justify-center bg-ink-50 p-6 text-center">
                <div class="max-w-sm">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-critical-50 text-critical-600">
                        <x-icon name="map-pin" class="h-6 w-6" />
                    </div>
                    <p class="mt-3 text-sm font-semibold text-ink-800">Impossibile caricare la cartografia</p>
                    <p class="mt-1 text-xs text-ink-500">Controlla la connessione Internet e ricarica la pagina.</p>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>
    <script>
        (() => {
            const sites = @json($sitesPayload);
            const loadingState = document.getElementById('mapLoadingState');
            const errorState = document.getElementById('mapErrorState');
            const visibleCount = document.getElementById('visibleMarkerCount');
            const searchInput = document.getElementById('mapSearch');
            const statusSelect = document.getElementById('mapStatus');

            if (!window.L) {
                loadingState?.classList.add('hidden');
                errorState?.classList.remove('hidden');
                errorState?.classList.add('flex');
                return;
            }

            const map = L.map('customerSitesMap', {
                center: [@json($centerLat), @json($centerLng)],
                zoom: 9,
                zoomControl: false,
                scrollWheelZoom: true,
            });

            L.control.zoom({ position: 'bottomright' }).addTo(map);

            const standardLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);

            const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
                maxZoom: 19,
                attribution: 'Tiles &copy; Esri',
            });

            L.control.layers({
                'Mappa': standardLayer,
                'Satellite': satelliteLayer,
            }, {}, { position: 'bottomright' }).addTo(map);

            const markerLayer = typeof L.markerClusterGroup === 'function'
                ? L.markerClusterGroup({
                    showCoverageOnHover: false,
                    maxClusterRadius: 48,
                    spiderfyOnMaxZoom: true,
                    iconCreateFunction: (cluster) => L.divIcon({
                        html: `<div class="customer-map-cluster">${cluster.getChildCount()}</div>`,
                        className: '',
                        iconSize: [42, 42],
                    }),
                })
                : L.layerGroup();

            markerLayer.addTo(map);

            const records = sites
                .filter((site) => site.lat !== null && site.lng !== null)
                .map((site) => {
                    const hue = Math.round((site.customer_id * 137.508) % 360);
                    const color = `hsl(${hue} 70% 46%)`;
                    const icon = L.divIcon({
                        html: `<div class="customer-map-pin" style="background:${color}"></div>`,
                        className: '',
                        iconSize: [26, 34],
                        iconAnchor: [13, 32],
                        popupAnchor: [0, -30],
                    });
                    const marker = L.marker([site.lat, site.lng], { icon, title: site.customer_name });
                    const diagnosticsLink = site.diagnostics_url
                        ? `<a href="${site.diagnostics_url}" class="font-semibold text-success-700">Diagnostica</a>`
                        : '';
                    const navigationUrl = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${site.lat},${site.lng}`)}`;

                    marker.bindPopup(`
                        <div class="min-w-56">
                            <div class="flex items-start gap-2">
                                <span class="mt-1 h-3 w-3 shrink-0 rounded-full" style="background:${color}"></span>
                                <div>
                                    <p class="font-semibold text-slate-900">${escapeHtml(site.customer_name)}</p>
                                    <p class="text-sm font-medium text-slate-700">${escapeHtml(site.site_name)}</p>
                                </div>
                            </div>
                            <p class="mt-2 text-xs leading-5 text-slate-500">${escapeHtml(site.address)}</p>
                            <p class="mt-2 text-xs font-semibold text-slate-600">${escapeHtml(site.status_label)}</p>
                            <div class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-sm">
                                <a href="${site.client_url}" class="font-semibold text-info-700">Apri cliente</a>
                                ${diagnosticsLink}
                                <a href="${navigationUrl}" target="_blank" rel="noopener" class="font-semibold text-slate-600">Indicazioni</a>
                            </div>
                        </div>
                    `);

                    return {
                        site,
                        marker,
                        searchText: `${site.customer_name} ${site.site_name} ${site.address}`.toLocaleLowerCase('it'),
                    };
                });

            const matchesFilters = (record) => {
                const search = searchInput?.value.trim().toLocaleLowerCase('it') ?? '';
                const status = statusSelect?.value ?? '';

                return (search === '' || record.searchText.includes(search))
                    && (status === '' || record.site.status === status);
            };

            const visibleMarkers = () => records.filter(matchesFilters).map((record) => record.marker);

            const fitMarkers = (markers = visibleMarkers()) => {
                if (markers.length === 0) {
                    map.setView([40.851799, 14.268120], 9);
                    return;
                }

                if (markers.length === 1) {
                    map.setView(markers[0].getLatLng(), 15);
                    return;
                }

                map.fitBounds(L.featureGroup(markers).getBounds(), {
                    paddingTopLeft: [40, 100],
                    paddingBottomRight: [40, 40],
                    maxZoom: 14,
                });
            };

            const refreshMarkers = () => {
                markerLayer.clearLayers();
                const markers = visibleMarkers();
                markers.forEach((marker) => markerLayer.addLayer(marker));
                visibleCount.textContent = `${markers.length} ${markers.length === 1 ? 'sede' : 'sedi'}`;
                fitMarkers(markers);
            };

            let filterTimer;
            searchInput?.addEventListener('input', () => {
                window.clearTimeout(filterTimer);
                filterTimer = window.setTimeout(refreshMarkers, 180);
            });
            statusSelect?.addEventListener('change', refreshMarkers);
            document.getElementById('fitAllMarkers')?.addEventListener('click', () => fitMarkers());

            const unmappedPanel = document.getElementById('unmappedPanel');
            const showUnmappedPanel = (show) => {
                if (!unmappedPanel) return;

                if (show) {
                    unmappedPanel.classList.remove('hidden');
                    window.requestAnimationFrame(() => unmappedPanel.classList.remove('translate-x-full'));
                    return;
                }

                unmappedPanel.classList.add('translate-x-full');
                window.setTimeout(() => unmappedPanel.classList.add('hidden'), 300);
            };

            document.getElementById('toggleUnmapped')?.addEventListener('click', () => showUnmappedPanel(true));
            document.getElementById('closeUnmapped')?.addEventListener('click', () => showUnmappedPanel(false));

            map.whenReady(() => {
                refreshMarkers();
                loadingState?.classList.add('hidden');
                window.setTimeout(() => map.invalidateSize(), 0);
            });

            function escapeHtml(value) {
                return String(value ?? '').replace(/[&<>"']/g, (character) => ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;',
                })[character]);
            }
        })();
    </script>
@endpush
