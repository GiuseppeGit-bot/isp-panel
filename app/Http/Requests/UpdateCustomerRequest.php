<?php

namespace App\Http\Requests;

use App\Models\AuditReportItem;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // La rotta è già dietro il middleware 'permission:clients.edit'.
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'danea_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique(Customer::class, 'danea_code')->ignore($this->route('customer')),
            ],
            'status' => ['nullable', 'in:active,suspended,archived'],

            // Audit Centralizzato - moduli indipendenti per cliente.
            'audit_zabbix_enabled' => ['nullable', 'boolean'],
            'audit_osint_enabled' => ['nullable', 'boolean'],
            'presence_tracking_enabled' => ['nullable', 'boolean'],
            'security_scan_enabled' => ['nullable', 'boolean'],
            'data_collection_interval_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'security_scan_interval_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'audit_email_enabled' => ['nullable', 'boolean'],
            'audit_email_source' => ['nullable', 'in:primary,custom'],
            'audit_recipients' => ['nullable', 'string', 'max:500'],
            'report_send_day_default' => ['nullable', 'integer', 'min:1', 'max:28'],
            'audit_auto_send' => ['nullable', 'boolean'],
            'audit_auto_send_categories' => ['nullable', 'array'],
            'audit_auto_send_categories.*' => [Rule::in(AuditReportItem::CATEGORIES)],
            'agent_monitoring_enabled' => ['nullable', 'boolean'],
            'agent_license_expires_at' => ['nullable', 'date'],

            // Branding Manager - identità grafica del report per questo
            // cliente, tutto facoltativo (vedi App\Support\BrandingManager
            // per i valori di ripiego quando vuoto).
            'brand_display_name' => ['nullable', 'string', 'max:255'],
            'brand_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'remove_brand_logo' => ['nullable', 'boolean'],
            'brand_primary_color' => ['nullable', 'string', 'regex:/^#?[0-9a-fA-F]{6}$/'],
            'brand_secondary_color' => ['nullable', 'string', 'regex:/^#?[0-9a-fA-F]{6}$/'],
            'brand_footer_text' => ['nullable', 'string', 'max:500'],
            'brand_disclaimer_text' => ['nullable', 'string', 'max:2000'],
            'brand_contact_phone' => ['nullable', 'string', 'max:50'],
            'brand_contact_email' => ['nullable', 'email', 'max:255'],
            'brand_website' => ['nullable', 'string', 'max:255'],
        ];
    }
}
