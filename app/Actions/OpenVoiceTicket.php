<?php

namespace App\Actions;

use App\Models\Customer;
use App\Models\CustomerSite;
use App\Services\ZammadApiService;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apre su Zammad il ticket generato da una telefonata dell'assistente
 * vocale: gruppo, proprietario, priorità e stato fissi (da config), tipo
 * "Informatica" se è un guasto internet generale, tempo di presa in carico =
 * durata della chiamata con un minimo di 10 minuti, e la trascrizione
 * allegata come file di testo.
 */
class OpenVoiceTicket
{
    public function __construct(private readonly ZammadApiService $zammad) {}

    /**
     * @return array{ticket_id: int, ticket_number: string|null, warnings: list<string>}|array{error: string}
     */
    public function __invoke(
        Customer $customer,
        ?CustomerSite $site,
        string $summary,
        string $transcript,
        int $durationSeconds,
        bool $isGeneralInternetOutage,
    ): array {
        if (! $this->zammad->isConfigured()) {
            return ['error' => 'zammad_not_configured'];
        }

        $email = $this->contactEmail($customer);
        if ($email === null) {
            return ['error' => 'customer_without_email'];
        }

        $this->zammad->syncOrganization($customer);
        $customer->refresh();
        if (! $customer->zammad_organization_id) {
            return ['error' => 'customer_not_synced_with_zammad'];
        }

        $warnings = [];
        $config = config('services.voice_ai');
        $minutes = max((int) $config['min_pickup_minutes'], (int) ceil($durationSeconds / 60));

        $payload = [
            'title' => $this->title($customer, $site, $isGeneralInternetOutage),
            'group' => $config['zammad_group'],
            'customer_id' => 'guess:'.$email,
            'organization_id' => $customer->zammad_organization_id,
            'priority' => $config['zammad_priority'],
            'state' => 'open',
            'article' => [
                'subject' => 'Chiamata assistente vocale',
                'body' => $this->body($customer, $site, $summary),
                'content_type' => 'text/plain',
                'type' => 'note',
                'sender' => 'Customer',
                'internal' => false,
                'attachments' => [[
                    'filename' => 'trascrizione-chiamata-'.now()->format('Ymd-His').'.txt',
                    'data' => base64_encode($transcript),
                    'mime-type' => 'text/plain',
                ]],
            ],
        ];

        $ownerId = $config['zammad_owner_id'] ? (int) $config['zammad_owner_id'] : $this->zammad->findUserId($config['zammad_owner_name']);
        if ($ownerId !== null) {
            $payload['owner_id'] = $ownerId;
        } else {
            $warnings[] = 'owner_not_found';
        }

        $typeField = $config['zammad_type_field'] ?: $this->zammad->ticketAttributeName('Tipo ticket');
        if ($typeField !== null) {
            $payload[$typeField] = $isGeneralInternetOutage ? $config['general_outage_type'] : $config['default_type'];
        } else {
            $warnings[] = 'ticket_type_field_not_found';
        }

        $pickupField = $config['zammad_pickup_time_field'] ?: $this->zammad->ticketAttributeName('Tempo presa in carico');
        if ($pickupField !== null) {
            $payload[$pickupField] = $minutes;
        } else {
            $warnings[] = 'pickup_time_field_not_found';
        }

        try {
            $ticket = $this->zammad->createTicket($payload);
        } catch (Throwable $exception) {
            Log::warning('Apertura ticket da chiamata AI fallita.', ['error' => $exception->getMessage()]);
            $ticket = null;
        }

        if (! $ticket || ! isset($ticket['id'])) {
            return ['error' => 'zammad_ticket_not_created'];
        }

        // Zammad deriva l'organizzazione del ticket da quella del contatto
        // cliente: un contatto creato al volo dal ticket non appartiene
        // all'organizzazione e il campo resterebbe vuoto.
        $organizationId = (int) $customer->zammad_organization_id;
        if ((int) ($ticket['organization_id'] ?? 0) !== $organizationId
            && ! $this->attachOrganization($ticket, $organizationId)) {
            $warnings[] = 'organization_not_set';
        }

        return [
            'ticket_id' => (int) $ticket['id'],
            'ticket_number' => isset($ticket['number']) ? (string) $ticket['number'] : null,
            'warnings' => $warnings,
        ];
    }

    /**
     * Inserisce il contatto cliente nell'organizzazione (come organizzazione
     * principale se ne è privo, altrimenti come aggiuntiva) e riassegna il
     * ticket. True se alla fine il ticket risulta dell'organizzazione.
     *
     * @param  array<string, mixed>  $ticket
     */
    private function attachOrganization(array $ticket, int $organizationId): bool
    {
        try {
            $contactId = (int) ($ticket['customer_id'] ?? 0);
            if ($contactId > 0) {
                $contact = $this->zammad->user($contactId) ?? [];
                $primary = (int) ($contact['organization_id'] ?? 0);

                if ($primary === 0) {
                    $this->zammad->updateUser($contactId, ['organization_id' => $organizationId]);
                } elseif ($primary !== $organizationId) {
                    $others = array_map('intval', $contact['organization_ids'] ?? []);
                    $this->zammad->updateUser($contactId, [
                        'organization_ids' => array_values(array_unique([...$others, $organizationId])),
                    ]);
                }
            }

            $updated = $this->zammad->updateTicket((int) $ticket['id'], ['organization_id' => $organizationId]);

            return (int) ($updated['organization_id'] ?? 0) === $organizationId;
        } catch (Throwable $exception) {
            Log::warning('Impossibile assegnare l\'organizzazione al ticket della chiamata AI.', [
                'ticket_id' => $ticket['id'] ?? null,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /** Email del cliente, o in mancanza quella di un contatto Danea. */
    private function contactEmail(Customer $customer): ?string
    {
        $email = $customer->email
            ?: $customer->daneaContacts()->whereNotNull('email')->where('email', '!=', '')->value('email')
            ?: $customer->daneaProfile?->email;

        return filled($email) ? trim($email) : null;
    }

    private function title(Customer $customer, ?CustomerSite $site, bool $isGeneralInternetOutage): string
    {
        $subject = $isGeneralInternetOutage ? 'Problema internet' : 'Richiesta assistenza';
        $place = $site?->name ?: $site?->city;

        return trim("{$subject} (chiamata AI) - {$customer->name}".($place ? " - {$place}" : ''));
    }

    private function body(Customer $customer, ?CustomerSite $site, string $summary): string
    {
        $lines = [$summary, '', 'Cliente: '.$customer->name];
        if ($site !== null) {
            $lines[] = 'Sede: '.($site->name ?: '').' '.($site->fullAddress() ?? '');
        }
        $lines[] = 'Ticket aperto automaticamente dall\'assistente vocale il '.now()->format('d/m/Y H:i').'.';

        return trim(implode("\n", $lines));
    }
}
