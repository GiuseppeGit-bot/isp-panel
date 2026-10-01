@extends('layouts.app')

@section('title', 'Dashboard NOC')

@push('head')<meta http-equiv="refresh" content="60">@endpush

@php
    $levelClass = ['ok' => 'bg-success-500', 'warning' => 'bg-warning-500', 'critical' => 'bg-critical-500'];
@endphp

@section('content')
    <div class="mb-6"><h2 class="text-xl font-semibold tracking-tight text-ink-900">Network Operations Center</h2><p class="mt-1 text-sm text-ink-500">Allarmi, ticket e risorse IP in un colpo d'occhio · si aggiorna ogni minuto.</p></div>

    <div class="grid gap-4 md:grid-cols-3">
        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Allarmi</h3>
            <div class="mt-3 flex gap-6 text-center">
                <div><p class="text-3xl font-semibold text-critical-600">{{ $alerts['critical'] }}</p><p class="text-xs text-ink-500">critici</p></div>
                <div><p class="text-3xl font-semibold text-warning-600">{{ $alerts['warning'] }}</p><p class="text-xs text-ink-500">warning</p></div>
                <div><p class="text-3xl font-semibold text-ink-700">{{ $alerts['info'] }}</p><p class="text-xs text-ink-500">info</p></div>
            </div>
            <p class="mt-3 rounded-lg px-3 py-1.5 text-xs {{ $alerts['last_sync']['stale'] ? 'bg-warning-50 text-warning-800' : 'bg-ink-50 text-ink-500' }}">
                @if ($alerts['last_sync']['at']) Sync Zabbix: {{ $alerts['last_sync']['at']->timezone(config('app.timezone'))->format('d/m H:i') }}@if ($alerts['last_sync']['stale']) — non aggiornata @endif @if ($alerts['last_sync']['failed_sites'] > 0) · {{ $alerts['last_sync']['failed_sites'] }} sedi non raggiungibili @endif
                @else Sync Zabbix mai eseguita @endif
            </p>
            <ul class="mt-4 space-y-1 text-sm">@forelse ($alerts['recent'] as $alert)<li class="truncate"><span class="font-medium">{{ $alert->customer?->name ?? 'Sistema' }}</span> · {{ $alert->title }}</li>@empty<li class="text-ink-500">Nessun allarme aperto.</li>@endforelse</ul>
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Ticket</h3>
            @if (! $tickets['configured'])
                <p class="mt-3 text-sm text-ink-500">Zammad non configurato.</p>
            @elseif (! $tickets['available'])
                <p class="mt-3 text-sm text-warning-700">Zammad non raggiungibile e nessun dato salvato.</p>
            @else
                @if ($tickets['stale'])<p class="mt-2 rounded-lg bg-warning-50 px-3 py-1.5 text-xs text-warning-800">Dati aggiornati al {{ $tickets['fetched_at']?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>@endif
                <div class="mt-3 flex gap-6 text-center">
                    <div><p class="text-3xl font-semibold text-ink-900">{{ $tickets['open'] }}</p><p class="text-xs text-ink-500">aperti</p></div>
                    <div><p class="text-3xl font-semibold text-critical-600">{{ $tickets['unresolved'] }}</p><p class="text-xs text-ink-500">insoluti &gt; {{ \App\Services\NocSnapshotService::STALE_TICKET_HOURS }}h</p></div>
                </div>
                <ul class="mt-4 space-y-1 text-sm text-ink-600">@foreach ($tickets['by_priority'] as $priority => $count)<li>{{ $priority }}: <strong>{{ $count }}</strong></li>@endforeach</ul>
            @endif
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">IPAM</h3>
            <p class="mt-3 text-sm text-ink-600"><strong>{{ $ipam['totals']['assigned'] }}</strong> assegnati · <strong>{{ $ipam['totals']['reserved'] }}</strong> riservati · <strong>{{ $ipam['totals']['free'] }}</strong> liberi su {{ $ipam['totals']['total'] }}</p>
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
        <h3 class="font-semibold text-ink-900">Utilizzo pool IP</h3>
        <div class="mt-4 space-y-3">
            @forelse ($ipam['pools'] as $pool)
                <div>
                    <div class="flex justify-between text-sm"><span class="font-mono">{{ $pool['cidr'] }} <span class="font-sans text-ink-500">· {{ $pool['pool'] }}</span></span><span>{{ $pool['assigned'] + $pool['reserved'] }}/{{ $pool['total'] }} ({{ $pool['percent'] }}%)</span></div>
                    <div class="mt-1 h-2 rounded-full bg-ink-100"><div class="h-2 rounded-full {{ $levelClass[$pool['level']] }}" style="width: {{ $pool['percent'] }}%"></div></div>
                </div>
            @empty
                <p class="text-sm text-ink-500">Nessuna subnet censita.</p>
            @endforelse
        </div>
    </section>
@endsection
