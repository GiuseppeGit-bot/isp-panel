@extends('layouts.app')

@section('title', 'Ticket #'.($ticket['number'] ?? $ticket['id']))

@section('content')
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3 border border-ink-200 bg-white px-5 py-4">
        <div class="min-w-0">
            <a href="{{ route('tickets.index') }}" class="text-xs font-medium text-brand-600 hover:underline">← Torna ai ticket</a>
            <h1 class="mt-1 truncate text-xl font-semibold text-ink-800">{{ $ticket['title'] }}</h1>
            <p class="mt-0.5 text-sm text-ink-500">#{{ $ticket['number'] ?? $ticket['id'] }} · {{ $customer?->name ?? 'Cliente non collegato' }}</p>
        </div>
        <span class="wf-badge bg-brand-50 text-brand-700">{{ ucfirst($maps['states'][$ticket['state_id']] ?? 'N/D') }}</span>
    </div>

    @if ($errors->any())<div class="border border-critical-200 bg-critical-50 px-5 py-4 text-sm text-critical-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_300px]">
        <section class="space-y-3">
            @forelse ($articles as $article)
                @php($author = $article['created_by'] ?? $article['from'] ?? 'Operatore')
                <article class="flex gap-3 border {{ ($article['internal'] ?? false) ? 'border-warning-200 bg-warning-50/60' : 'border-ink-200 bg-white' }} p-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white">{{ strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $author) ?: '?', 0, 2)) }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-500">
                            <span class="text-sm font-semibold text-ink-800">{{ $author }}@if ($article['internal'] ?? false) <span class="wf-badge ml-1 bg-warning-100 text-warning-800">Nota interna</span>@endif</span>
                            <span>{{ isset($article['created_at']) ? \Illuminate\Support\Carbon::parse($article['created_at'])->translatedFormat('d/m/Y H:i') : '' }}</span>
                        </div>
                        <div class="mt-2 whitespace-pre-wrap text-sm leading-6 text-ink-800">{!! nl2br(e(strip_tags((string) ($article['body'] ?? '')))) !!}</div>
                        @if (filled($article['time_unit'] ?? null))<p class="mt-2 text-xs font-medium text-ink-500">Tempo registrato: {{ $article['time_unit'] }} minuti</p>@endif
                    </div>
                </article>
            @empty
                <div class="border border-dashed border-ink-200 bg-white p-10 text-center text-sm text-ink-400">Nessun messaggio disponibile.</div>
            @endforelse

            @can('tickets.reply')
                <form method="POST" action="{{ route('tickets.articles.store', $ticket['id']) }}" class="border border-ink-200 bg-white p-4">
                    @csrf
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Aggiungi risposta o nota</h2>
                    <textarea name="body" rows="6" required maxlength="20000" class="mt-3 w-full rounded border border-ink-200 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60" placeholder="Scrivi l'aggiornamento...">{{ old('body') }}</textarea>
                    <p class="mt-2 text-xs text-ink-500">Senza “Nota interna” la risposta viene inviata via email al contatto del ticket.</p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3"><div class="flex flex-wrap gap-4"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="internal" value="1" class="rounded"> Nota interna</label><label class="flex items-center gap-2 text-sm">Minuti <input type="number" name="time_unit" min="0" max="1440" step="0.1" class="w-24 rounded border border-ink-200 px-2 py-1.5"></label></div><button class="rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Aggiungi</button></div>
                </form>
            @endcan
        </section>

        <aside class="space-y-4">
            <div class="border border-ink-200 bg-white p-4">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Dettagli</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Cliente</dt><dd class="truncate font-medium text-ink-800">{{ $customer?->name ?? 'N/D' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Priorità</dt><dd class="font-medium text-ink-800">{{ ucfirst($maps['priorities'][$ticket['priority_id']] ?? 'N/D') }}</dd></div>
                    @if (isset($ticket['created_at']))<div class="flex justify-between gap-3"><dt class="text-ink-500">Creato</dt><dd class="text-ink-800">{{ \Illuminate\Support\Carbon::parse($ticket['created_at'])->format('d/m/Y H:i') }}</dd></div>@endif
                    @if (isset($ticket['updated_at']))<div class="flex justify-between gap-3"><dt class="text-ink-500">Aggiornato</dt><dd class="text-ink-800">{{ \Illuminate\Support\Carbon::parse($ticket['updated_at'])->format('d/m/Y H:i') }}</dd></div>@endif
                </dl>
            </div>

            @can('tickets.update')
                <form method="POST" action="{{ route('tickets.update', $ticket['id']) }}" class="space-y-3 border border-ink-200 bg-white p-4">
                    @csrf @method('PUT')
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Gestione ticket</h2>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Stato</label><select name="state" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['states'] as $state)<option value="{{ $state['name'] }}" @selected((int) $ticket['state_id'] === (int) $state['id'])>{{ ucfirst($state['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Priorità</label><select name="priority" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['priorities'] as $priority)<option value="{{ $priority['name'] }}" @selected((int) $ticket['priority_id'] === (int) $priority['id'])>{{ ucfirst($priority['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Gruppo</label><select name="group" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['groups'] as $group)<option value="{{ $group['name'] }}" @selected((int) $ticket['group_id'] === (int) $group['id'])>{{ $group['name'] }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Assegnato a</label><select name="owner_id" class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm"><option value="">Non assegnato</option>@foreach ($metadata['users'] as $user)<option value="{{ $user['id'] }}" @selected((int) ($ticket['owner_id'] ?? 0) === (int) $user['id'])>{{ trim(($user['firstname'] ?? '').' '.($user['lastname'] ?? '')) ?: ($user['login'] ?? 'Utente') }}</option>@endforeach</select></div>
                    <button class="w-full rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Salva modifiche</button>
                </form>
            @endcan
        </aside>
    </div>
</div>
@endsection
