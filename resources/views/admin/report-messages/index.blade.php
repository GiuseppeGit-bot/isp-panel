@extends('layouts.app')

@section('title', 'Testi report')

@section('content')

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-xl font-semibold tracking-tight text-ink-900">Testi report</h2>
            <p class="mt-1 text-sm text-ink-500">
                Ogni frase della Executive Dashboard dei report - Sintesi, Scorecard, Azioni consigliate, "Cosa è cambiato",
                intestazione, disclaimer - parte da un testo "di serie" e può essere personalizzata qui, senza toccare il
                codice. I segnaposto tra {parentesi graffe} vengono sostituiti automaticamente con i dati veri del report
                (es. {coverage} diventa "78,6%") - lasciali intatti quando modifichi una frase.
            </p>
        </div>
        @if ($messages->flatten(1)->contains('is_customized', true))
            <form method="POST" action="{{ route('admin.report-messages.reset-all') }}" onsubmit="return confirm('Riportare TUTTI i testi ai valori di fabbrica? Ogni personalizzazione fatta finora andrà persa.')">
                @csrf
                @method('DELETE')
                <button class="shrink-0 rounded-xl border border-critical-600/25 px-4 py-2 text-sm font-medium text-critical-700 transition hover:bg-critical-50">
                    Ripristina valori di fabbrica
                </button>
            </form>
        @endif
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl bg-success-50 px-4 py-3 text-sm font-medium text-success-700">{{ session('status') }}</div>
    @endif

    <div class="space-y-8">
        @foreach ($messages as $category => $items)
            <section class="rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
                <div class="border-b border-ink-100 px-5 py-4">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-ink-700">{{ ucfirst(str_replace('_', ' ', $category)) }}</h3>
                </div>
                <div class="divide-y divide-ink-100">
                    @foreach ($items as $item)
                        <div class="px-5 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <code class="text-xs text-ink-500">{{ $item['key'] }}</code>
                                @if ($item['is_customized'])
                                    <span class="wf-badge bg-brand-50 text-brand-700">
                                        Personalizzato{{ $item['updated_by'] ? ' · '.$item['updated_by'] : '' }}{{ $item['updated_at'] ? ' · '.$item['updated_at']->format('d/m/Y H:i') : '' }}
                                    </span>
                                @else
                                    <span class="wf-badge bg-ink-100 text-ink-500">Di serie</span>
                                @endif
                            </div>
                            <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-start">
                                <form method="POST" action="{{ route('admin.report-messages.update', $item['key']) }}" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-start">
                                    @csrf
                                    @method('PUT')
                                    <textarea
                                        name="content"
                                        rows="2"
                                        class="block w-full flex-1 rounded-xl border border-ink-200 px-3 py-2 text-sm"
                                    >{{ old('content', $item['content']) }}</textarea>
                                    <button class="shrink-0 rounded-lg bg-brand-600 px-3 py-2 text-xs font-semibold text-white">Salva</button>
                                </form>
                                @if ($item['is_customized'])
                                    <form method="POST" action="{{ route('admin.report-messages.reset', $item['key']) }}" onsubmit="return confirm('Tornare al testo di serie?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="shrink-0 rounded-lg border border-ink-200 px-3 py-2 text-xs font-medium text-ink-600 hover:bg-ink-50">Ripristina</button>
                                    </form>
                                @endif
                            </div>
                            @if ($item['is_customized'])
                                <p class="mt-1.5 text-xs text-ink-400">Di serie: {{ $item['default'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

@endsection
