@extends('layouts.app')

@section('title', 'Preventivi '.$customer->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600">← Torna al cliente</a>
    <h2 class="mt-4 text-xl font-semibold text-ink-900">Preventivi: {{ $customer->name }}</h2>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    @can('documents.create')
        @if ($sites->isEmpty())
            <p class="mt-6 rounded-2xl border border-ink-100 bg-white p-5 text-sm text-ink-500">Nessuna sede per questo cliente: creane una prima di generare un preventivo.</p>
        @else
            <form method="POST" action="{{ route('quotes.store', $customer) }}" class="mt-6 grid gap-3 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm md:grid-cols-3">
                @csrf
                <select name="customer_site_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Sede</option>@foreach($sites as $site)<option value="{{ $site->id }}" @selected(old('customer_site_id') == $site->id)>{{ $site->name }}</option>@endforeach</select>
                <select name="document_template_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Template</option>@foreach($templates as $template)<option value="{{ $template->id }}" @selected(old('document_template_id') == $template->id)>{{ $template->name }}</option>@endforeach</select>
                <select name="service_plan_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Piano/offerta</option>@foreach($servicePlans as $plan)<option value="{{ $plan->id }}" @selected(old('service_plan_id') == $plan->id)>{{ $plan->name }} — {{ $plan->service_type }}</option>@endforeach</select>
                <input name="setup_price" type="number" step="0.01" min="0" value="{{ old('setup_price') }}" placeholder="Contributo attivazione (€)" class="rounded-xl border border-ink-200 p-2.5">
                <input name="valid_until" type="date" value="{{ old('valid_until') }}" placeholder="Valido fino al" class="rounded-xl border border-ink-200 p-2.5">
                <input name="notes" value="{{ old('notes') }}" placeholder="Note" class="rounded-xl border border-ink-200 p-2.5">
                <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white md:col-span-3">Genera preventivo</button>
            </form>
        @endif
    @endcan

    <div class="mt-6 space-y-4">
        @forelse ($documents as $document)
            <div class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
                <h3 class="font-semibold text-ink-900">{{ $document->title }}</h3>
                <table class="mt-4 w-full text-left text-sm">
                    <thead class="text-ink-500"><tr><th>Versione</th><th>Stato</th><th>Generato</th><th>Operatore</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($document->versions as $version)
                        <tr class="border-t border-ink-100">
                            <td class="py-2">v{{ $version->version_number }}</td>
                            <td>{{ $version->status->label() }}@if($version->void_reason) — {{ $version->void_reason }}@endif</td>
                            <td>{{ $version->generated_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $version->generatedBy?->name }}</td>
                            <td class="flex gap-2 py-2">
                                <a href="{{ route('documents.versions.download', [$document, $version]) }}" class="text-brand-600">PDF</a>
                                @if ($version->folderItem && \Illuminate\Support\Facades\Gate::allows('view', $version->folderItem))
                                    <a href="{{ route('customer-folders.show', [$customer, $version->folderItem->parent_id]) }}" class="text-ink-500">Cartella</a>
                                @endif
                                @can('documents.void')
                                    @if ($version->status !== \App\Enums\DocumentVersionStatus::Voided)
                                        <form method="POST" action="{{ route('documents.versions.void', [$document, $version]) }}" class="flex gap-1">@csrf<input name="reason" required placeholder="Motivo" class="rounded border border-ink-200 px-2 py-1 text-xs"><button class="text-danger-600">Annulla</button></form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @empty
            <p class="rounded-2xl border border-ink-100 bg-white p-5 text-center text-sm text-ink-400">Nessun preventivo generato per questo cliente.</p>
        @endforelse
    </div>
@endsection
