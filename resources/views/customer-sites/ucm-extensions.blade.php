@extends('layouts.app')

@section('title', 'Interni telefonici → PC')

@section('content')
    <div class="mb-5">
        <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600 hover:underline">← Torna a {{ $customer->name }}</a>
        <h1 class="mt-2 text-2xl font-semibold text-ink-900">Interni telefonici → PC: {{ $site->name }}</h1>
        <p class="mt-1 text-sm text-ink-500">
            A sinistra gli interni letti in questo momento dal centralino (con l'IP del telefono registrato, utile
            per riconoscere la postazione). Collega ognuno a un dipendente e, se lo sai, al suo PC monitorato -
            si può sempre modificare dopo.
        </p>
    </div>

    @if ($liveExtensions === [])
        <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">
            Nessun interno trovato sul centralino in questo momento - controlla che l'indirizzo, la porta API
            generale e le credenziali configurate ("Centralino UCM" nella scheda del cliente) siano corretti, e che
            l'API sia attiva sul centralino (Value-added Features → API Configuration).
        </div>
    @else
        <form method="POST" action="{{ route('clients.sites.ucm-extensions.update', [$customer, $site]) }}">
            @csrf

            <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-sm shadow-ink-900/5">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-ink-50 text-xs font-semibold uppercase tracking-wide text-ink-500">
                            <tr>
                                <th class="px-4 py-3">Interno</th>
                                <th class="px-4 py-3">Nome sul centralino</th>
                                <th class="px-4 py-3">IP telefono</th>
                                <th class="px-4 py-3">Stato</th>
                                <th class="px-4 py-3">Dipendente</th>
                                <th class="px-4 py-3">PC (facoltativo)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100">
                            @foreach ($liveExtensions as $live)
                                @php
                                    $extension = (string) ($live['extension'] ?? '');
                                    $existing = $mapped->get($extension);
                                @endphp
                                <tr>
                                    <td class="px-4 py-3 font-medium text-ink-800">{{ $extension }}</td>
                                    <td class="px-4 py-3 text-ink-500">{{ $live['fullname'] ?: '—' }}</td>
                                    <td class="px-4 py-3 text-ink-500">{{ ($live['addr'] ?? '-') !== '-' ? $live['addr'] : 'N/D' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="wf-badge {{ ($live['status'] ?? '') === 'Idle' ? 'bg-success-50 text-success-700' : 'bg-ink-100 text-ink-500' }}">
                                            {{ $live['status'] ?? 'N/D' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <input
                                            type="text" name="extensions[{{ $extension }}][employee_name]"
                                            value="{{ old("extensions.$extension.employee_name", $existing?->employee_name) }}"
                                            placeholder="Es. Mario Rossi"
                                            class="w-full rounded-lg border border-ink-200 px-2.5 py-1.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                        />
                                    </td>
                                    <td class="px-4 py-3">
                                        <select
                                            name="extensions[{{ $extension }}][machine_id]"
                                            class="w-full rounded-lg border border-ink-200 px-2.5 py-1.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                                        >
                                            <option value="">— non collegato —</option>
                                            @foreach ($machines as $machine)
                                                <option value="{{ $machine->id }}" @selected(old("extensions.$extension.machine_id", $existing?->machine_id) == $machine->id)>
                                                    {{ $machine->hostname ?: $machine->machine_id }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-5 py-4">
                    <button
                        type="submit"
                        class="rounded-xl bg-gradient-to-br from-brand-500 to-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-md shadow-brand-500/30 transition hover:from-brand-400 hover:to-brand-500"
                    >
                        Salva collegamenti
                    </button>
                </div>
            </div>
        </form>
    @endif
@endsection
