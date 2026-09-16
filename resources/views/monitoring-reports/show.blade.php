@extends('layouts.app')

@section('title', 'Report di monitoraggio')

@section('content')
    @php
        $statusMeta = [
            'draft' => ['label' => 'Bozza', 'class' => 'bg-ink-100 text-ink-700'],
            'prepared' => ['label' => 'Preparato', 'class' => 'bg-warning-50 text-warning-700'],
            'approved' => ['label' => 'Approvato', 'class' => 'bg-info-50 text-info-700'],
            'sending' => ['label' => 'Invio in corso', 'class' => 'bg-violet-50 text-violet-700'],
            'sent' => ['label' => 'Inviato', 'class' => 'bg-success-50 text-success-700'],
        ];
        $meta = $statusMeta[$report->status] ?? $statusMeta['draft'];
    @endphp

    <div class="mb-5 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('clients.show', $report->customer) }}" class="text-sm font-medium text-brand-600 hover:underline">← Torna a {{ $report->customer->name }}</a>
            <h1 class="mt-2 text-2xl font-semibold text-ink-900">Report {{ $report->period_start->translatedFormat('F Y') }}</h1>
            <span class="mt-2 wf-badge {{ $meta['class'] }}">{{ $meta['label'] }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            {{-- Il workspace non incorpora mai il documento: l'HTML ufficiale
                 resta nel Repository Documentale e viene aperto solo da qui. --}}
            @if ($archivedItem && auth()->user()->can('view', $archivedItem))
                <a href="{{ route('customer-folders.download', [$report->customer, $archivedItem]) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                    <span aria-hidden="true">📄</span> Apri Business Insight
                </a>
            @else
                <span class="rounded-xl border border-ink-200 bg-ink-50 px-4 py-2 text-sm text-ink-500">Documento non ancora archiviato</span>
            @endif
        </div>
    </div>

    <section class="grid gap-4 md:grid-cols-3">
        <div class="surface-card p-4"><p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Periodo</p><p class="mt-2 text-lg font-semibold text-ink-900">{{ $report->period_start->translatedFormat('F Y') }}</p><p class="text-xs text-ink-500">{{ $report->period_start->format('d/m/Y') }} – {{ $report->period_end->format('d/m/Y') }}</p></div>
        <div class="surface-card p-4"><p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Snapshot analytics</p><p class="mt-2 text-lg font-semibold text-ink-900">{{ $report->pc_status_summary['total'] ?? '—' }}</p><p class="text-xs text-ink-500">PC monitorati nel periodo</p></div>
        <div class="surface-card p-4"><p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Repository</p><p class="mt-2 text-lg font-semibold text-ink-900">{{ $archivedItem ? 'Archiviato' : 'In attesa' }}</p><p class="text-xs text-ink-500">Documento ufficiale HTML</p></div>
    </section>

    <div class="mt-5 rounded-2xl border border-ink-100 bg-white p-5 shadow-sm shadow-ink-900/5">
        <h2 class="text-sm font-semibold text-ink-900">Gestione del report</h2>
        <div class="mt-4 flex flex-wrap items-end gap-3">
            @if ($report->status === 'draft')
                @can('monitoring_reports.edit')
                    <form method="POST" action="{{ route('monitoring-reports.workflow', [$report, 'prepare']) }}">
                        @csrf
                        <button class="rounded-xl bg-warning-500 px-4 py-2 text-sm font-semibold text-white">Segna come preparato</button>
                    </form>
                @endcan
            @elseif ($report->status === 'prepared')
                @can('monitoring_reports.approve')
                    <form method="POST" action="{{ route('monitoring-reports.workflow', [$report, 'approve']) }}" x-data="{ automatico: false }" class="w-full rounded-xl border border-ink-100 bg-ink-50/60 p-4">
                        @csrf
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" name="auto_send" value="1" x-model="automatico" class="rounded border-ink-300 text-brand-600" />
                            Autorizza l'invio automatico se il report non viene più modificato
                        </label>
                        <div x-show="automatico" x-cloak class="mt-3 flex flex-wrap items-end gap-3">
                            <label class="text-xs font-medium text-ink-600">Giorno del mese
                                <input type="number" name="auto_send_day" value="15" min="1" max="28" class="mt-1 block w-28 rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                            </label>
                        </div>
                        <p x-show="automatico" x-cloak class="mt-2 text-xs text-warning-700">Se qualcuno modifica il documento, questa autorizzazione viene annullata automaticamente.</p>
                        <button class="mt-4 rounded-xl bg-info-600 px-4 py-2 text-sm font-semibold text-white">Approva report</button>
                    </form>
                @endcan
            @elseif (in_array($report->status, ['approved', 'sent'], true))
                @if ($report->scheduled_send_at)
                    <div class="w-full rounded-xl border border-success-200 bg-success-50 p-4 text-sm text-success-800">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold">Invio automatico autorizzato</p>
                                <p class="text-xs">Programmato per {{ $report->scheduled_send_at->translatedFormat('d F Y, H:i') }} · HTML{{ $report->autoSendAuthorizer ? ' · autorizzato da '.$report->autoSendAuthorizer->name : '' }}</p>
                            </div>
                            @can('monitoring_reports.approve')
                                <form method="POST" action="{{ route('monitoring-reports.workflow', [$report, 'cancel-auto-send']) }}" onsubmit="return confirm('Annullare l’invio automatico programmato?')">
                                    @csrf
                                    <button class="rounded-lg border border-success-300 px-3 py-2 text-xs font-semibold">Annulla programmazione</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @endif
                @can('monitoring_reports.send')
                    {{-- La scelta di CHI riceve questo invio specifico si fa
                         qui, non è più fissa sul cliente: spunte tra le
                         email già in "magazzino" (scheda cliente), più
                         un'email nuova (che viene anche salvata lì per i
                         prossimi invii) e un'email usa-e-getta solo per
                         questa volta. --}}
                    {{-- Anche da 'sent': un report già inviato si può
                         rimandare (richiesto esplicitamente: "e come lo
                         rinvio") - utile per un errore nel destinatario o
                         per testare un cambiamento nel formato. --}}
                    <form method="POST" action="{{ route('monitoring-reports.workflow', [$report, 'send']) }}" onsubmit="return confirm('{{ $report->status === 'sent' ? 'Confermi di rimandare il report HTML al cliente?' : 'Confermi l’invio del report HTML al cliente?' }}')" class="w-full rounded-xl border border-ink-100 bg-ink-50/60 p-4">
                        @csrf
                        <p class="text-sm font-medium text-ink-800">{{ $report->status === 'sent' ? 'Rinvia a' : 'Invia a' }}</p>
                        @php($recipientPool = $report->customer->reportRecipientsList())
                        <div class="mt-2 flex flex-col gap-1.5">
                            @forelse ($recipientPool as $email)
                                <label class="flex items-center gap-2 text-sm text-ink-700">
                                    <input type="checkbox" name="recipients[]" value="{{ $email }}" checked class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400" />
                                    {{ $email }}
                                </label>
                            @empty
                                <p class="text-xs text-ink-500">Nessun indirizzo configurato per questo cliente.</p>
                            @endforelse
                        </div>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label class="text-xs font-medium text-ink-600">Aggiungi email
                                <input type="email" name="new_email" placeholder="nuovo@cliente.it" class="mt-1 block w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                                <span class="mt-1 block font-normal text-ink-400">Si aggiunge anche alle email disponibili per i prossimi invii.</span>
                            </label>
                            <label class="text-xs font-medium text-ink-600">Aggiungi solo per questo invio
                                <input type="email" name="one_time_email" placeholder="temporanea@cliente.it" class="mt-1 block w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                                <span class="mt-1 block font-normal text-ink-400">Non viene salvata da nessuna parte.</span>
                            </label>
                        </div>
                        <button class="mt-4 rounded-xl bg-success-600 px-4 py-2 text-sm font-semibold text-white">{{ $report->status === 'sent' ? 'Rinvia HTML al cliente' : 'Invia HTML al cliente' }}</button>
                    </form>
                @endcan
            @endif
        </div>
        @if ($report->last_send_error)
            <p class="mt-3 rounded-xl bg-critical-50 p-3 text-xs text-critical-700">Ultimo tentativo non riuscito: {{ $report->last_send_error }}</p>
        @endif
        {{-- Evento DISTINTO dall'invio (richiesto esplicitamente,
             10/09/2026): l'email può essere consegnata correttamente anche
             se l'archiviazione nelle Cartelle fallisce dopo - il report
             resta "Inviato", questo è solo un avviso separato per
             l'operatore, non un errore di invio. --}}
        @if ($report->archive_error)
            <p class="mt-3 rounded-xl bg-warning-50 p-3 text-xs text-warning-700">Il report è stato inviato correttamente, ma l'archiviazione nelle Cartelle non è riuscita: {{ $report->archive_error }}</p>
        @endif
        <dl class="mt-4 grid gap-3 text-xs text-ink-500 sm:grid-cols-3">
            <div><dt class="font-semibold text-ink-700">Preparato</dt><dd>{{ $report->prepared_at?->translatedFormat('d M Y, H:i') ?? '—' }}{{ $report->preparer ? ' · '.$report->preparer->name : '' }}</dd></div>
            <div><dt class="font-semibold text-ink-700">Approvato</dt><dd>{{ $report->approved_at?->translatedFormat('d M Y, H:i') ?? '—' }}{{ $report->approver ? ' · '.$report->approver->name : '' }}</dd></div>
            <div><dt class="font-semibold text-ink-700">Inviato</dt><dd>{{ $report->sent_at?->translatedFormat('d M Y, H:i') ?? '—' }}{{ $report->sender ? ' · '.$report->sender->name : '' }}</dd></div>
        </dl>

        {{-- "Riporta in bozza" (richiesto esplicitamente: mandato il report
             di settembre e non più modificabile) - azzera solo
             preparazione/approvazione/invio, da rifare daccapo. Significato
             aggiornato con la separazione dall'Editor Documentale
             (10/09/2026): non serve più a "sbloccare per modificarlo a
             mano" (non esiste più modifica manuale) - serve ad annullare il
             workflow corrente per poter rigenerare i dati ("Rigenera dai
             dati più recenti", sotto) prima di una nuova verifica/
             approvazione/invio. --}}
        @can('monitoring_reports.approve')
            @if (in_array($report->status, ['prepared', 'approved', 'sent'], true))
                <form method="POST" action="{{ route('monitoring-reports.workflow', [$report, 'revert-to-draft']) }}" onsubmit="return confirm('Riportare il report in bozza? Il flusso di preparazione/approvazione{{ $report->status === 'sent' ? '/invio' : '' }} andrà rifatto da capo - rigenera i dati prima di una nuova approvazione, se necessario.')" class="mt-4 border-t border-ink-100 pt-4">
                    @csrf
                    <button class="rounded-xl border border-warning-300 bg-warning-50 px-4 py-2 text-sm font-semibold text-warning-700 hover:bg-warning-100">Riporta in bozza</button>
                </form>
            @endif
        @endcan

        @can('monitoring_reports.delete')
            {{--
                Banner "in corso" (16/09/2026, vedi RegenerateMonitoringReportJob):
                la rigenerazione ora gira in coda, non più in una richiesta
                HTTP sincrona - questo avviso è l'unico modo per il cliente
                di sapere che il pulsante ha fatto qualcosa mentre aspetta,
                dato che la pagina torna subito allo stato PRECEDENTE.
            --}}
            @if ($isRegenerating)
                <div class="mt-5 flex items-center gap-2 rounded-xl border border-warning-300 bg-warning-50 px-4 py-3 text-sm text-warning-700">
                    <span>Rigenerazione in corso - può richiedere qualche minuto su clienti con molto storico. Aggiorna la pagina tra poco per vedere i dati aggiornati.</span>
                </div>
            @endif
            @if (! in_array($report->status, ['sending', 'sent'], true))
                <div class="mt-5 flex flex-wrap gap-2 border-t border-ink-100 pt-4">
                    <form method="POST" action="{{ route('monitoring-reports.regenerate', $report) }}" onsubmit="return confirm('Riscrivere il report con gli ultimi dati disponibili? Il testo scritto a mano finora andrà perso.')">
                        @csrf
                        <button class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50" @disabled($isRegenerating)>{{ $isRegenerating ? 'Rigenerazione in corso…' : 'Rigenera dai dati più recenti' }}</button>
                    </form>
                    <form method="POST" action="{{ route('monitoring-reports.destroy', $report) }}" onsubmit="return confirm('Eliminare definitivamente questo report mensile?')">
                        @csrf
                        @method('delete')
                        <button class="rounded-xl border border-critical-600/25 px-4 py-2 text-sm font-medium text-critical-700 transition hover:bg-critical-50">Elimina report</button>
                    </form>
                </div>
            @endif
            {{-- Dati grezzi (MachineReport/AuditReport) crescono molto più
                 in fretta ora che la scansione gira ogni 3 ore - mai
                 cancellati da soli, solo su richiesta esplicita qui.
                 Il report finale sopra non viene mai toccato. --}}
            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-ink-100 pt-4">
                @if ($report->raw_data_archived_at)
                    <span class="text-xs text-ink-500">
                        Dati grezzi archiviati il {{ $report->raw_data_archived_at->translatedFormat('d M Y, H:i') }} —
                        <a href="{{ route('monitoring-reports.raw-data-archive', $report) }}" class="font-medium text-brand-700 hover:underline">scarica lo zip</a>
                    </span>
                @else
                    <form method="POST" action="{{ route('monitoring-reports.archive-raw-data', $report) }}" onsubmit="return confirm('Crea uno zip dei dati grezzi di questo mese e li cancella dal gestionale (il report finale resta intatto). Continuare?')">
                        @csrf
                        <button class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50">Archivia dati grezzi di questo mese</button>
                    </form>
                @endif
            </div>
        @endcan
    </div>

    {{-- Spostamento impostazioni report (richiesto esplicitamente,
         11/09/2026): destinatari/branding/agente restano dati del CLIENTE
         (stessa tabella, stessi campi di "Modifica cliente" - vedi
         customer-settings.blade.php) - qui solo un punto d'accesso comodo
         mentre si lavora sul report, non una seconda fonte. Sotto
         "Gestione del report" per rispettare la gerarchia richiesta: prima
         il report e il suo stato, poi la gestione, poi le configurazioni. --}}
    @include('monitoring-reports.partials.customer-settings', ['customer' => $report->customer, 'customerBranding' => $customerBranding, 'sectionsConfig' => $sectionsConfig])

    <div id="single-pc-print-area"></div>
@endsection

@push('scripts')
    <script>
        // "Stampa questo PC" (partials/presence-by-user.blade.php): stessa
        // funzione di print.blade.php - copia solo la tabella del PC
        // cliccato in #single-pc-print-area e stampa, senza link né file
        // generato sul server. Qui nasconde anche il resto della pagina
        // (menu, sidebar) durante la stampa, vedi .printing-single-pc in
        // resources/css/app.css.
        function printPresencePc(button) {
            var details = button.closest('details');
            var table = details.querySelector('table');
            var pcName = details.dataset.user || details.dataset.pc || '';
            var area = document.getElementById('single-pc-print-area');
            area.innerHTML = '<h2>' + pcName.replace(/&/g, '&amp;').replace(/</g, '&lt;') + ' — dettaglio presenze</h2>' + table.outerHTML;
            document.body.classList.add('printing-single-pc');
            window.print();
        }
        window.addEventListener('afterprint', function () {
            document.body.classList.remove('printing-single-pc');
        });

        // Stampando l'INTERA pagina, ogni <details> chiusa deve uscire per
        // intero - un CSS "display: block !important" sul figlio NON
        // basta (Chrome nasconde il contenuto con un meccanismo interno
        // che quella regola non scavalca, verificato per davvero). Stessa
        // tecnica di print.blade.php: apertura vera prima di stampare,
        // richiusura esatta dopo.
        var detailsOpenBeforeFullPrint = null;
        window.addEventListener('beforeprint', function () {
            if (document.body.classList.contains('printing-single-pc')) {
                return;
            }
            var all = document.querySelectorAll('details');
            detailsOpenBeforeFullPrint = Array.prototype.map.call(all, function (d) { return d.open; });
            Array.prototype.forEach.call(all, function (d) { d.open = true; });
        });
        window.addEventListener('afterprint', function () {
            if (detailsOpenBeforeFullPrint === null) {
                return;
            }
            var all = document.querySelectorAll('details');
            Array.prototype.forEach.call(all, function (d, i) { d.open = detailsOpenBeforeFullPrint[i] ?? false; });
            detailsOpenBeforeFullPrint = null;
        });
    </script>
@endpush
