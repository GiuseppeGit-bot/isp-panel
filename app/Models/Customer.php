<?php

namespace App\Models;

use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'vat_number',
        'email',
        'phone',
        'danea_code',
        'danea_internal_id',
        'danea_extra1',
        'has_connectivity_services',
        'danea_synced_at',
        'danea_excluded_at',
        'status',
        // "Il bot" è un unico interruttore (agent_monitoring_enabled) con
        // sotto-opzioni spuntabili singolarmente - richiesto esplicitamente,
        // non più moduli scollegati tra loro come prima (quando Zabbix/OSINT
        // erano pensati per fatturazione separata, non più il caso).
        'agent_monitoring_enabled',
        'audit_zabbix_enabled',
        'audit_osint_enabled',
        'presence_tracking_enabled',
        'security_scan_enabled',
        // Ogni quanto il bot raccoglie/scansiona per questo cliente -
        // richiesto esplicitamente, "il tecnico ha sempre il potere di
        // decidere" invece di un valore fisso uguale per tutti.
        'data_collection_interval_hours',
        'security_scan_interval_hours',
        'agent_enrollment_token',
        'audit_recipients',
        'audit_email_enabled',
        'audit_email_source',
        'audit_auto_send',
        'audit_auto_send_categories',
        'report_send_day_default',
        'agent_license_expires_at',
        // Branding Manager (piano "Business Insight Engine"): identità
        // grafica del report per questo cliente - vedi App\Support\
        // BrandingManager per i valori di ripiego quando sono vuoti.
        'brand_display_name', 'brand_logo_path', 'brand_primary_color', 'brand_secondary_color',
        'brand_footer_text', 'brand_disclaimer_text', 'brand_contact_phone', 'brand_contact_email', 'brand_website',
    ];

    protected function casts(): array
    {
        return [
            'audit_zabbix_enabled' => 'boolean',
            'audit_osint_enabled' => 'boolean',
            'presence_tracking_enabled' => 'boolean',
            'security_scan_enabled' => 'boolean',
            'data_collection_interval_hours' => 'integer',
            'security_scan_interval_hours' => 'integer',
            'audit_email_enabled' => 'boolean',
            'audit_auto_send' => 'boolean',
            'audit_auto_send_categories' => 'array',
            'report_send_day_default' => 'integer',
            'agent_monitoring_enabled' => 'boolean',
            'agent_license_expires_at' => 'datetime',
            'has_connectivity_services' => 'boolean',
            'danea_synced_at' => 'datetime',
            'danea_excluded_at' => 'datetime',
            'zammad_synced_at' => 'datetime',
        ];
    }

    /**
     * True se almeno un modulo del bot Audit Centralizzato è attivo per
     * questo cliente (Zabbix e/o OSINT). Il bot va comunque considerato
     * spento del tutto se l'interruttore principale (agent_monitoring_enabled)
     * è disattivato, anche se le sotto-opzioni sono ancora spuntate.
     */
    public function hasAuditEnabled(): bool
    {
        return $this->agent_monitoring_enabled && ($this->audit_zabbix_enabled || $this->audit_osint_enabled);
    }

    /**
     * Token unico "di iscrizione" del cliente: distribuito uguale a tutti
     * i PC (via GPO, richiesto esplicitamente per non registrare ogni
     * macchina a mano una per una), usato una sola volta da ogni PC per
     * auto-registrarsi (AgentEnrollmentController::enroll()) - da quel
     * momento ogni PC ha il proprio vero token di macchina, indipendente.
     * Generato pigro (solo quando serve davvero, non a ogni creazione
     * cliente) così i clienti esistenti non ne hanno uno finché non lo si
     * mostra la prima volta.
     */
    public function ensureAgentEnrollmentToken(): string
    {
        if ($this->agent_enrollment_token === null) {
            $this->forceFill(['agent_enrollment_token' => Str::random(40)])->saveQuietly();
        }

        return $this->agent_enrollment_token;
    }

    /**
     * Come ensureAgentEnrollmentToken(), ma genera SEMPRE un nuovo token
     * anche se ne esiste già uno: quello vecchio smette immediatamente di
     * funzionare (i PC non ancora iscritti dovranno ricevere il nuovo
     * token, es. rilanciando lo script GPO) - usato dal pulsante
     * "Rigenera" nella scheda cliente.
     */
    public function regenerateAgentEnrollmentToken(): string
    {
        $this->forceFill(['agent_enrollment_token' => Str::random(40)])->saveQuietly();

        return $this->agent_enrollment_token;
    }

    /**
     * Destinatari del report come array di email, senza spazi vuoti.
     *
     * L'invio email va attivato esplicitamente (audit_email_enabled): se non
     * lo è, torna un array vuoto e il bot non manda nulla, anche se
     * audit_recipients contiene qualcosa da una configurazione precedente.
     * Se attivo, la sorgente è o l'email principale del cliente
     * (audit_email_source = 'primary', il default) o quella/e alternativa/e
     * scritte in audit_recipients (audit_email_source = 'custom').
     *
     * @return array<int, string>
     */
    public function auditRecipientsList(): array
    {
        if (! $this->audit_email_enabled) {
            return [];
        }

        if ($this->audit_email_source === 'custom') {
            if (blank($this->audit_recipients)) {
                return [];
            }

            return collect(explode(',', $this->audit_recipients))
                ->map(fn (string $email) => trim($email))
                ->filter()
                ->values()
                ->all();
        }

        return filled($this->email) ? [$this->email] : [];
    }

    /**
     * "Magazzino" degli indirizzi disponibili per il report mensile
     * unificato (SendMonitoringReport) - SEMPRE l'email principale (se
     * presente) PIÙ le email aggiuntive configurate (audit_recipients),
     * mai una scelta esclusiva tra le due: la scelta di QUALI usare per un
     * invio specifico si fa al momento dell'invio
     * (MonitoringReportWorkflowController), questo è solo l'elenco tra cui
     * scegliere. A differenza di auditRecipientsList() (usata SOLO dal
     * vecchio bot Audit, un percorso diverso), NON dipende da
     * audit_email_enabled: quel flag riguarda solo l'invio automatico del
     * vecchio bot, non deve poter nascondere destinatari disponibili per
     * l'invio manuale/programmato di un report già approvato da un
     * tecnico.
     *
     * @return array<int, string>
     */
    public function reportRecipientsList(): array
    {
        $additional = filled($this->audit_recipients)
            ? collect(explode(',', $this->audit_recipients))->map(fn (string $email) => trim($email))->filter()
            : collect();

        return collect([$this->email])
            ->filter()
            ->merge($additional)
            ->unique()
            ->values()
            ->all();
    }

    public function sites(): HasMany
    {
        return $this->hasMany(CustomerSite::class);
    }

    /**
     * Sede legale (site_type = 'legal', importata da Danea) - al massimo
     * una per cliente.
     */
    public function legalSite(): ?CustomerSite
    {
        return $this->sites()->where('site_type', 'legal')->first();
    }

    /**
     * Sede operativa (site_type = 'operational') - se il cliente non ne ha
     * ancora una configurata, mostriamo la sede legale al posto suo (vedi
     * ZammadApiService::syncOrganization()): meglio un indirizzo vero, anche
     * se è quello legale, che un campo vuoto.
     */
    public function operationalSite(): ?CustomerSite
    {
        return $this->sites()->where('site_type', 'operational')->first() ?? $this->legalSite();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function folderItems(): HasMany
    {
        return $this->hasMany(CustomerFolderItem::class);
    }

    public function daneaProfile(): HasOne
    {
        return $this->hasOne(DaneaCustomerProfile::class);
    }

    public function daneaContacts(): HasMany
    {
        return $this->hasMany(DaneaCustomerContact::class);
    }

    /**
     * Storico dei report generati dal bot Audit Centralizzato, dal più
     * recente al meno recente.
     */
    public function auditReports(): HasMany
    {
        return $this->hasMany(AuditReport::class)->orderByDesc('generated_at');
    }

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    public function machineReports(): HasMany
    {
        return $this->hasMany(MachineReport::class)->orderByDesc('generated_at');
    }

    public function monitoringReports(): HasMany
    {
        return $this->hasMany(MonitoringReport::class)->latest('period_start');
    }

    public function systemAlerts(): HasMany
    {
        return $this->hasMany(SystemAlert::class)->latest('detected_at');
    }

    public function machineSecurityScanDays(): HasMany
    {
        return $this->hasMany(MachineSecurityScanDay::class);
    }

    public function reportTemplate(): HasOne
    {
        return $this->hasOne(CustomerReportTemplate::class);
    }

    public function hasActiveAgentLicense(): bool
    {
        return $this->status === 'active'
            && $this->agent_monitoring_enabled
            && ($this->agent_license_expires_at === null
                || now()->lte($this->agent_license_expires_at->copy()->endOfDay()));
    }
}
