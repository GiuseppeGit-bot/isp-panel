@extends('layouts.app')

@section('title', 'Dashboard NOC')

@push('head')<meta http-equiv="refresh" content="60">@endpush

@php
    $levelClass = ['ok' => 'bg-sev-ok', 'warning' => 'bg-sev-warning', 'critical' => 'bg-sev-critical'];
    $syncStale = $alerts['last_sync']['stale'];
    $maxPriority = max(1, collect($tickets['by_priority'] ?? [])->max() ?? 1);
@endphp

@section('content')
    {{-- Stile "dashboard Zabbix": widget con barra del titolo, blocchi colorati per gravità, tabelle dense --}}
    <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
        <div>
            <h2 class="text-xl font-light text-ink-800">Network Operations Center</h2>
            <p class="text-sm text-ink-500">Allarmi, ticket e risorse IP in un colpo d'occhio · si aggiorna ogni minuto.</p>
        </div>
        <p class="flex items-center gap-2 text-xs text-ink-500">
            <span class="h-2 w-2 rounded-full {{ $syncStale ? 'bg-sev-warning' : 'bg-sev-ok' }}" aria-hidden="true"></span>
            Aggiornato alle {{ now()->timezone(config('app.timezone'))->format('H:i') }}
        </p>
    </div>

    {{-- Problemi per gravità --}}
    <section class="border border-ink-200 bg-white" aria-label="Problemi per gravità">
        <header class="border-b border-ink-200 px-4 py-2.5"><h3 class="text-sm font-semibold text-ink-800">Problemi per gravità</h3></header>
        <div class="grid grid-cols-3 gap-px bg-ink-200">
            <div class="bg-sev-critical px-4 py-5 text-center text-white"><p class="text-4xl font-semibold leading-none">{{ $alerts['critical'] }}</p><p class="mt-2 text-xs font-medium uppercase tracking-wide">Critici</p></div>
            <div class="bg-sev-warning px-4 py-5 text-center text-white"><p class="text-4xl font-semibold leading-none">{{ $alerts['warning'] }}</p><p class="mt-2 text-xs font-medium uppercase tracking-wide">Warning</p></div>
            <div class="bg-sev-info px-4 py-5 text-center text-white"><p class="text-4xl font-semibold leading-none">{{ $alerts['info'] }}</p><p class="mt-2 text-xs font-medium uppercase tracking-wide">Info</p></div>
        </div>
    </section>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        {{-- Tabella problemi --}}
        <section class="border border-ink-200 bg-white lg:col-span-2" aria-label="Problemi">
            <header class="flex items-center justify-between border-b border-ink-200 px-4 py-2.5">
                <h3 class="text-sm font-semibold text-ink-800">Problemi</h3>
                <span class="text-xs text-ink-500">{{ $alerts['total'] }} aperti</span>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[520px] text-left text-sm">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr><th class="px-4 py-2">Ora</th><th class="px-4 py-2">Gravità</th><th class="px-4 py-2">Cliente</th><th class="px-4 py-2">Problema</th><th class="px-4 py-2">Durata</th></tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($alerts['recent'] as $alert)
                            <tr class="hover:bg-brand-50/70">
                                <td class="whitespace-nowrap px-4 py-2 text-ink-500">{{ $alert->detected_at?->timezone(config('app.timezone'))->format('d/m H:i') }}</td>
                                <td class="px-4 py-2"><span class="inline-block rounded-sm px-2 py-0.5 text-xs font-semibold text-white {{ $alert->severity === 'critical' ? 'bg-sev-critical' : 'bg-sev-warning' }}">{{ $alert->severity === 'critical' ? 'Critico' : 'Warning' }}</span></td>
                                <td class="px-4 py-2 font-medium text-ink-800">{{ $alert->customer?->name ?? 'Sistema' }}</td>
                                <td class="max-w-xs truncate px-4 py-2 text-ink-700">{{ $alert->title }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-ink-500">{{ $alert->detected_at?->diffForHumans(null, true) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-ink-500">Nessun allarme aperto.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Informazioni di sistema --}}
        <section class="border border-ink-200 bg-white" aria-label="Stato del sistema">
            <header class="border-b border-ink-200 px-4 py-2.5"><h3 class="text-sm font-semibold text-ink-800">Stato del sistema</h3></header>
            <table class="w-full text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr><th class="px-4 py-2">Parametro</th><th class="px-4 py-2">Valore</th></tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    <tr>
                        <td class="px-4 py-2 text-ink-600">Sync Zabbix</td>
                        <td class="px-4 py-2">
                            @if ($alerts['last_sync']['at'])
                                <span class="font-medium first-letter:uppercase {{ $syncStale ? 'text-warning-700' : 'text-success-700' }}">{{ $syncStale ? 'non aggiornata' : 'aggiornata' }}</span>
                                <span class="block text-xs text-ink-500">{{ $alerts['last_sync']['at']->timezone(config('app.timezone'))->format('d/m H:i') }}</span>
                            @else
                                <span class="font-medium text-warning-700">Mai eseguita</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="px-4 py-2 text-ink-600">Sedi non raggiungibili</td>
                        <td class="px-4 py-2 font-medium {{ $alerts['last_sync']['failed_sites'] > 0 ? 'text-critical-600' : 'text-ink-800' }}">{{ $alerts['last_sync']['failed_sites'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-2 text-ink-600">Ticket aperti</td>
                        <td class="px-4 py-2 font-medium text-ink-800">
                            @if (! $tickets['configured'])<span class="font-normal text-ink-500">Zammad non configurato</span>
                            @elseif (! $tickets['available'])<span class="font-normal text-warning-700">non raggiungibile</span>
                            @else{{ $tickets['open'] }}@endif
                        </td>
                    </tr>
                    <tr>
                        <td class="px-4 py-2 text-ink-600">Ticket insoluti &gt; {{ \App\Services\NocSnapshotService::STALE_TICKET_HOURS }}h</td>
                        <td class="px-4 py-2 font-medium {{ ($tickets['unresolved'] ?? 0) > 0 ? 'text-critical-600' : 'text-ink-800' }}">{{ $tickets['unresolved'] ?? 0 }}</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-2 text-ink-600">IP assegnati</td>
                        <td class="px-4 py-2 font-medium text-ink-800">{{ $ipam['totals']['assigned'] }} / {{ $ipam['totals']['total'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-4 py-2 text-ink-600">IP liberi</td>
                        <td class="px-4 py-2 font-medium text-ink-800">{{ $ipam['totals']['free'] }}<span class="ml-1 font-normal text-ink-500">· {{ $ipam['totals']['reserved'] }} riservati</span></td>
                    </tr>
                </tbody>
            </table>
            @if ($tickets['configured'] && $tickets['available'] && $tickets['stale'])
                <p class="border-t border-ink-100 bg-warning-50 px-4 py-2 text-xs text-warning-800">Ticket aggiornati al {{ $tickets['fetched_at']?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
            @endif
        </section>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        {{-- Ticket per priorità --}}
        <section class="border border-ink-200 bg-white" aria-label="Ticket per priorità">
            <header class="border-b border-ink-200 px-4 py-2.5"><h3 class="text-sm font-semibold text-ink-800">Ticket aperti per priorità</h3></header>
            <div class="space-y-3 p-4">
                @if (! $tickets['configured'] || ! $tickets['available'])
                    <p class="text-sm text-ink-500">Dati ticket non disponibili.</p>
                @else
                    @forelse ($tickets['by_priority'] as $priority => $count)
                        <div>
                            <div class="flex justify-between text-sm"><span class="text-ink-700">{{ $priority }}</span><span class="font-semibold text-ink-800">{{ $count }}</span></div>
                            <div class="mt-1 h-2 bg-ink-100"><div class="h-2 bg-sev-info" style="width: {{ round($count / $maxPriority * 100) }}%"></div></div>
                        </div>
                    @empty
                        <p class="text-sm text-ink-500">Nessun ticket aperto.</p>
                    @endforelse
                @endif
            </div>
        </section>

        {{-- Utilizzo pool IP --}}
        <section class="border border-ink-200 bg-white lg:col-span-2" aria-label="Utilizzo pool IP">
            <header class="border-b border-ink-200 px-4 py-2.5"><h3 class="text-sm font-semibold text-ink-800">Utilizzo pool IP</h3></header>
            <div class="space-y-3 p-4">
                @forelse ($ipam['pools'] as $pool)
                    <div>
                        <div class="flex justify-between text-sm"><span class="font-mono">{{ $pool['cidr'] }} <span class="font-sans text-ink-500">· {{ $pool['pool'] }}</span></span><span class="text-ink-700">{{ $pool['assigned'] + $pool['reserved'] }}/{{ $pool['total'] }} ({{ $pool['percent'] }}%)</span></div>
                        <div class="mt-1 h-2 bg-ink-100"><div class="h-2 {{ $levelClass[$pool['level']] }}" style="width: {{ $pool['percent'] }}%"></div></div>
                    </div>
                @empty
                    <p class="text-sm text-ink-500">Nessuna subnet censita.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
