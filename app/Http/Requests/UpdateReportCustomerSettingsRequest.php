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
            return ['section' => ['required', 'in:branding,recipients,sections'], 'digital_activity_enabled' => ['nullable', 'boolean']];
        }

        $fields = $this->input('section') === 'branding'
            ? ['brand_display_name', 'brand_logo', 'remove_brand_logo', 'brand_primary_color', 'brand_secondary_color', 'brand_footer_text', 'brand_disclaimer_text', 'brand_contact_phone', 'brand_contact_email', 'brand_website']
            : ['audit_recipients', 'report_send_day_default'];

        return ['section' => ['required', 'in:branding,recipients,sections']]
            + array_intersect_key(parent::rules(), array_flip($fields));
    }
}
