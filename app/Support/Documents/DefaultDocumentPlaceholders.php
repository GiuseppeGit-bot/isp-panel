<?php

namespace App\Support\Documents;

use App\Enums\PlaceholderCategory;
use App\Models\DocumentPlaceholder;
use App\Models\DocumentTemplate;

/**
 * Catalogo di partenza dei placeholder. Vive sul DB (modificabile dall'admin):
 * qui c'è solo il seed iniziale, mai sovrascritto una volta creato. La
 * password PPPoE è volutamente assente: un contratto non deve mai contenerla.
 */
class DefaultDocumentPlaceholders
{
    /**
     * @return array<int, array{key: string, category: PlaceholderCategory, label: string, required?: bool}>
     */
    public static function definitions(): array
    {
        return [
            ['key' => 'customer.name', 'category' => PlaceholderCategory::Customer, 'label' => 'Ragione sociale', 'required' => true],
            ['key' => 'customer.vat_number', 'category' => PlaceholderCategory::Customer, 'label' => 'Partita IVA'],
            ['key' => 'customer.email', 'category' => PlaceholderCategory::Customer, 'label' => 'Email'],
            ['key' => 'customer.phone', 'category' => PlaceholderCategory::Customer, 'label' => 'Telefono'],
            ['key' => 'site.name', 'category' => PlaceholderCategory::Site, 'label' => 'Nome sede', 'required' => true],
            ['key' => 'site.address', 'category' => PlaceholderCategory::Site, 'label' => 'Indirizzo'],
            ['key' => 'site.city', 'category' => PlaceholderCategory::Site, 'label' => 'Città'],
            ['key' => 'site.province', 'category' => PlaceholderCategory::Site, 'label' => 'Provincia'],
            ['key' => 'site.postal_code', 'category' => PlaceholderCategory::Site, 'label' => 'CAP'],
            ['key' => 'site.full_address', 'category' => PlaceholderCategory::Site, 'label' => 'Indirizzo completo'],
            ['key' => 'offer.name', 'category' => PlaceholderCategory::Offer, 'label' => 'Nome offerta', 'required' => true],
            ['key' => 'offer.service_type', 'category' => PlaceholderCategory::Offer, 'label' => 'Tipo servizio'],
            ['key' => 'offer.bandwidth_down_mbps', 'category' => PlaceholderCategory::Offer, 'label' => 'Banda download (Mbps)'],
            ['key' => 'offer.bandwidth_up_mbps', 'category' => PlaceholderCategory::Offer, 'label' => 'Banda upload (Mbps)'],
            ['key' => 'offer.monthly_price', 'category' => PlaceholderCategory::Offer, 'label' => 'Canone mensile (€)'],
            ['key' => 'network.connection_type', 'category' => PlaceholderCategory::Network, 'label' => 'Tipo connessione'],
            ['key' => 'network.pppoe_username', 'category' => PlaceholderCategory::Network, 'label' => 'Username PPPoE'],
            ['key' => 'network.ip_address', 'category' => PlaceholderCategory::Network, 'label' => 'Indirizzo IP'],
            ['key' => 'network.vlan_id', 'category' => PlaceholderCategory::Network, 'label' => 'VLAN'],
            ['key' => 'document.number', 'category' => PlaceholderCategory::Document, 'label' => 'Numero documento', 'required' => true],
            ['key' => 'document.version', 'category' => PlaceholderCategory::Document, 'label' => 'Versione'],
            ['key' => 'document.date', 'category' => PlaceholderCategory::Document, 'label' => 'Data generazione'],
            ['key' => 'document.operator', 'category' => PlaceholderCategory::Document, 'label' => 'Operatore'],
            ['key' => 'quote.setup_price', 'category' => PlaceholderCategory::Quote, 'label' => 'Contributo di attivazione (€)'],
            ['key' => 'quote.valid_until', 'category' => PlaceholderCategory::Quote, 'label' => 'Valido fino al'],
            ['key' => 'quote.notes', 'category' => PlaceholderCategory::Quote, 'label' => 'Note'],
        ];
    }

    public static function sync(): void
    {
        foreach (self::definitions() as $definition) {
            DocumentPlaceholder::query()->firstOrCreate(['key' => $definition['key']], [
                'category' => $definition['category'],
                'label' => $definition['label'],
                'source' => $definition['key'],
                'is_required' => $definition['required'] ?? false,
            ]);
        }
    }

    public static function ensureDefaultTemplate(): void
    {
        DocumentTemplate::query()->firstOrCreate(['slug' => 'contratto-connettivita'], [
            'name' => 'Contratto connettività',
            'contract_type' => 'connectivity',
            'body' => <<<'HTML'
<h1>Contratto di fornitura n. {{document.number}}</h1>
<p>Data: {{document.date}} — versione {{document.version}}</p>
<h2>Cliente</h2>
<p><strong>{{customer.name}}</strong><br>P.IVA {{customer.vat_number}}<br>{{customer.email}} — {{customer.phone}}</p>
<h2>Sede di installazione</h2>
<p>{{site.name}}<br>{{site.full_address}}</p>
<h2>Offerta</h2>
<p>{{offer.name}} ({{offer.service_type}}) — {{offer.bandwidth_down_mbps}}/{{offer.bandwidth_up_mbps}} Mbps — € {{offer.monthly_price}} al mese</p>
<h2>Parametri di rete</h2>
<p>Connessione {{network.connection_type}} — utente {{network.pppoe_username}} — IP {{network.ip_address}}</p>
<p>Operatore: {{document.operator}}</p>
HTML,
        ]);
    }

    public static function ensureDefaultQuoteTemplate(): void
    {
        DocumentTemplate::query()->firstOrCreate(['slug' => 'preventivo-connettivita'], [
            'name' => 'Preventivo connettività',
            'contract_type' => 'quote',
            'body' => <<<'HTML'
<h1>Preventivo n. {{document.number}}</h1>
<p>Data: {{document.date}}</p>
<h2>Cliente</h2>
<p><strong>{{customer.name}}</strong><br>P.IVA {{customer.vat_number}}<br>{{customer.email}} — {{customer.phone}}</p>
<h2>Sede di installazione</h2>
<p>{{site.name}}<br>{{site.full_address}}</p>
<h2>Offerta proposta</h2>
<p>{{offer.name}} ({{offer.service_type}}) — {{offer.bandwidth_down_mbps}}/{{offer.bandwidth_up_mbps}} Mbps — € {{offer.monthly_price}} al mese</p>
<p>Contributo di attivazione: € {{quote.setup_price}}</p>
<p>Preventivo valido fino al: {{quote.valid_until}}</p>
<p>{{quote.notes}}</p>
<p>Operatore: {{document.operator}}</p>
HTML,
        ]);
    }
}
