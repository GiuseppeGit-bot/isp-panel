<?php

namespace App\Console\Commands;

use App\Models\Machine;
use Illuminate\Console\Command;

/**
 * L'agente sulla macchina cliente contatta il gestionale da solo (check
 * licenza/heartbeat/report, ogni 5 minuti di default); se smette di farlo
 * nessuno se ne accorge finché non arriva un contatto successivo. Questo
 * comando gira in background (vedi routes/console.php) e segna offline le
 * macchine che sono rimaste in silenzio troppo a lungo, così l'alert (via
 * MachineObserver, che scatta sul cambio di 'status') arriva anche in
 * assenza di qualunque azione dell'agente.
 */
class DetectOfflineMachines extends Command
{
    protected $signature = 'machines:detect-offline';

    protected $description = 'Segna offline le macchine che non contattano il gestionale da troppo tempo';

    /**
     * 20 minuti = circa 4 cicli mancati con l'intervallo di default (5
     * minuti): abbastanza margine per non generare falsi allarmi per un
     * singolo contatto perso (riavvio della macchina, rete instabile),
     * ma comunque rapido rispetto al report giornaliero.
     */
    private const OFFLINE_AFTER_MINUTES = 20;

    public function handle(): int
    {
        $machines = Machine::query()
            ->where('is_online', true)
            ->where('last_seen_at', '<', now()->subMinutes(self::OFFLINE_AFTER_MINUTES))
            ->get();

        foreach ($machines as $machine) {
            $machine->update([
                'status' => 'offline',
                'is_online' => false,
            ]);
        }

        $this->info("Macchine segnate offline: {$machines->count()}");

        return self::SUCCESS;
    }
}
