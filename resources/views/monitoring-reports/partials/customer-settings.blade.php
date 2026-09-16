<section class="mt-6 space-y-4" aria-label="Impostazioni Business Insight">
    <h2 class="text-lg font-semibold text-ink-900">Impostazioni Business Insight</h2>
    <p class="text-sm text-ink-500">Configurazione condivisa da tutti i report di {{ $customer->name }}. Il documento già archiviato non viene modificato.</p>
    @if ($errors->any())
        <div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-4 text-sm text-critical-700">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <details class="rounded-2xl border border-ink-100 bg-white p-5" @if(old('section') === 'recipients') open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-ink-900">Destinatari email report</summary>
        <p class="mt-3 text-sm text-ink-600">Email principale: {{ $customer->email ?: 'Non configurata' }}</p>
        <p class="mt-1 text-sm text-ink-500">Disponibili: {{ implode(', ', $customer->reportRecipientsList()) ?: 'Nessun indirizzo' }}. Seleziona i destinatari effettivi nella gestione invio del report.</p>
        @can('clients.edit')
            <form method="POST" action="{{ route('monitoring-reports.customer-settings', $report) }}" class="mt-4 space-y-4">
                @csrf @method('PATCH')
                <input type="hidden" name="section" value="recipients">
                <label class="block text-sm text-ink-700">Email aggiuntive (separate da virgola)
                    <input name="audit_recipients" value="{{ old('audit_recipients', $customer->audit_recipients) }}" maxlength="500" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">
                </label>
                <label class="block text-sm text-ink-700">Giorno del mese predefinito
                    <input type="number" name="report_send_day_default" min="1" max="28" value="{{ old('report_send_day_default', $customer->report_send_day_default) }}" class="ml-2 w-24 rounded-xl border border-ink-200 px-3 py-2">
                </label>
                <p class="text-xs text-ink-500">Il giorno precompila l’approvazione; non autorizza automaticamente l’invio.</p>
                <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva destinatari</button>
            </form>
        @endcan
    </details>
    <details class="rounded-2xl border border-ink-100 bg-white p-5" @if(old('section') === 'branding') open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-ink-900">Branding Business Insight</summary>
        <p class="mt-3 text-sm text-ink-600">{{ $customerBranding['display_name'] }} · {{ $customerBranding['primary_color'] }} / {{ $customerBranding['secondary_color'] }}</p>
        @can('clients.edit')
            <form method="POST" enctype="multipart/form-data" action="{{ route('monitoring-reports.customer-settings', $report) }}" class="mt-4 space-y-4">
                @csrf @method('PATCH')
                <input type="hidden" name="section" value="branding">
                <p class="text-xs text-ink-500">I campi vuoti usano i valori predefiniti Wi-Fire.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ([
                        'brand_display_name' => ['Nome azienda nel report', 'text', 255],
                        'brand_primary_color' => ['Colore principale (#RRGGBB)', 'text', 7],
                        'brand_secondary_color' => ['Colore secondario (#RRGGBB)', 'text', 7],
                        'brand_contact_phone' => ['Telefono aziendale', 'tel', 50],
                        'brand_contact_email' => ['Email aziendale', 'email', 255],
                        'brand_website' => ['Sito web', 'text', 255],
                    ] as $field => [$label, $type, $length])
                        <label class="block text-sm text-ink-700">{{ $label }}
                            <input type="{{ $type }}" name="{{ $field }}" maxlength="{{ $length }}" value="{{ old($field, $customer->{$field}) }}" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">
                        </label>
                    @endforeach
                </div>
                <label class="block text-sm text-ink-700">Logo (PNG, JPG, SVG, WEBP · massimo 2 MB)
                    <input type="file" name="brand_logo" accept=".png,.jpg,.jpeg,.svg,.webp" class="mt-2 block w-full text-sm">
                </label>
                @if ($customer->brand_logo_path)
                    <img src="{{ $customerBranding['logo_data_uri'] }}" alt="Logo cliente" class="h-12 w-auto">
                    <label class="block text-sm text-ink-700"><input type="checkbox" name="remove_brand_logo" value="1" @checked(old('remove_brand_logo'))> Rimuovi logo attuale</label>
                @endif
                @foreach (['brand_footer_text' => ['Testo footer', 500], 'brand_disclaimer_text' => ['Disclaimer', 2000]] as $field => [$label, $length])
                    <label class="block text-sm text-ink-700">{{ $label }}
                        <textarea name="{{ $field }}" maxlength="{{ $length }}" rows="3" class="mt-1 w-full rounded-xl border border-ink-200 px-3 py-2">{{ old($field, $customer->{$field}) }}</textarea>
                    </label>
                @endforeach
                <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva branding</button>
            </form>
        @endcan
    </details>
    <details class="rounded-2xl border border-ink-100 bg-white p-5" @if(old('section') === 'sections') open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-ink-900">Sezioni del report</summary>
        <p class="mt-3 text-sm text-ink-600">Disattiva una sezione per non mostrarla più nel report cliente (video e stampa) - i dati già raccolti non vengono cancellati e la sezione torna visibile non appena la riattivi.</p>
        @can('clients.edit')
            <form method="POST" action="{{ route('monitoring-reports.customer-settings', $report) }}" class="mt-4">
                @csrf @method('PATCH')
                <input type="hidden" name="section" value="sections">
                @php
                    // Un interruttore per OGNI riquadro cliccabile del
                    // report (richiesto esplicitamente, 16/09/2026: "fai in
                    // modo che questi blocchi possa modificarli a
                    // piacimento... posso attivarli o disattivarli") - prima
                    // solo "Attività digitale rilevata" ne aveva uno, gli
                    // altri 5 riquadri (Dettagli tecnici, Safety Scanner,
                    // Confronto mensile, Trend storico, Note e disclaimer)
                    // erano sempre visibili senza possibilità di scelta.
                    // Confronto mensile/Trend storico restano comunque
                    // nascosti in automatico quando non c'è abbastanza dato
                    // per mostrarli, indipendentemente da questo interruttore
                    // (vedi print.blade.php) - qui si sceglie solo se
                    // MOSTRARLI QUANDO il dato c'è.
                    $sectionToggles = [
                        'details_enabled' => ['details', 'Dettagli tecnici', 'Salute infrastruttura, tabella PC ed eventi Windows.'],
                        'digital_activity_enabled' => ['digital_activity', 'Attività digitale rilevata', 'Riquadro "Attività PC", tabella per postazione e relativi indicatori nella sintesi. Terminologia prudente: nessun dato individuale viene presentato come controllo del personale.'],
                        'security_enabled' => ['security', 'Safety Scanner', 'Controlli di sicurezza periodici sulle postazioni.'],
                        'monthly_comparison_enabled' => ['monthly_comparison', 'Confronto mensile', 'Cosa è cambiato rispetto al mese precedente. Compare solo se c\'è un mese precedente da confrontare.'],
                        'historical_trend_enabled' => ['historical_trend', 'Trend storico', 'Andamento nel tempo degli indicatori. Compare solo se c\'è abbastanza storico da mostrare.'],
                        'notes_enabled' => ['notes', 'Note e disclaimer', 'Come interpretare i dati di questo report.'],
                    ];
                @endphp
                @foreach ($sectionToggles as $field => [$key, $label, $caption])
                    <label class="flex items-start gap-3 text-sm text-ink-700 {{ $loop->first ? '' : 'mt-3' }}">
                        <input type="checkbox" name="{{ $field }}" value="1" class="mt-1" @checked(old($field, ($sectionsConfig ?? [])[$key] ?? true))>
                        <span>
                            <span class="block font-medium text-ink-900">{{ $label }}</span>
                            <span class="block text-ink-500">{{ $caption }}</span>
                        </span>
                    </label>
                @endforeach
                <button class="mt-4 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva sezioni</button>
            </form>
        @endcan
    </details>
    <details class="rounded-2xl border border-ink-100 bg-white p-5">
        <summary class="cursor-pointer text-sm font-semibold text-ink-900">Agente di monitoraggio</summary>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div><dt class="text-ink-500">Licenza</dt><dd>{{ ! $customer->agent_monitoring_enabled ? 'Disabilitata' : ($customer->agent_license_expires_at?->isPast() ? 'Scaduta' : 'Attiva') }}</dd></div>
            <div><dt class="text-ink-500">Scadenza</dt><dd>{{ $customer->agent_license_expires_at?->format('d/m/Y') ?? 'Non impostata' }}</dd></div>
            @foreach (['presence_tracking_enabled' => 'Controllo ore', 'security_scan_enabled' => 'Safety Scanner', 'audit_zabbix_enabled' => 'Diagnostica rete Zabbix', 'audit_osint_enabled' => 'Verifica OSINT'] as $field => $label)
                <div><dt class="text-ink-500">{{ $label }}</dt><dd>{{ $customer->{$field} ? 'Abilitato' : 'Disabilitato' }}</dd></div>
            @endforeach
            <div><dt class="text-ink-500">Raccolta dati</dt><dd>Ogni {{ $customer->data_collection_interval_hours ?? 3 }} ore</dd></div>
            <div><dt class="text-ink-500">Scansione sicurezza</dt><dd>Ogni {{ $customer->security_scan_interval_hours ?? 24 }} ore</dd></div>
        </dl>
        @can('clients.edit')
            <a href="{{ route('clients.edit', $customer) }}" class="mt-4 inline-block text-sm font-semibold text-brand-700">Modifica impostazioni agente nella scheda cliente →</a>
        @endcan
    </details>
</section>
