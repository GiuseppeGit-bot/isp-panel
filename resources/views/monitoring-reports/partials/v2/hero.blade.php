{{--
    Intestazione più formale (Fase 1 "Wi-Fire Business Insight", revisione
    10/09/2026, richiesto esplicitamente: "dare immediatamente la
    sensazione di un documento professionale") - eyebrow/sottotitolo/
    versione configurabili dal gestionale, stessi testi già usati da
    print-v1.blade.php (header.eyebrow/header.subtitle/header.version),
    mai duplicati con un default diverso qui. Persi quando questa
    intestazione V2 ha sostituito quella V1 (mai portati qui) - ripristinati
    14/09/2026 insieme alla data di generazione, che qui prima mancava del
    tutto.
--}}
<section id="overview" class="v2-hero v2-section v2-reveal" data-story-step="1">
    <div>
        <img class="v2-splash-logo" src="{{ $branding['logo_data_uri'] ?? asset('images/wifire-logo.png') }}" alt="Wi-Fire">
        <p class="v2-hero-kicker">{{ ($text ?? null)?->resolve('header.eyebrow') ?? 'Wi-Fire Business Insight' }}</p>
        <h1>{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}</h1>
        <p class="v2-hero-meta">
            {{ ($text ?? null)?->resolve('header.subtitle') ?? 'Report Direzionale' }}
            · Periodo: {{ ucfirst($report->period_start->translatedFormat('F Y')) }}
            · Generato il {{ now()->translatedFormat('d/m/Y H:i') }}
            · v{{ ($text ?? null)?->resolve('header.version') ?? '1.0' }}
        </p>
    </div>
    <div class="v2-hero-period">Dal {{ $report->period_start->format('d/m/Y') }} al {{ $report->period_end->format('d/m/Y') }}</div>
</section>
