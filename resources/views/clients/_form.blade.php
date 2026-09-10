{{-- Partial condiviso tra clients/create.blade.php e clients/edit.blade.php.
     Va incluso con @include('clients._form', ['customer' => $customer]) -
     se $customer non è passato (form di creazione), ne viene usata una vuota. --}}
@php
    $customer ??= new \App\Models\Customer();
@endphp

<div class="space-y-6">
    {{-- Anagrafica base --}}
    <div data-tour="client-form-anagrafica" class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="mb-4 text-sm font-semibold text-ink-900">Anagrafica</h3>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Ragione sociale / Nominativo *</label>
                <input
                    type="text" name="name" required
                    value="{{ old('name', $customer->name) }}"
                    placeholder="Es. Rossi Costruzioni Srl"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">P.IVA / Codice Fiscale</label>
                <input
                    type="text" name="vat_number"
                    value="{{ old('vat_number', $customer->vat_number) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Codice Danea</label>
                <input
                    type="text" name="danea_code"
                    value="{{ old('danea_code', $customer->danea_code) }}"
                    placeholder="Sync automatico da Danea"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Email</label>
                <input
                    type="email" name="email"
                    value="{{ old('email', $customer->email) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </div>

            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Telefono</label>
                <input
                    type="text" name="phone"
                    value="{{ old('phone', $customer->phone) }}"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                />
            </div>

            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Stato</label>
                <select
                    name="status"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                >
                    @foreach (['active' => 'Attivo', 'suspended' => 'Sospeso', 'archived' => 'Archiviato'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $customer->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    @if ($customer->exists)
        <div class="rounded-2xl border border-dashed border-ink-200 bg-ink-50/50 px-6 py-4 text-sm text-ink-600">
            <x-icon name="signal" class="mr-1.5 inline h-4 w-4 text-ink-400" />
            La diagnostica di rete (Zabbix/RADIUS) si configura <strong>per singola sede</strong>, non qui: vai alla tab
            <a href="{{ route('clients.show', $customer) }}" class="font-medium text-brand-600 hover:underline">Sedi e servizi</a>
            nella scheda cliente.
        </div>
    @endif

    <div data-tour="client-form-audit" class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="text-sm font-semibold text-ink-900">Agente di monitoraggio</h3>
        <p class="mt-1 text-xs text-ink-500">Il bot per questo cliente, con i moduli attivabili singolarmente - attiva solo quelli che il cliente paga.</p>

        <label class="mt-4 flex items-center gap-2 text-sm text-ink-700">
            <input
                type="checkbox" name="agent_monitoring_enabled" value="1"
                @checked(old('agent_monitoring_enabled', $customer->agent_monitoring_enabled))
                class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
            />
            Licenza agente attiva
        </label>

        {{-- Sotto-opzioni del bot, spuntabili singolarmente - richiesto
             esplicitamente: non tutti i clienti vogliono ore/presenze o le
             scansioni antivirus, anche con l'agente attivo per il resto
             (salute PC, sempre inclusa, non disattivabile). Zabbix/OSINT
             erano prima in un riquadro "Audit Centralizzato" separato -
             uniti qui su richiesta, stesso principio: ogni checkbox
             indipendente, il cliente paga solo i moduli che usa. --}}
        <div class="mt-3 ml-6 flex flex-col gap-2 border-l-2 border-ink-100 pl-4">
            <label class="flex items-center gap-2 text-sm text-ink-700">
                <input
                    type="checkbox" name="presence_tracking_enabled" value="1"
                    @checked(old('presence_tracking_enabled', $customer->presence_tracking_enabled))
                    class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                />
                Controllo ore (presenze per PC)
            </label>
            <label class="flex items-center gap-2 text-sm text-ink-700">
                <input
                    type="checkbox" name="security_scan_enabled" value="1"
                    @checked(old('security_scan_enabled', $customer->security_scan_enabled))
                    class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                />
                Sicurezza (Microsoft Safety Scanner)
            </label>
            <label class="flex items-center gap-2 text-sm text-ink-700">
                <input
                    type="checkbox" name="audit_zabbix_enabled" value="1"
                    @checked(old('audit_zabbix_enabled', $customer->audit_zabbix_enabled))
                    class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                />
                Diagnostica di rete (Zabbix)
            </label>
            <label class="flex items-center gap-2 text-sm text-ink-700">
                <input
                    type="checkbox" name="audit_osint_enabled" value="1"
                    @checked(old('audit_osint_enabled', $customer->audit_osint_enabled))
                    class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-400"
                />
                Verifica OSINT (SSL/SPF/DMARC/DNSBL)
            </label>
        </div>

        {{-- Frequenze configurabili per cliente, richiesto esplicitamente:
             "il tecnico ha sempre il potere di decidere" invece di un
             valore fisso uguale per tutti. --}}
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Raccolta dati ogni</label>
                <div class="flex items-center gap-2">
                    <input
                        type="number" min="1" max="720" name="data_collection_interval_hours"
                        value="{{ old('data_collection_interval_hours', $customer->data_collection_interval_hours ?? 3) }}"
                        class="w-24 rounded-xl border border-ink-200 px-3 py-2 text-sm"
                    />
                    <span class="text-sm text-ink-500">ore</span>
                </div>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Scansione sicurezza ogni</label>
                <div class="flex items-center gap-2">
                    <input
                        type="number" min="1" max="720" name="security_scan_interval_hours"
                        value="{{ old('security_scan_interval_hours', $customer->security_scan_interval_hours ?? 24) }}"
                        class="w-24 rounded-xl border border-ink-200 px-3 py-2 text-sm"
                    />
                    <span class="text-sm text-ink-500">ore</span>
                </div>
            </div>
        </div>

        <div class="mt-4 rounded-xl border border-brand-100 bg-brand-50/40 p-4 text-sm text-ink-700">
            I dati raccolti alimentano la bozza mensile. L'invio non è mai automatico: il team prepara, approva e invia il documento HTML definitivo.
        </div>

        <div class="mt-4 max-w-xs">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Scadenza licenza <span class="font-normal text-ink-400">(facoltativa)</span></label>
            <input
                type="date" name="agent_license_expires_at"
                value="{{ old('agent_license_expires_at', $customer->agent_license_expires_at?->format('Y-m-d')) }}"
                class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
        </div>
    </div>

    {{-- "Magazzino" degli indirizzi disponibili per il report mensile - la
         SCELTA di chi riceve un invio specifico si fa al momento
         dell'invio (monitoring-reports/show.blade.php, pulsante "Invia
         HTML al cliente"), non qui: qui si tiene solo l'elenco tra cui
         scegliere, oltre all'email principale (sempre disponibile,
         mostrata sotto per riferimento). --}}
    <div class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
        <h3 class="text-sm font-semibold text-ink-900">Email disponibili per il report</h3>
        <p class="mt-1 text-xs text-ink-500">
            L'email principale del cliente
            @if ($customer->email)
                (<span class="font-medium text-ink-700">{{ $customer->email }}</span>)
            @endif
            è sempre disponibile come destinatario. Qui aggiungi altri indirizzi che vuoi poter scegliere quando invii un report - la selezione vera e propria (quali usare per un invio specifico) si fa al momento dell'invio.
        </p>
        <div class="mt-3">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Email aggiuntive <span class="font-normal text-ink-400">(separate da virgola)</span></label>
            <input
                type="text" name="audit_recipients"
                value="{{ old('audit_recipients', $customer->audit_recipients) }}"
                placeholder="amministrazione@cliente.it, ufficiotecnico@cliente.it"
                class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
            />
        </div>

        <div class="mt-4 max-w-xs">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Giorno del mese predefinito <span class="font-normal text-ink-400">(facoltativo)</span></label>
            <input
                type="number" min="1" max="28" name="report_send_day_default"
                value="{{ old('report_send_day_default', $customer->report_send_day_default) }}"
                class="w-24 rounded-xl border border-ink-200 px-3 py-2 text-sm"
            />
            <p class="mt-1 text-xs text-ink-500">Precompila il campo quando approvi un report per questo cliente - l'invio automatico va comunque riautorizzato ogni mese.</p>
        </div>
    </div>

    {{-- Branding Manager: identità grafica del report per questo cliente
         (logo, colori, footer, disclaimer, contatti). Visibile solo in
         modifica - il caricamento del logo richiede un cliente già
         esistente (il percorso di storage usa il suo id), quindi in
         creazione ($customer non esiste ancora) la sezione non appare. --}}
    @if ($customer->exists)
        <div data-tour="client-form-branding" class="rounded-2xl border border-ink-100 bg-white p-6 shadow-sm shadow-ink-900/5">
            <h3 class="text-sm font-semibold text-ink-900">Branding del report</h3>
            <p class="mt-1 text-xs text-ink-500">
                Personalizza l'identità grafica del report mensile per questo cliente. I campi lasciati vuoti usano i valori predefiniti Wi-Fire.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Nome azienda nel report <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <input
                        type="text" name="brand_display_name"
                        value="{{ old('brand_display_name', $customer->brand_display_name) }}"
                        placeholder="{{ $customer->name }}"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    />
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Logo</label>
                    @if ($customer->brand_logo_path)
                        <div class="mb-2 flex items-center gap-3">
                            <img src="{{ $branding['logo_data_uri'] }}" alt="Logo attuale" class="h-10 w-auto rounded border border-ink-100 bg-white p-1" />
                            <label class="inline-flex items-center gap-1.5 text-xs text-ink-500">
                                <input type="checkbox" name="remove_brand_logo" value="1" class="rounded border-ink-300" />
                                Rimuovi logo attuale
                            </label>
                        </div>
                    @endif
                    <input
                        type="file" name="brand_logo" accept=".png,.jpg,.jpeg,.svg,.webp"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 file:mr-3 file:rounded-lg file:border-0 file:bg-ink-100 file:px-3 file:py-1.5 file:text-xs file:font-medium"
                    />
                    <p class="mt-1 text-xs text-ink-500">PNG, JPG, SVG o WEBP, massimo 2MB. Senza logo caricato viene usato quello Wi-Fire.</p>
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Colore principale</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="color" name="brand_primary_color_picker"
                            value="{{ old('brand_primary_color', $customer->brand_primary_color) ?: '#113ea8' }}"
                            class="h-10 w-12 cursor-pointer rounded-lg border border-ink-200"
                            oninput="this.nextElementSibling.value = this.value"
                        />
                        <input
                            type="text" name="brand_primary_color"
                            value="{{ old('brand_primary_color', $customer->brand_primary_color) }}"
                            placeholder="#113ea8"
                            class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                        />
                    </div>
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Colore secondario</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="color" name="brand_secondary_color_picker"
                            value="{{ old('brand_secondary_color', $customer->brand_secondary_color) ?: '#eef5ff' }}"
                            class="h-10 w-12 cursor-pointer rounded-lg border border-ink-200"
                            oninput="this.nextElementSibling.value = this.value"
                        />
                        <input
                            type="text" name="brand_secondary_color"
                            value="{{ old('brand_secondary_color', $customer->brand_secondary_color) }}"
                            placeholder="#eef5ff"
                            class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                        />
                    </div>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Testo footer <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <input
                        type="text" name="brand_footer_text"
                        value="{{ old('brand_footer_text', $customer->brand_footer_text) }}"
                        placeholder="Documento riservato, uso esclusivo del destinatario"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    />
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Disclaimer <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <textarea
                        name="brand_disclaimer_text" rows="2"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    >{{ old('brand_disclaimer_text', $customer->brand_disclaimer_text) }}</textarea>
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Telefono aziendale <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <input
                        type="text" name="brand_contact_phone"
                        value="{{ old('brand_contact_phone', $customer->brand_contact_phone) }}"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    />
                </div>

                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Email aziendale <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <input
                        type="email" name="brand_contact_email"
                        value="{{ old('brand_contact_email', $customer->brand_contact_email) }}"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    />
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Sito web <span class="font-normal text-ink-400">(facoltativo)</span></label>
                    <input
                        type="text" name="brand_website"
                        value="{{ old('brand_website', $customer->brand_website) }}"
                        placeholder="www.cliente.it"
                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-400 focus:outline-none focus:ring-4 focus:ring-brand-100"
                    />
                </div>
            </div>
        </div>
    @endif
</div>
