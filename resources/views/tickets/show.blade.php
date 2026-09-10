@extends('layouts.app')

@section('title', 'Ticket #'.($ticket['number'] ?? $ticket['id']))

@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div><a href="{{ route('tickets.index') }}" class="text-sm font-medium text-brand-700">← Torna ai ticket</a><div class="mt-3 flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-600">Ticket #{{ $ticket['number'] ?? $ticket['id'] }}</p><h1 class="mt-1 text-2xl font-semibold text-ink-950">{{ $ticket['title'] }}</h1><p class="mt-1 text-sm text-ink-500">{{ $customer?->name ?? 'Cliente non collegato' }}</p></div><span class="wf-badge bg-brand-50 text-brand-700">{{ ucfirst($maps['states'][$ticket['state_id']] ?? 'N/D') }}</span></div></div>

    @if ($errors->any())<div class="rounded-2xl border border-critical-200 bg-critical-50 px-5 py-4 text-sm text-critical-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <section class="space-y-4">
            @forelse ($articles as $article)
                <article class="rounded-2xl border {{ ($article['internal'] ?? false) ? 'border-warning-200 bg-warning-50/50' : 'border-ink-100 bg-white' }} p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-500"><span class="font-semibold text-ink-700">{{ $article['created_by'] ?? $article['from'] ?? 'Operatore' }}</span><span>{{ isset($article['created_at']) ? \Illuminate\Support\Carbon::parse($article['created_at'])->translatedFormat('d/m/Y H:i') : '' }}</span></div>
                    @if ($article['internal'] ?? false)<span class="mt-3 inline-flex wf-badge bg-warning-100 text-warning-800">Nota interna</span>@endif
                    <div class="mt-3 whitespace-pre-wrap text-sm leading-6 text-ink-800">{!! nl2br(e(strip_tags((string) ($article['body'] ?? '')))) !!}</div>
                    @if (filled($article['time_unit'] ?? null))<p class="mt-3 text-xs font-medium text-ink-500">Tempo registrato: {{ $article['time_unit'] }} minuti</p>@endif
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">Nessun messaggio disponibile.</div>
            @endforelse

            @can('tickets.reply')
                <form method="POST" action="{{ route('tickets.articles.store', $ticket['id']) }}" class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Aggiungi risposta o nota</h2>
                    <textarea name="body" rows="6" required maxlength="20000" class="mt-4 w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm" placeholder="Scrivi l'aggiornamento...">{{ old('body') }}</textarea>
                    <p class="mt-2 text-xs text-ink-500">Senza “Nota interna” la risposta viene inviata via email al contatto del ticket.</p>
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-3"><div class="flex flex-wrap gap-4"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="internal" value="1" class="rounded"> Nota interna</label><label class="flex items-center gap-2 text-sm">Minuti <input type="number" name="time_unit" min="0" max="1440" step="0.1" class="w-24 rounded-lg border border-ink-200 px-2 py-1.5"></label></div><button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Aggiungi</button></div>
                </form>
            @endcan
        </section>

        <aside>
            @can('tickets.update')
                <form method="POST" action="{{ route('tickets.update', $ticket['id']) }}" class="space-y-4 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm">
                    @csrf @method('PUT')
                    <h2 class="font-semibold text-ink-900">Gestione ticket</h2>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Stato</label><select name="state" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">@foreach ($metadata['states'] as $state)<option value="{{ $state['name'] }}" @selected((int) $ticket['state_id'] === (int) $state['id'])>{{ ucfirst($state['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Priorità</label><select name="priority" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">@foreach ($metadata['priorities'] as $priority)<option value="{{ $priority['name'] }}" @selected((int) $ticket['priority_id'] === (int) $priority['id'])>{{ ucfirst($priority['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Gruppo</label><select name="group" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">@foreach ($metadata['groups'] as $group)<option value="{{ $group['name'] }}" @selected((int) $ticket['group_id'] === (int) $group['id'])>{{ $group['name'] }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Assegnato a</label><select name="owner_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm"><option value="">Non assegnato</option>@foreach ($metadata['users'] as $user)<option value="{{ $user['id'] }}" @selected((int) ($ticket['owner_id'] ?? 0) === (int) $user['id'])>{{ trim(($user['firstname'] ?? '').' '.($user['lastname'] ?? '')) ?: ($user['login'] ?? 'Utente') }}</option>@endforeach</select></div>
                    <button class="w-full rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Salva modifiche</button>
                </form>
            @endcan
        </aside>
    </div>
</div>
@endsection
