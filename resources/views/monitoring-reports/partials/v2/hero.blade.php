{{--
    Intestazione compatta (revisione 15/09/2026, richiesta esplicitamente:
    "header più piccolo, professionale, non invasivo" - via da "Generato
    il"/"v1.0", che occupavano spazio senza essere essenziali per chi apre
    il report). Eyebrow/sottotitolo configurabili dal gestionale via
    ReportTextResolver, come prima - solo la riga meta è stata ridotta al
    minimo: sottotitolo + periodo effettivo, nient'altro.

    Due loghi distinti, non più uno solo con ripiego silenzioso: quello
    Wi-Fire (a sinistra, sempre presente, permanente) e quello del cliente
    (SOLO se lo ha caricato lui stesso - nessun placeholder/icona vuota se
    manca), posizionato in fondo all'header subito dopo il periodo
    effettivo - richiesto esplicitamente il 15/09/2026 - vedi
    BrandingManager::customer_logo_data_uri/wifire_logo_data_uri.
--}}
<section id="overview" class="v2-hero v2-section v2-reveal" data-story-step="1">
    <div class="v2-hero-logos">
        <img class="v2-splash-logo v2-splash-logo-wifire" src="{{ $branding['wifire_logo_data_uri'] ?? asset('images/wifire-logo.png') }}" alt="Wi-Fire">
    </div>
    <div class="v2-hero-text">
        <p class="v2-hero-kicker">{{ ($text ?? null)?->resolve('header.eyebrow') ?? 'Wi-Fire Business Insight' }}</p>
        <h1>{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}</h1>
        <p class="v2-hero-meta">{{ ($text ?? null)?->resolve('header.subtitle') ?? 'Report Direzionale' }}</p>
    </div>
    @php
        // "Periodo effettivo" deve fermarsi al giorno vero di
        // generazione/invio, non sempre a fine mese (richiesto
        // esplicitamente, 16/09/2026: "se lo invio il 16 non puoi
        // mettermi che ho visto tutto settembre se oggi è settembre") -
        // stesso identico principio già applicato ai calcoli interni
        // (es. UpdateMonthlyMonitoringReport::withMonthlyHardwareAverages(),
        // "$periodEnd->copy()->endOfDay()->min(now())"), qui applicato
        // anche al testo mostrato in cima al report. Un report già
        // inviato resta fermo al giorno VERO dell'invio per sempre (non
        // continua a scorrere in avanti ogni volta che qualcuno lo
        // riapre), un report ancora in bozza si ferma a oggi.
        $periodEffectiveEnd = $report->sent_at ?? now();
        $periodEffectiveEnd = $periodEffectiveEnd->min($report->period_end);
    @endphp
    <div class="v2-hero-period">Periodo effettivo: dal {{ $report->period_start->format('d/m/Y') }} al {{ $periodEffectiveEnd->format('d/m/Y') }}</div>
    @if ($branding['customer_logo_data_uri'] ?? null)
        <img class="v2-splash-logo v2-splash-logo-customer" src="{{ $branding['customer_logo_data_uri'] }}" alt="{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}">
    @endif
</section>
