@extends('layouts.app')

@section('title', 'Report Zabbix '.$report->period_start->format('m/Y').' - '.$customer->name)

@section('content')
    @php
        $networkClasses = [
            'green' => 'bg-success-50 text-success-700',
            'yellow' => 'bg-warning-50 text-warning-700',
            'red' => 'bg-critical-50 text-critical-700',
            // Collegamento WiFi (richiesto esplicitamente, 17/09/2026): mai
            // verde/giallo/rosso in base a una soglia Mbps - il WiFi ha un
            // colore proprio, distinto, perché non è confrontabile con le
            // soglie pensate per un collegamento cablato.
            'blue' => 'bg-brand-50 text-brand-700',
            'unknown' => 'bg-ink-100 text-ink-600',
        ];

        // Colonna "Aggiornamenti" (richiesto esplicitamente, 17/09/2026):
        // rosso = almeno un aggiornamento critico/importante, arancione =
        // solo facoltativi, verde = nessuno in sospeso.
        $updatesClasses = [
            'green' => 'bg-success-50 text-success-700',
            'orange' => 'bg-orange-50 text-orange-700',
            'red' => 'bg-critical-50 text-critical-700',
            'unknown' => 'bg-ink-100 text-ink-600',
        ];
        $updatesLabels = [
            'green' => 'Aggiornato',
            'orange' => 'Facoltativi',
            'red' => 'Da aggiornare',
            // "Dati non disponibili al momento della scansione" (richiesto
            // esplicitamente, 17/09/2026): un dato vuoto perché lo
            // snapshot non l'ha ricevuto, non perché "non configurato" -
            // stessa convenzione già usata altrove nel gestionale per
            // questo esatto caso.
            'unknown' => 'Dati non disponibili al momento della scansione',
        ];

        $scoreClass = fn (?int $score): string => match (true) {
            $score === null => 'bg-ink-100 text-ink-500',
            $score >= 4 => 'bg-success-50 text-success-700',
            $score === 3 => 'bg-warning-50 text-warning-700',
            default => 'bg-critical-50 text-critical-700',
        };

        $formatHours = function (array $pc): array {
            $hours = data_get($pc, 'active_unlocked_hours');

            if ($hours === null) {
                return ['label' => 'Dato non disponibile', 'hint' => 'Configura eventi lock/unlock 4800/4801 in Zabbix.'];
            }

            if ((float) $hours >= 700) {
                return ['label' => $hours.' h stimate', 'hint' => 'Dato parziale: mancano eventi lock/unlock affidabili.'];
            }

            return ['label' => $hours.' h', 'hint' => null];
        };

        $pcs = collect(data_get($report->content, 'pcs', []));
        $completePcs = $pcs->filter(fn (array $pc): bool => data_get($pc, 'data_quality.status', 'complete') === 'complete')->values();
        $incompletePcs = $pcs->reject(fn (array $pc): bool => data_get($pc, 'data_quality.status', 'complete') === 'complete')->values();
    @endphp

    <a href="{{ route('monitoring-reports.index', $customer) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna ai report Zabbix
    </a>

    <div class="mb-6 rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-600">{{ $customer->name }}</p>
                <h2 class="mt-1 text-xl font-semibold text-ink-900">Report Zabbix {{ $report->period_start->format('m/Y') }}</h2>
                <p class="mt-1 text-sm text-ink-500">
                    Generato il {{ $report->prepared_at?->format('d/m/Y H:i') ?? '-' }} · stato {{ $report->status }}
                </p>
                <a href="{{ route('monitoring-reports.preview', [$customer, $report]) }}" class="mt-4 inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                    <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z" stroke="currentColor" stroke-width="1.8"/></svg>
                    Anteprima report
                </a>
            </div>
            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl border border-ink-100 px-4 py-3">
                    <p class="text-lg font-semibold text-ink-900">{{ data_get($report->content, 'totals.pcs', 0) }}</p>
                    <p class="text-xs text-ink-500">PC</p>
                </div>
                <div class="rounded-xl border border-ink-100 px-4 py-3">
                    <p class="text-lg font-semibold text-critical-700">{{ data_get($report->content, 'totals.forced_logouts', 0) }}</p>
                    <p class="text-xs text-ink-500">Forzati</p>
                </div>
                <div class="rounded-xl border border-ink-100 px-4 py-3">
                    <p class="text-lg font-semibold text-success-700">{{ data_get($report->content, 'totals.voluntary_logouts', 0) }}</p>
                    <p class="text-xs text-ink-500">Volontari</p>
                </div>
            </div>
        </div>
    </div>

    <div class="mb-6 overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
        <div class="border-b border-ink-100 px-5 py-4">
            <h3 class="text-sm font-semibold text-ink-900">Report PC</h3>
            <p class="text-xs text-ink-500">Utente abituale, hostname tecnico e controlli principali raccolti da Zabbix.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead>
                    <tr class="border-b border-ink-100 bg-ink-50/70 text-xs font-semibold uppercase tracking-wide text-ink-500">
                        <th class="px-5 py-3">Nome PC</th>
                        <th class="px-5 py-3">Punteggio</th>
                        <th class="px-5 py-3">Aggiornamenti</th>
                        <th class="px-5 py-3">Rete</th>
                        <th class="px-5 py-3">Ore attive</th>
                        <th class="px-5 py-3">Logout</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($completePcs as $pc)
                        @php
                            $displayName = $pc['technical_hostname'] ?? 'PC sconosciuto';
                            $networkStatus = data_get($pc, 'network.status', 'unknown');
                            $forcedLogoutCount = (int) data_get($pc, 'logouts.forced_count', 0);
                            $voluntaryLogoutCount = (int) data_get($pc, 'logouts.voluntary_count', 0);
                            $hours = $formatHours($pc);
                            $updatesStatus = data_get($pc, 'updates.status', 'unknown');
                            $pendingUpdates = data_get($pc, 'updates.items', []);
                        @endphp
                        <tr x-data="{ open: false, updatesOpen: false, hoursOpen: false }" class="hover:bg-ink-50/60">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-ink-900">{{ $displayName }}</p>
                                @if (filled($pc['habitual_user'] ?? null))
                                    <p class="text-xs text-ink-500">Utente: {{ $pc['habitual_user'] }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex h-8 w-8 items-center justify-center rounded-full text-sm font-bold {{ $scoreClass(isset($pc['score']) ? (int) $pc['score'] : null) }}">
                                    {{ $pc['score'] ?? '-' }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="wf-badge {{ $updatesClasses[$updatesStatus] ?? $updatesClasses['unknown'] }}">
                                    {{ $updatesLabels[$updatesStatus] ?? $updatesLabels['unknown'] }}
                                </span>
                                @if (count($pendingUpdates) > 0)
                                    <button type="button" @click="updatesOpen = ! updatesOpen" class="mt-1 block text-xs font-medium text-brand-600 hover:underline">
                                        {{ count($pendingUpdates) }} da installare - dettagli
                                    </button>
                                    <div x-show="updatesOpen" x-cloak class="mt-2 max-w-xs rounded-xl border border-ink-100 bg-ink-50/70 p-3">
                                        <ul class="space-y-1.5 text-xs text-ink-600">
                                            @foreach ($pendingUpdates as $update)
                                                <li>
                                                    <p class="font-medium text-ink-800">{{ $update['title'] ?? 'Aggiornamento senza titolo' }}</p>
                                                    <p class="text-ink-500">
                                                        {{ $update['severity'] ?? 'Facoltativo' }}
                                                        @if (filled($update['kb'] ?? null))
                                                            · KB{{ $update['kb'] }}
                                                        @endif
                                                    </p>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="wf-badge {{ $networkClasses[$networkStatus] ?? $networkClasses['unknown'] }}">
                                    {{ data_get($pc, 'network.negotiated_speed', 'Dato non disponibile') }}
                                </span>
                                @if (filled(data_get($pc, 'network.detail')))
                                    <p class="mt-1 max-w-xs text-xs text-ink-500">{{ data_get($pc, 'network.detail') }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                @php $dailyHours = data_get($pc, 'active_unlocked_hours_daily', []); @endphp
                                @if (count($dailyHours) > 0)
                                    <button type="button" @click="hoursOpen = ! hoursOpen" class="font-medium text-ink-800 hover:underline">
                                        {{ $hours['label'] }}
                                    </button>
                                @else
                                    <p class="font-medium text-ink-800">{{ $hours['label'] }}</p>
                                @endif
                                @if ($hours['hint'])
                                    <p class="mt-1 text-xs text-warning-700">{{ $hours['hint'] }}</p>
                                @endif
                                @if (count($dailyHours) > 0)
                                    <div x-show="hoursOpen" x-cloak class="mt-2 max-h-64 max-w-xs overflow-y-auto rounded-xl border border-ink-100 bg-ink-50/70 p-3">
                                        <table class="w-full text-xs">
                                            <thead>
                                                <tr class="text-ink-500">
                                                    <th class="pb-1 text-left font-medium">Giorno</th>
                                                    <th class="pb-1 text-right font-medium">Ore</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-ink-100">
                                                @foreach ($dailyHours as $day)
                                                    <tr>
                                                        <td class="py-1 text-ink-700">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d/m/Y') }}</td>
                                                        <td class="py-1 text-right font-medium text-ink-800">{{ $day['hours'] }} h</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="wf-badge {{ $forcedLogoutCount > 0 ? 'bg-critical-50 text-critical-700' : 'bg-success-50 text-success-700' }}">
                                        {{ $forcedLogoutCount }} forzati
                                    </span>
                                    <span class="wf-badge bg-ink-100 text-ink-700">{{ $voluntaryLogoutCount }} volontari</span>
                                    @if (count(data_get($pc, 'logouts.items', [])) > 0)
                                        <button type="button" @click="open = ! open" class="text-xs font-medium text-brand-600 hover:underline">
                                            Dettagli
                                        </button>
                                    @endif
                                </div>
                                @if (count(data_get($pc, 'logouts.items', [])) > 0)
                                    <div x-show="open" x-cloak class="mt-3 rounded-xl border border-ink-100 bg-ink-50/70 p-3">
                                        <ul class="space-y-1 text-xs text-ink-600">
                                            @foreach (data_get($pc, 'logouts.items', []) as $logout)
                                                <li class="flex justify-between gap-3">
                                                    <span class="{{ $logout['type'] === 'forced' ? 'font-semibold text-critical-700' : 'text-success-700' }}">
                                                        {{ \Illuminate\Support\Carbon::parse($logout['time'])->format('d/m/Y H:i') }}
                                                    </span>
                                                    <span class="{{ $logout['type'] === 'forced' ? 'font-semibold text-critical-700' : 'text-success-700' }}">
                                                        {{ $logout['type'] === 'forced' ? 'Forzato' : 'Volontario' }}
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">
                                Nessun PC trovato nei dati Zabbix del periodo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($incompletePcs->isNotEmpty())
        <div class="mb-6 overflow-hidden rounded-2xl border border-warning-100 bg-white shadow-sm shadow-ink-900/5">
            <div class="border-b border-warning-100 bg-warning-50/60 px-5 py-4">
                <h3 class="text-sm font-semibold text-warning-900">PC con dati parziali o mancanti</h3>
                <p class="text-xs text-warning-800">Questi PC sono separati dal report principale perché Zabbix non ha raccolto tutti i dati necessari.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-warning-100 bg-warning-50 text-xs font-semibold uppercase tracking-wide text-warning-800">
                            <th class="px-5 py-3">Nome PC</th>
                            <th class="px-5 py-3">Stato dati</th>
                            <th class="px-5 py-3">Motivo</th>
                            <th class="px-5 py-3">Aggiornamenti</th>
                            <th class="px-5 py-3">Rete</th>
                            <th class="px-5 py-3">Ore attive</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-warning-100">
                        @foreach ($incompletePcs as $pc)
                            @php
                                $displayName = $pc['technical_hostname'] ?? 'PC sconosciuto';
                                $networkStatus = data_get($pc, 'network.status', 'unknown');
                                $updatesStatus = data_get($pc, 'updates.status', 'unknown');
                                $hours = $formatHours($pc);
                                $qualityStatus = data_get($pc, 'data_quality.status', 'partial');
                                $qualityLabel = data_get($pc, 'data_quality.label', $qualityStatus === 'unavailable' ? 'Dati non disponibili' : 'Dati parziali');
                                $qualityReasons = data_get($pc, 'data_quality.reasons', []);
                            @endphp
                            <tr class="bg-warning-50/20">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-ink-900">{{ $displayName }}</p>
                                    @if (filled($pc['habitual_user'] ?? null))
                                        <p class="text-xs text-ink-500">Utente: {{ $pc['habitual_user'] }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge {{ $qualityStatus === 'unavailable' ? 'bg-ink-100 text-ink-600' : 'bg-warning-50 text-warning-700' }}">
                                        {{ $qualityLabel }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    @if (count($qualityReasons) > 0)
                                        <ul class="space-y-1 text-xs text-ink-600">
                                            @foreach ($qualityReasons as $reason)
                                                <li>{{ $reason }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="text-xs text-ink-500">Dati incompleti.</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge {{ $updatesClasses[$updatesStatus] ?? $updatesClasses['unknown'] }}">
                                        {{ $updatesLabels[$updatesStatus] ?? $updatesLabels['unknown'] }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="wf-badge {{ $networkClasses[$networkStatus] ?? $networkClasses['unknown'] }}">
                                        {{ data_get($pc, 'network.negotiated_speed', 'Dato non disponibile') }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5">
                                    <p class="font-medium text-ink-800">{{ $hours['label'] }}</p>
                                    @if ($hours['hint'])
                                        <p class="mt-1 text-xs text-warning-700">{{ $hours['hint'] }}</p>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="rounded-2xl border border-warning-100 bg-warning-50/60 p-5 text-sm text-warning-800">
        <h3 class="font-semibold text-warning-900">Dati da completare</h3>
        <p class="mt-1">
            Aggiornamenti Windows e ore sbloccate diventano precisi solo quando Zabbix raccoglie gli item/eventi dedicati:
            Windows Update, lock/unlock 4800/4801 e marker WifireGPO 999.
        </p>
    </div>
@endsection
