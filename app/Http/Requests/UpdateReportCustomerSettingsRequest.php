<?php

namespace App\Http\Requests;

class UpdateReportCustomerSettingsRequest extends UpdateCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('clients.edit') && $this->user()?->can('monitoring_reports.view');
    }

    public function rules(): array
    {
        // Fase 2 "Attività utenti disattivabile" (14/09/2026): sezione a
        // sé - non tocca $customer (va nella tabella
        // analytics_section_configurations, non fillable qui), quindi non
        // passa da array_intersect_key(parent::rules(), ...) come le
        // altre due.
        if ($this->input('section') === 'sections') {
            // Esteso il 16/09/2026: un interruttore per ciascun riquadro
            // cliccabile del report, non solo "Attività digitale" - vedi
            // MonitoringReportsController::updateCustomerSettings().
            return [
                'section' => ['required', 'in:branding,recipients,sections'],
                'details_enabled' => ['nullable', 'boolean'],
                'digital_activity_enabled' => ['nullable', 'boolean'],
                'security_enabled' => ['nullable', 'boolean'],
                'monthly_comparison_enabled' => ['nullable', 'boolean'],
                'historical_trend_enabled' => ['nullable', 'boolean'],
                'notes_enabled' => ['nullable', 'boolean'],
            ];
        }

        $fields = $this->input('section') === 'branding'
            ? ['brand_display_name', 'brand_logo', 'remove_brand_logo', 'brand_primary_color', 'brand_secondary_color', 'brand_footer_text', 'brand_disclaimer_text', 'brand_contact_phone', 'brand_contact_email', 'brand_website']
            : ['audit_recipients', 'report_send_day_default'];

        return ['section' => ['required', 'in:branding,recipients,sections']]
            + array_intersect_key(parent::rules(), array_flip($fields));
    }
}
