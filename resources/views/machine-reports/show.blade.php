@extends('layouts.app')

@section('title', 'Report agente')

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="mb-5 inline-flex text-sm font-medium text-brand-600 hover:underline">Torna a {{ $customer->name }}</a>

    <div class="space-y-5">
        <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-ink-900">{{ $machine->hostname ?: $machine->machine_id }}</h2>
                    <p class="mt-1 text-sm text-ink-500">
                        Report {{ $report->generated_at?->timezone('Europe/Rome')->format('d/m/Y H:i:s') ?? '#'.$report->id }}
                        ·
                        <span @class([
                            'font-semibold' => true,
                            'text-critical-700' => $report->severity === 'critical',
                            'text-warning-700' => $report->severity === 'warning',
                            'text-success-700' => in_array($report->severity, ['ok', null], true),
                        ])>{{ match ($report->severity) { 'critical' => 'Critico', 'warning' => 'Warning', default => $report->status } }}</span>
                    </p>
                </div>
                @if (filled(data_get($report->payload, 'report_html')))
                    <a href="{{ route('clients.machines.reports.html', [$customer, $machine, $report]) }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Scarica report HTML</a>
                @endif
            </div>

            {{-- Motivo dell'alert (es. "24 accessi interattivi falliti nel
                 periodo.") in chiaro invece che dentro il JSON del
                 riepilogo - è il testo che finisce anche nella notifica. --}}
            @php($activityAlerts = collect(data_get($report->summary, 'activity_alerts', []))->filter())
            @if ($activityAlerts->isNotEmpty())
                <ul class="mt-4 space-y-1.5">
                    @foreach ($activityAlerts as $alert)
                        <li class="rounded-xl bg-warning-50 px-3 py-2 text-sm text-warning-800">{{ $alert }}</li>
                    @endforeach
                </ul>
            @endif
        </div>

        @if ($html !== null)
            {{-- Stessa tabella "Salute PC" del report mensile, per QUESTO
                 singolo invio - chi arriva da una notifica ("Report
                 macchina critico") non deve più leggere JSON grezzo per
                 capire cosa è successo. --}}
            <article class="report-editor overflow-hidden rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                <div class="tiptap">
                    {!! $html !!}
                </div>
            </article>

            <article class="report-editor overflow-hidden rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                <div class="tiptap">
                    @include('monitoring-reports.partials.presence-by-user', ['presence' => $presence])
                </div>
            </article>
        @else
            <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
                <h3 class="text-sm font-semibold text-ink-900">Riepilogo</h3>
                <p class="mt-2 text-sm text-ink-500">Questo report non ha un formato dettagliato riconosciuto (non arriva dall'agente Windows) - sotto il dato grezzo così com'è arrivato.</p>
            </div>
        @endif

        {{-- JSON grezzo non più la vista principale - resta disponibile per
             chi lo vuole davvero (debug, supporto), chiuso di default. --}}
        <details class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
            <summary class="cursor-pointer text-sm font-semibold text-ink-900">Dati grezzi (avanzato)</summary>
            <pre class="mt-4 max-h-80 overflow-auto rounded-xl bg-ink-950 p-4 text-xs text-white">{{ json_encode($report->summary ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            <pre class="mt-4 max-h-[40rem] overflow-auto rounded-xl bg-ink-950 p-4 text-xs text-white">{{ json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        </details>
    </div>
@endsection
