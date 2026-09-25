@extends('layouts.app')

@section('title', 'Tickets')

@section('content')
<div class="mx-auto max-w-7xl space-y-6" x-data="{ createOpen: {{ $errors->any() ? 'true' : 'false' }} }">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-600">Assistenza clienti</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-950">Tickets</h1>
            <p class="mt-1 text-sm text-ink-500">Ticket Zammad gestiti direttamente dal pannello Wi-Fire.</p>
        </div>
        @can('tickets.create')
            <button type="button" @click="createOpen = true" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-500">Apri ticket</button>
        @endcan
    </div>

    @if ($connectionError)
        <div class="rounded-2xl border border-warning-200 bg-warning-50 px-5 py-4 text-sm text-warning-800">{{ $connectionError }}</div>
    @endif
    @if ($staleSince)
        <div class="rounded-2xl border border-warning-200 bg-warning-50 px-5 py-4 text-sm text-warning-800">Zammad non risponde: dati aggiornati al {{ $staleSince->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.</div>
    @endif
    @if ($errors->any())
        <div class="rounded-2xl border border-critical-200 bg-critical-50 px-5 py-4 text-sm text-critical-700">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="GET" class="grid gap-3 rounded-2xl border border-ink-100 bg-white p-4 shadow-sm md:grid-cols-4">
        <input name="search" value="{{ request('search') }}" placeholder="Numero o titolo" class="rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
        <select name="customer_id" class="rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">
            <option value="">Tutti i clienti</option>
            @foreach ($customers as $client)<option value="{{ $client->id }}" @selected((string) request('customer_id') === (string) $client->id)>{{ $client->name }}</option>@endforeach
        </select>
        <select name="state_id" class="rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">
            <option value="">Tutti gli stati</option>
            @foreach ($metadata['states'] as $state)<option value="{{ $state['id'] }}" @selected((string) request('state_id') === (string) $state['id'])>{{ ucfirst($state['name']) }}</option>@endforeach
        </select>
        <button class="rounded-xl border border-ink-200 px-4 py-2.5 text-sm font-semibold text-ink-700 hover:bg-ink-50">Filtra</button>
    </form>

    <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm">
        {{-- Altezza fissa + scroll qui dentro, non sulla pagina intera:
             con centinaia di ticket (es. le notifiche automatiche di
             backup Proxmox) la pagina diventava lunghissima - richiesto
             esplicitamente uno "scroll a riquadro" invece. --}}
        <div class="max-h-[70vh] overflow-y-auto overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="sticky top-0 z-10 bg-ink-50 text-xs uppercase tracking-wide text-ink-500"><tr><th class="px-5 py-3">Ticket</th><th class="px-5 py-3">Titolo</th><th class="px-5 py-3">Cliente</th><th class="px-5 py-3">Stato</th><th class="px-5 py-3">Priorità</th><th class="px-5 py-3">Aggiornato</th></tr></thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($tickets as $ticket)
                        @php($client = $customersByZammadOrganizationId->get($ticket['organization_id'] ?? ''))
                        <tr class="hover:bg-ink-50/70">
                            <td class="px-5 py-4 font-semibold text-brand-700"><a href="{{ route('tickets.show', $ticket['id']) }}">#{{ $ticket['number'] ?? $ticket['id'] }}</a></td>
                            <td class="px-5 py-4 font-medium text-ink-900">{{ $ticket['title'] }}</td>
                            <td class="px-5 py-4 text-ink-600">{{ $client?->name ?? 'N/D' }}</td>
                            <td class="px-5 py-4"><span class="wf-badge bg-brand-50 text-brand-700">{{ ucfirst($maps['states'][$ticket['state_id']] ?? 'N/D') }}</span></td>
                            <td class="px-5 py-4 text-ink-600">{{ ucfirst($maps['priorities'][$ticket['priority_id']] ?? 'N/D') }}</td>
                            <td class="px-5 py-4 text-ink-500">{{ isset($ticket['updated_at']) ? \Illuminate\Support\Carbon::parse($ticket['updated_at'])->diffForHumans() : 'N/D' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-12 text-center text-ink-400">Nessun ticket trovato.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('tickets.create')
        <div x-show="createOpen" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center bg-ink-950/60 p-4" @keydown.escape.window="createOpen = false">
            <form method="POST" action="{{ route('tickets.store') }}" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white shadow-2xl" @click.outside="createOpen = false">
                @csrf
                <div class="border-b border-ink-100 px-6 py-5"><h2 class="text-lg font-semibold text-ink-900">Apri un nuovo ticket</h2><p class="mt-1 text-sm text-ink-500">Il ticket viene creato subito su Zammad.</p></div>
                <div class="grid gap-5 p-6 md:grid-cols-2">
                    <div><label class="mb-1.5 block text-sm font-medium">Cliente</label><select name="customer_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm"><option value="">Nessuno / non registrato</option>@foreach ($customers as $client)<option value="{{ $client->id }}" @selected((string) old('customer_id', request('customer_id')) === (string) $client->id)>{{ $client->name }}{{ $client->email ? '' : ' - email mancante' }}</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Email (se il cliente non è registrato)</label><input type="email" name="customer_email" value="{{ old('customer_email') }}" maxlength="255" placeholder="nome@esempio.it" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm"></div>
                    <div class="md:col-span-2"><label class="mb-1.5 block text-sm font-medium">Titolo</label><input name="title" value="{{ old('title') }}" required maxlength="255" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm"></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Gruppo</label><select name="group" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">@foreach ($metadata['groups'] as $group)<option value="{{ $group['name'] }}" @selected(old('group') === $group['name'])>{{ $group['name'] }}</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Priorità</label><select name="priority" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm">@foreach ($metadata['priorities'] as $priority)<option value="{{ $priority['name'] }}" @selected(old('priority', '2 normal') === $priority['name'])>{{ ucfirst($priority['name']) }}</option>@endforeach</select></div>
                    <div class="md:col-span-2"><label class="mb-1.5 block text-sm font-medium">Descrizione</label><textarea name="body" rows="7" required maxlength="20000" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm">{{ old('body') }}</textarea></div>
                    <label class="md:col-span-2 flex items-center gap-2 text-sm text-ink-700"><input type="checkbox" name="internal" value="1" @checked(old('internal')) class="rounded border-ink-300"> Nota interna, non visibile al cliente</label>
                </div>
                <div class="flex justify-end gap-3 border-t border-ink-100 bg-ink-50 px-6 py-4"><button type="button" @click="createOpen = false" class="px-4 py-2.5 text-sm font-semibold text-ink-600">Annulla</button><button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white">Crea ticket</button></div>
            </form>
        </div>
    @endcan
</div>
@endsection
