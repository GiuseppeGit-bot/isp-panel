@extends('layouts.app')

@section('title', 'Contratti '.$site->name)

@section('content')
    <a href="{{ route('customer-services.index', [$customer, $site]) }}" class="text-sm font-medium text-brand-600">← Torna ai servizi</a>
    <h2 class="mt-4 text-xl font-semibold text-ink-900">Contratti: {{ $assignment->label }}</h2>
    <p class="text-sm text-ink-500">{{ $customer->name }} — {{ $site->name }}</p>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    @can('documents.create')
        <form method="POST" action="{{ route('contracts.store', [$customer, $site, $assignment]) }}" class="mt-6 grid gap-3 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm md:grid-cols-3">
            @csrf
            <select name="document_template_id" required class="rounded-xl border border-ink-200 p-2.5"><option value="">Template</option>@foreach($templates as $template)<option value="{{ $template->id }}">{{ $template->name }}</option>@endforeach</select>
            <select name="work_order_id" class="rounded-xl border border-ink-200 p-2.5"><option value="">Nessun ordine di lavoro</option>@foreach($workOrders as $workOrder)<option value="{{ $workOrder->id }}">#{{ $workOrder->id }} {{ $workOrder->title }}</option>@endforeach</select>
            <button class="rounded-xl bg-ink-800 px-4 py-2.5 text-sm font-medium text-white">Genera contratto</button>
        </form>
    @endcan

    @foreach ($documents as $document)
        <div class="mt-6 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-ink-900">{{ $document->title }}@if ($document->archived_at) <span class="wf-badge bg-ink-100 text-ink-500">Archiviato il {{ $document->archived_at->format('d/m/Y') }}</span>@endif</h3>
                @can('documents.create')
                    <form method="POST" action="{{ route('documents.regenerate', $document) }}">@csrf<button class="rounded-lg border border-ink-200 px-3 py-1.5 text-sm">Rigenera</button></form>
                @endcan
            </div>
            <table class="mt-4 w-full text-left text-sm">
                <thead class="text-ink-500"><tr><th>Versione</th><th>Stato</th><th>Generata</th><th>Operatore</th><th>Ordine</th><th></th></tr></thead>
                <tbody>
                @foreach ($document->versions as $version)
                    <tr class="border-t border-ink-100">
                        <td class="py-2">v{{ $version->version_number }}</td>
                        <td>{{ $version->status->label() }}@if($version->void_reason) — {{ $version->void_reason }}@endif</td>
                        <td>{{ $version->generated_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $version->generatedBy?->name }}</td>
                        <td>{{ $version->workOrder ? '#'.$version->workOrder->id : '—' }}</td>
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
    @endforeach
@endsection
