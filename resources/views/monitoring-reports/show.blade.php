@extends('layouts.app')

@section('title', 'Report Zabbix '.$report->period_start->format('m/Y').' - '.$customer->name)

@section('content')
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
            <h3 class="text-sm font-semibold text-ink-900">PC rilevati</h3>
            <p class="text-xs text-ink-500">Hostname tecnico, utente abituale e indicatori principali.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead>
                    <tr class="border-b border-ink-100 bg-ink-50/70 text-xs font-semibold uppercase tracking-wide text-ink-500">
                        <th class="px-5 py-3">Nome PC</th>
                        <th class="px-5 py-3">Punteggio</th>
                        <th class="px-5 py-3">Aggiornamenti</th>
                        <th class="px-5 py-3">Rete</th>
                        <th class="px-5 py-3">Ore</th>
                        <th class="px-5 py-3">Logout</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse (data_get($report->content, 'pcs', []) as $pc)
                        <tr class="hover:bg-ink-50/60">
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-ink-900">{{ $pc['habitual_user'] ?? 'N/D' }}</p>
                                <p class="text-xs text-ink-500">{{ $pc['technical_hostname'] ?? '-' }}</p>
                            </td>
                            <td class="px-5 py-3.5 font-semibold text-ink-800">{{ $pc['score'] ?? '-' }}</td>
                            <td class="px-5 py-3.5 text-ink-600">{{ data_get($pc, 'updates.status', 'unknown') }}</td>
                            <td class="px-5 py-3.5">
                                <span class="wf-badge bg-ink-100 text-ink-700">{{ data_get($pc, 'network.negotiated_speed', 'N/D') }}</span>
                            </td>
                            <td class="px-5 py-3.5 text-ink-600">{{ $pc['active_unlocked_hours'] ?? 'N/D' }}</td>
                            <td class="px-5 py-3.5 text-ink-600">
                                {{ data_get($pc, 'logouts.forced_count', 0) }} forzati / {{ data_get($pc, 'logouts.voluntary_count', 0) }} volontari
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

    <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="mb-4 text-sm font-semibold text-ink-900">Anteprima HTML</h3>
        <div class="report-editor">
            <div class="tiptap">
                {!! $report->html !!}
            </div>
        </div>
    </div>
@endsection
