@extends('layouts.app')

@section('title', 'Controllo servizi · '.$customer->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="text-sm font-medium text-brand-600 hover:underline">← Scheda cliente</a>
    <div class="mb-6 mt-3">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-600">Controllo servizi</p>
        <h1 class="mt-1 text-2xl font-semibold tracking-tight text-ink-900">{{ $customer->name }}</h1>
        <p class="mt-1 text-sm text-ink-500">Stato PPPoE, sessioni del mese, ping, traffico in tempo reale e check tecnico completo. Sola lettura: nessuna modifica ai servizi.</p>
    </div>

    @if (! $radiusEnabled)
        <div class="mb-5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">L'integrazione FreeRADIUS è disabilitata: stato PPPoE e sessioni non sono disponibili (ping e traffico dipendono dalla sessione).</div>
    @endif

    <div x-data="serviceControlPage()" class="space-y-8">
        @forelse ($sites as $site)
            <section>
                <h2 class="mb-3 flex items-center gap-2 text-sm font-semibold text-ink-900">
                    <x-icon name="map-pin" class="h-4 w-4 text-brand-500" /> {{ $site->name }}
                    <span class="text-xs font-normal text-ink-500">{{ collect([$site->address, $site->city])->filter()->implode(', ') }}</span>
                </h2>

                <div class="space-y-4">
                    @forelse ($site->assignments as $assignment)
                        @php($username = $assignment->ipAssignment?->pppoe_username)
                        <article
                            x-data="serviceControl({
                                statusUrl: @js(route('clients.control.pppoe-status', [$customer, $assignment])),
                                sessionsUrl: @js(route('clients.control.sessions', [$customer, $assignment])),
                                pingUrl: @js(route('clients.control.ping', [$customer, $assignment])),
                                checkUrl: @js(route('clients.control.check', [$customer, $assignment])),
                                trafficUrl: @js(route('clients.control.traffic', [$customer, $assignment])),
                                hasUsername: @js(filled($username)),
                            })"
                            x-init="loadStatus()"
                            class="rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5"
                        >
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold text-ink-900">{{ $assignment->label ?? $assignment->service_type }}</h3>
                                    <p class="text-sm text-ink-500">
                                        {{ $assignment->servicePlan?->name }}
                                        @if ($username) · <span class="font-mono">{{ $username }}</span>@endif
                                        @if ($assignment->ipAssignment?->ipAddress) · <span class="font-mono">{{ $assignment->ipAssignment->ipAddress->address }}</span>@endif
                                    </p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="wf-badge" :class="badgeClass()" x-text="badgeLabel()"></span>
                                    <button type="button" @click="loadStatus()" title="Aggiorna stato PPPoE" aria-label="Aggiorna stato PPPoE" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-sky-500 text-white transition hover:brightness-110"><x-icon name="refresh-cw" class="h-4 w-4" /></button>
                                    <button type="button" @click="runCheck()" title="Check tecnico" aria-label="Check tecnico" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-violet-500 text-white transition hover:brightness-110"><x-icon name="check-circle" class="h-4 w-4" /></button>
                                    <button type="button" @click="loadSessions()" title="Sessioni del mese" aria-label="Sessioni del mese" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-green-500 text-white transition hover:brightness-110"><x-icon name="list" class="h-4 w-4" /></button>
                                    <button type="button" @click="runPing()" title="Ping dal server" aria-label="Ping dal server" class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-teal-500 text-white transition hover:brightness-110"><x-icon name="signal" class="h-4 w-4" /></button>
                                    <button type="button" @click="toggleTraffic()" :class="trafficOn ? 'bg-critical-500' : 'bg-amber-500'" title="Traffico in tempo reale" aria-label="Traffico in tempo reale" class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-white transition hover:brightness-110"><x-icon name="bolt" class="h-4 w-4" /></button>
                                </div>
                            </div>

                            <template x-teleport="body">
                                <div x-show="checkOpen" x-cloak @keydown.escape.window="checkOpen = false" class="fixed inset-0 z-50 flex items-center justify-center bg-ink-900/50 p-4">
                                    <div @click.outside="checkOpen = false" class="max-h-[90vh] w-full max-w-4xl overflow-auto rounded-2xl bg-white shadow-xl">
                                        <div class="flex items-start justify-between gap-3 border-b border-ink-100 px-6 py-4">
                                            <div>
                                                <p class="text-xs text-ink-500">Check tecnico servizio</p>
                                                <h3 class="text-lg font-semibold text-ink-900">{{ $assignment->label ?? $assignment->service_type }}@if ($username) · <span class="font-mono text-sm">{{ $username }}</span>@endif</h3>
                                            </div>
                                            <div class="flex gap-2">
                                                <button type="button" @click="runCheck()" class="rounded-lg border border-ink-200 px-3 py-1.5 text-sm font-medium text-ink-700 hover:bg-ink-50">Riesegui</button>
                                                <button type="button" @click="checkOpen = false" class="rounded-lg bg-ink-900 px-3 py-1.5 text-sm font-medium text-white">Chiudi</button>
                                            </div>
                                        </div>
                                        <div class="p-6">
                                            <p x-show="checking" class="text-sm text-ink-500">Check in corso… (il ping dal BRAS richiede qualche secondo)</p>
                                            <p x-show="check && ! check.ok" x-text="check ? check.message : ''" class="text-sm text-critical-700"></p>
                                            <div x-show="check && check.ok" class="grid gap-4 md:grid-cols-2">
                                                <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                                    <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">A. Stato PPPoE <span class="wf-badge" :class="check && check.pppoe.status === 'online' ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'" x-text="check ? (check.pppoe.status === 'online' ? 'Online' : (check.pppoe.status === 'offline' ? 'Offline' : 'Attenzione')) : ''"></span></h4>
                                                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                                        <dt class="text-ink-500">Fonte</dt><dd x-text="check ? (check.pppoe.source === 'bras' ? 'BRAS ' + (check.nas.name ?? '') : 'FreeRADIUS') : ''"></dd>
                                                        <dt class="text-ink-500">Username</dt><dd class="font-mono" x-text="check ? check.username : ''"></dd>
                                                        <dt class="text-ink-500">IP sessione</dt><dd class="font-mono" x-text="check?.pppoe.address ?? '—'"></dd>
                                                        <dt class="text-ink-500">Caller-id / MAC</dt><dd class="font-mono" x-text="check?.pppoe.caller_id ?? '—'"></dd>
                                                        <dt class="text-ink-500">Uptime</dt><dd x-text="check?.pppoe.uptime ?? '—'"></dd>
                                                        <dt class="text-ink-500">Servizio</dt><dd x-text="check?.pppoe.service ?? '—'"></dd>
                                                        <dt class="text-ink-500">BRAS interrogato</dt><dd class="font-mono" x-text="check?.nas.ip ?? '—'"></dd>
                                                    </dl>
                                                    <p class="mt-2 text-ink-600" x-text="check?.pppoe.message ?? ''"></p>
                                                </section>
                                                <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                                    <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">B. Traffico live <span class="wf-badge" :class="check && check.traffic.ok ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'" x-text="check ? (check.traffic.ok ? 'OK' : 'Attenzione') : ''"></span></h4>
                                                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                                        <dt class="text-ink-500">Interfaccia</dt><dd class="font-mono" x-text="check?.traffic.interface ?? '—'"></dd>
                                                        <dt class="text-ink-500">Download</dt><dd x-text="check?.traffic.ok ? bps(check.traffic.download_bps) : '—'"></dd>
                                                        <dt class="text-ink-500">Upload</dt><dd x-text="check?.traffic.ok ? bps(check.traffic.upload_bps) : '—'"></dd>
                                                    </dl>
                                                    <p class="mt-2 text-ink-600" x-text="check?.traffic.message ?? ''"></p>
                                                </section>
                                                <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                                    <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">C. Ping IP connettività <span class="wf-badge" :class="check && check.ping.ok ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'" x-text="check ? (check.ping.ok ? 'OK' : 'Attenzione') : ''"></span></h4>
                                                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                                        <dt class="text-ink-500">Eseguito da</dt><dd x-text="check?.ping.source === 'bras' ? 'BRAS ' + (check.nas.name ?? '') : 'Server'"></dd>
                                                        <dt class="text-ink-500">Target</dt><dd class="font-mono" x-text="check?.ping.ip ?? '—'"></dd>
                                                        <dt class="text-ink-500">Pacchetti</dt><dd x-text="check?.ping.sent !== undefined ? (check.ping.received + ' / ' + check.ping.sent) : '—'"></dd>
                                                        <dt class="text-ink-500">Perdita</dt><dd x-text="check?.ping.packet_loss != null ? check.ping.packet_loss + '%' : '—'"></dd>
                                                        <dt class="text-ink-500">Latenza min/media/max</dt><dd x-text="check?.ping.avg_ms != null ? (check.ping.min_ms + ' / ' + check.ping.avg_ms + ' / ' + check.ping.max_ms + ' ms') : (check?.ping.latency_ms != null ? check.ping.latency_ms + ' ms (media)' : '—')"></dd>
                                                    </dl>
                                                    <p class="mt-2 text-ink-600" x-text="check?.ping.message ?? ''"></p>
                                                </section>
                                                <section class="rounded-xl border border-ink-100 p-4 text-sm">
                                                    <h4 class="mb-2 flex items-center justify-between font-semibold text-ink-900">D. Radius <span class="wf-badge" :class="check && check.radius.ok ? 'bg-success-50 text-success-700' : 'bg-warning-50 text-warning-700'" x-text="check ? (check.radius.ok ? 'OK' : 'Attenzione') : ''"></span></h4>
                                                    <dl class="grid grid-cols-[9rem_1fr] gap-y-1">
                                                        <dt class="text-ink-500">Stato</dt><dd x-text="check?.radius.status ?? '—'"></dd>
                                                        <dt class="text-ink-500">IP (Framed-IP)</dt><dd class="font-mono" x-text="check?.radius.framed_ip ?? '—'"></dd>
                                                        <dt class="text-ink-500">NAS</dt><dd class="font-mono" x-text="check?.radius.nas_ip ?? '—'"></dd>
                                                        <dt class="text-ink-500">Sessione dal</dt><dd x-text="check?.radius.started_at ?? '—'"></dd>
                                                    </dl>
                                                    <p class="mt-2 text-ink-600" x-text="check?.radius.message ?? ''"></p>
                                                </section>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <p x-show="status && status.message" x-text="status.message" class="mt-3 text-sm text-ink-600"></p>

                            <dl x-show="status && status.ok && status.status === 'online'" x-cloak class="mt-3 grid gap-3 text-sm sm:grid-cols-4">
                                <div><dt class="text-xs text-ink-500">IP sessione</dt><dd class="font-mono" x-text="status.framed_ip ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">NAS</dt><dd class="font-mono" x-text="status.nas_ip ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">Connesso dal</dt><dd x-text="status.started_at ?? '-'"></dd></div>
                                <div><dt class="text-xs text-ink-500">Durata</dt><dd x-text="duration(status.duration)"></dd></div>
                            </dl>

                            <div x-show="ping" x-cloak class="mt-4 rounded-xl px-4 py-3 text-sm" :class="ping && ping.ok ? 'bg-success-50 text-success-800' : 'bg-critical-50 text-critical-800'">
                                <p class="font-medium" x-text="ping ? (ping.message + (ping.ip ? ' · ' + ping.ip : '')) : ''"></p>
                                <p x-show="ping && ping.latency_ms !== null && ping.latency_ms !== undefined" class="text-xs" x-text="ping ? ('Latenza media ' + ping.latency_ms + ' ms · perdita ' + (ping.packet_loss ?? '?') + '%') : ''"></p>
                            </div>

                            <div x-show="traffic" x-cloak class="mt-4 rounded-xl bg-ink-50 px-4 py-3 text-sm">
                                <template x-if="traffic && traffic.ok">
                                    <div class="grid gap-3 sm:grid-cols-3">
                                        <div><p class="text-xs text-ink-500">Download</p><p class="text-lg font-semibold text-ink-900" x-text="bps(traffic.download_bps)"></p></div>
                                        <div><p class="text-xs text-ink-500">Upload</p><p class="text-lg font-semibold text-ink-900" x-text="bps(traffic.upload_bps)"></p></div>
                                        <div><p class="text-xs text-ink-500">BRAS</p><p class="font-medium" x-text="traffic.nas + ' · ' + traffic.interface"></p></div>
                                    </div>
                                </template>
                                <p x-show="traffic && !traffic.ok" class="text-critical-700" x-text="traffic ? traffic.message : ''"></p>
                            </div>

                            <div x-show="sessions" x-cloak class="mt-4">
                                <template x-if="sessions && sessions.ok">
                                    <div>
                                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
                                            <p class="text-ink-600"><strong x-text="sessions.totals.count"></strong> sessioni · <strong x-text="duration(sessions.totals.duration)"></strong> · ↓ <strong x-text="bytes(sessions.totals.download)"></strong> · ↑ <strong x-text="bytes(sessions.totals.upload)"></strong> · totale <strong x-text="bytes(sessions.totals.total)"></strong></p>
                                            <a href="{{ route('clients.control.sessions.export', [$customer, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline">Esporta CSV</a>
                                        </div>
                                        <div class="max-h-72 overflow-auto rounded-xl border border-ink-100">
                                            <table class="w-full text-left text-xs">
                                                <thead class="sticky top-0 bg-ink-50 text-ink-500"><tr><th class="px-3 py-2">Inizio</th><th class="px-3 py-2">Fine</th><th class="px-3 py-2">IP</th><th class="px-3 py-2">NAS</th><th class="px-3 py-2">Durata</th><th class="px-3 py-2">↓</th><th class="px-3 py-2">↑</th><th class="px-3 py-2">Causa</th></tr></thead>
                                                <tbody>
                                                    <template x-for="row in sessions.rows" :key="row.started_at + row.nas_ip + row.framed_ip">
                                                        <tr class="border-t border-ink-100"><td class="px-3 py-1.5" x-text="row.started_at"></td><td class="px-3 py-1.5" x-text="row.stopped_at ?? 'in corso'"></td><td class="px-3 py-1.5 font-mono" x-text="row.framed_ip ?? '-'"></td><td class="px-3 py-1.5 font-mono" x-text="row.nas_ip ?? '-'"></td><td class="px-3 py-1.5" x-text="duration(row.duration)"></td><td class="px-3 py-1.5" x-text="bytes(row.download)"></td><td class="px-3 py-1.5" x-text="bytes(row.upload)"></td><td class="px-3 py-1.5" x-text="row.terminate_cause ?? ''"></td></tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="sessions && !sessions.ok" class="text-sm text-critical-700" x-text="sessions ? sessions.message : ''"></p>
                            </div>
                        </article>
                    @empty
                        <p class="rounded-2xl border border-dashed border-ink-200 p-6 text-center text-sm text-ink-400">Nessun servizio attivo su questa sede.</p>
                    @endforelse
                </div>
            </section>
        @empty
            <p class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">Il cliente non ha sedi.</p>
        @endforelse
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            const call = async (url, method = 'GET') => {
                const response = await fetch(url, { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
                try { return await response.json(); } catch (e) { return { ok: false, message: 'Risposta non valida dal server.' }; }
            };

            Alpine.data('serviceControlPage', () => ({}));

            Alpine.data('serviceControl', (config) => ({
                ...config,
                status: null, sessions: null, ping: null, traffic: null, trafficOn: false, timer: null,
                check: null, checking: false, checkOpen: false,

                async loadStatus() { this.status = await call(this.statusUrl); },
                async loadSessions() { this.sessions = null; this.sessions = await call(this.sessionsUrl); },
                async runPing() { this.ping = { ok: false, message: 'Ping in corso…' }; this.ping = await call(this.pingUrl, 'POST'); },
                async runCheck() {
                    this.checkOpen = true; this.checking = true; this.check = null;
                    this.check = await call(this.checkUrl, 'POST');
                    this.checking = false;
                },
                async readTraffic() { this.traffic = await call(this.trafficUrl); },
                toggleTraffic() {
                    this.trafficOn = ! this.trafficOn;
                    clearInterval(this.timer);
                    if (this.trafficOn) { this.readTraffic(); this.timer = setInterval(() => this.readTraffic(), 5000); }
                },

                badgeLabel() {
                    if (! this.status) return 'Controllo…';
                    return { online: 'Online', offline: 'Offline', unknown: 'Stato incerto', missing_username: 'Senza PPPoE', not_configured: 'Non configurato', error: 'Errore' }[this.status.status] ?? this.status.status;
                },
                badgeClass() {
                    const s = this.status?.status;
                    return s === 'online' ? 'bg-success-50 text-success-700' : (s === 'offline' ? 'bg-critical-50 text-critical-700' : (s === 'unknown' ? 'bg-warning-50 text-warning-700' : 'bg-ink-100 text-ink-500'));
                },
                duration(seconds) {
                    seconds = Number(seconds || 0);
                    const d = Math.floor(seconds / 86400), h = Math.floor(seconds % 86400 / 3600), m = Math.floor(seconds % 3600 / 60);
                    return (d ? d + 'g ' : '') + (h ? h + 'h ' : '') + m + 'm';
                },
                bytes(value) {
                    value = Number(value || 0);
                    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                    let i = 0;
                    while (value >= 1024 && i < units.length - 1) { value /= 1024; i++; }
                    return value.toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
                },
                bps(value) {
                    value = Number(value || 0);
                    const units = ['bit/s', 'Kbit/s', 'Mbit/s', 'Gbit/s'];
                    let i = 0;
                    while (value >= 1000 && i < units.length - 1) { value /= 1000; i++; }
                    return value.toFixed(i === 0 ? 0 : 2) + ' ' + units[i];
                },
            }));
        });
    </script>
@endsection
