<?php

namespace App\Support;

use App\Models\MonitoringReport;
use App\Support\Analytics\AnalyticsConfigurationResolver;
use App\Support\Analytics\AnalyticsContext;
use App\Support\Analytics\BusinessInsightSectionPipeline;

/**
 * Sprint di consolidamento interno pre Fase 2 ("Business Insight Engine
 * v1.0", 10/09/2026): prima MonitoringReportsController::print() e
 * SendMonitoringReport::execute() componevano ciascuno per conto proprio
 * la stessa sequenza (ExecutiveDashboardBuilder::build() ->
 * ExecutiveSummaryBuilder::build() -> BrandingManager::resolve() ->
 * view('monitoring-reports.print', ...)) - due punti che dovevano restare
 * sincronizzati a mano. Questa classe è l'unico punto che sa comporre il
 * documento Business Insight; entrambi i chiamanti ora le delegano quella
 * sequenza invece di ripeterla.
 *
 * Nessun comportamento cambiato in questo sprint: stessi dati, stessa
 * vista, stesso HTML prodotto - solo un punto solo da cui viene composto.
 */
class BusinessInsightDocumentRenderer
{
    public function __construct(
        private readonly ExecutiveDashboardBuilder $dashboardBuilder,
        private readonly ExecutiveSummaryBuilder $summaryBuilder,
        private readonly ReportTextResolver $text,
        private readonly BrandingManager $branding,
        private readonly BusinessInsightSectionPipeline $sections,
        private readonly AnalyticsConfigurationResolver $sectionsConfig,
    ) {}

    /**
     * I dati necessari alla vista monitoring-reports.print, SENZA
     * renderizzarla - usato da chi ha bisogno di restituire una View (es.
     * il controller, per l'anteprima nel browser) invece di una stringa
     * HTML già pronta.
     *
     * @return array{dashboard: array<string, mixed>, executiveSummary: list<string>, branding: array<string, mixed>, text: ReportTextResolver}
     */
    public function compose(MonitoringReport $report): array
    {
        $report->loadMissing('customer');

        // Fase 2 "Attività utenti disattivabile" (14/09/2026): stessa
        // configurazione a sezioni già usata dalla pipeline Analytics
        // (chiave "digital_activity" - override per cliente, altrimenti
        // globale, altrimenti attiva di default). Un solo punto la
        // risolve, la vista e la mail la ricevono già pronta invece di
        // interrogare di nuovo il DB.
        $sectionsConfig = $this->sectionsConfig->resolve($report->customer);
        $digitalActivityEnabled = $sectionsConfig['digital_activity'] ?? true;

        $dashboard = $this->dashboardBuilder->build($report, $digitalActivityEnabled);
        $analyticsSections = $this->sections->build(AnalyticsContext::fromReport($report));

        return [
            'dashboard' => $dashboard,
            'executiveSummary' => $this->summaryBuilder->build($report, $dashboard['kpis']),
            'branding' => $this->branding->resolve($report->customer),
            'text' => $this->text,
            // Risultati strutturati della pipeline: la vista attuale non li
            // usa ancora direttamente, così l'HTML V1.1 resta invariato.
            'analyticsSections' => $analyticsSections,
            'sectionsConfig' => $sectionsConfig,
        ];
    }

    /**
     * Il documento HTML completo e autosufficiente (branding/logo già
     * incorporati) - usato da chi ha bisogno della stringa finale (invio
     * email, archiviazione nelle Cartelle), non di una View.
     *
     * @return array{html: string, dashboard: array<string, mixed>, executiveSummary: list<string>, branding: array<string, mixed>, sectionsConfig: array<string, bool>}
     */
    public function render(MonitoringReport $report, ?string $documentHtml = null): array
    {
        $data = $this->compose($report);

        $html = view('monitoring-reports.print', array_merge([
            'report' => $report,
            'documentHtml' => $documentHtml,
        ], $data))->render();

        return [
            'html' => $html,
            'dashboard' => $data['dashboard'],
            'executiveSummary' => $data['executiveSummary'],
            'branding' => $data['branding'],
            'sectionsConfig' => $data['sectionsConfig'],
        ];
    }
}
