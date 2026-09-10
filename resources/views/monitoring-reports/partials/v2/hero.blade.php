<section id="overview" class="v2-hero v2-section v2-reveal" data-story-step="1">
    <div>
        <img class="v2-splash-logo" src="{{ $branding['logo_data_uri'] ?? asset('images/wifire-logo.png') }}" alt="Wi-Fire">
        <p class="v2-hero-kicker">Business Insight</p>
        <h1>{{ ($branding['display_name'] ?? null) ?: $report->customer->name }}</h1>
        <p class="v2-hero-meta">Periodo: {{ ucfirst($report->period_start->translatedFormat('F Y')) }}</p>
    </div>
    @if (is_numeric($healthScore ?? null))
        <div class="v2-score" aria-label="Digital Health Score {{ $healthScore }}">{{ round($healthScore) }}</div>
    @endif
</section>
