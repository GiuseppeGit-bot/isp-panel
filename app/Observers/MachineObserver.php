<?php

namespace App\Observers;

use App\Models\Machine;
use App\Models\SystemAlert;
use App\Notifications\SystemAlertNotification;
use App\Support\AlertRecipients;
use Illuminate\Support\Facades\Notification;

/**
 * Avvisa chi può vedere la scheda cliente quando una macchina passa a
 * 'blocked' (l'agente si è presentato ma la licenza/il token non sono più
 * validi, vedi AgentLicenseController::licenseBlockedResponse()) o a
 * 'offline' (nessun contatto da troppo tempo, vedi il comando schedulato
 * DetectOfflineMachines). wasChanged('status') garantisce un solo alert per
 * transizione: finché la macchina resta bloccata/offline, i tentativi
 * successivi non generano nuovi alert a raffica.
 */
class MachineObserver
{
    private const ALERT_STATUSES = ['blocked', 'offline'];

    public function updated(Machine $machine): void
    {
        if (! $machine->wasChanged('status')) {
            return;
        }

        if (! in_array($machine->status, self::ALERT_STATUSES, true)) {
            return;
        }

        $machine->loadMissing('customer');
        $machineName = $machine->hostname ?? $machine->machine_id;
        $customerName = $machine->customer->name ?? 'cliente sconosciuto';

        $title = $machine->status === 'blocked'
            ? 'Macchina bloccata'
            : 'Macchina offline';

        $message = $machine->status === 'blocked'
            ? "{$machineName} ({$customerName}) è stata bloccata: licenza agente non più valida."
            : "{$machineName} ({$customerName}) non risponde da un po' - segnata offline.";

        SystemAlert::query()->create([
            'customer_id' => $machine->customer_id,
            'machine_id' => $machine->id,
            'severity' => 'warning',
            'title' => $title,
            'message' => $message,
            'detected_at' => now(),
        ]);

        Notification::send(
            AlertRecipients::forPermission('alerts.view'),
            new SystemAlertNotification(
                level: 'warning',
                title: $title,
                message: $message,
                url: route('clients.show', ['customer' => $machine->customer_id]),
            ),
        );
    }
}
