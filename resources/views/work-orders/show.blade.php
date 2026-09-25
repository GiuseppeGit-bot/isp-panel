@extends('layouts.app')

@section('title', $workOrder->code.' · '.$workOrder->title)

@php
    $control = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100';
    $button = 'inline-flex rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-brand-500/30';
    $hours = intdiv($workedSeconds, 3600);
    $minutes = intdiv($workedSeconds % 3600, 60);
@endphp

@section('content')
    <a href="{{ route('work-orders.index') }}" class="text-sm font-medium text-brand-600">← Ordini di lavoro</a>
    <div class="mt-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-mono text-xs font-semibold text-ink-500">{{ $workOrder->code }}</p>
            <h2 class="text-xl font-semibold text-ink-900">{{ $workOrder->title }}</h2>
            <p class="text-sm text-ink-500">{{ $workOrder->site?->customer?->name }} · {{ $workOrder->site?->name }} · {{ $workOrder->technicianDisplayName() ?? 'Da assegnare' }}</p>
        </div>
        <span class="wf-badge bg-ink-100 text-ink-700">{{ $workOrder->status }}</span>
    </div>

    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Tempo lavorato</h3>
            <p class="mt-2 text-3xl font-semibold text-ink-900">{{ $hours }}h {{ str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) }}m</p>
            @can('work_orders.log')
                <div class="mt-4 flex gap-2">
                    @if ($runningEntry)
                        <form method="POST" action="{{ route('work-orders.timer.stop', $workOrder) }}">@csrf<button class="{{ $button }}">Ferma timer</button></form>
                        <span class="self-center text-xs text-ink-500">in corso dalle {{ $runningEntry->started_at->format('H:i') }}</span>
                    @else
                        <form method="POST" action="{{ route('work-orders.timer.start', $workOrder) }}">@csrf<button class="{{ $button }}">Avvia timer</button></form>
                    @endif
                </div>
                <form method="POST" action="{{ route('work-orders.time-entries.store', $workOrder) }}" class="mt-4 grid gap-2">
                    @csrf
                    <input name="minutes" type="number" min="1" max="1440" required placeholder="Minuti da consuntivare" class="{{ $control }}">
                    <input name="note" placeholder="Nota (facoltativa)" class="{{ $control }}">
                    <button class="rounded-xl border border-ink-200 px-4 py-2.5 text-sm font-semibold text-ink-700">Registra ore</button>
                </form>
            @endcan
            <ul class="mt-4 space-y-1 text-xs text-ink-500">
                @foreach ($workOrder->timeEntries->sortByDesc('started_at')->take(8) as $entry)
                    <li>{{ $entry->user?->name }} · {{ $entry->started_at->format('d/m H:i') }} · {{ $entry->ended_at ? intdiv($entry->seconds, 60).' min' : 'in corso' }} · {{ $entry->source }}</li>
                @endforeach
            </ul>
        </section>

        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Ticket Zammad</h3>
            @if ($workOrder->zammad_ticket_id)
                <p class="mt-2 text-sm">Ticket <strong>#{{ $workOrder->zammad_ticket_number ?? $workOrder->zammad_ticket_id }}</strong></p>
                @can('work_orders.log')
                    <form method="POST" action="{{ route('work-orders.ticket.unlink', $workOrder) }}" class="mt-3">@csrf @method('DELETE')<button class="text-sm font-medium text-critical-600">Scollega</button></form>
                @endcan
            @else
                <p class="mt-2 text-sm text-ink-500">Nessun ticket collegato.</p>
                @can('work_orders.log')
                    <form method="POST" action="{{ route('work-orders.ticket.link', $workOrder) }}" class="mt-3 flex gap-2">@csrf<input name="zammad_ticket_id" type="number" min="1" required placeholder="ID ticket" class="{{ $control }}"><button class="{{ $button }}">Collega</button></form>
                @endcan
            @endif
        </section>

        <section class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Descrizione</h3>
            <p class="mt-2 whitespace-pre-line text-sm text-ink-600">{{ $workOrder->description ?: '—' }}</p>
        </section>
    </div>

    <section class="mt-6 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
        <h3 class="font-semibold text-ink-900">Registro note tecniche</h3>
        @can('work_orders.log')
            <form method="POST" action="{{ route('work-orders.notes.store', $workOrder) }}" enctype="multipart/form-data" class="mt-4 grid gap-3">
                @csrf
                <textarea name="body" rows="3" required placeholder="Nota tecnica" class="{{ $control }}"></textarea>
                <input type="file" name="files[]" multiple class="text-sm">
                <button class="{{ $button }} w-fit">Aggiungi nota</button>
            </form>
        @endcan
        <div class="mt-5 space-y-3">
            @forelse ($workOrder->notes as $note)
                <article class="rounded-xl bg-ink-50 px-4 py-3 text-sm">
                    <p class="text-xs text-ink-500">{{ $note->user?->name ?? 'Utente rimosso' }} · {{ $note->created_at->format('d/m/Y H:i') }}</p>
                    <p class="mt-1 whitespace-pre-line text-ink-800">{{ $note->body }}</p>
                    @foreach ($note->attachments as $attachment)
                        <a href="{{ route('work-orders.attachments.download', [$workOrder, $attachment]) }}" class="mr-3 mt-2 inline-block text-xs font-medium text-brand-600">📎 {{ $attachment->original_name }}</a>
                    @endforeach
                </article>
            @empty
                <p class="text-sm text-ink-500">Nessuna nota.</p>
            @endforelse
        </div>
    </section>
@endsection
