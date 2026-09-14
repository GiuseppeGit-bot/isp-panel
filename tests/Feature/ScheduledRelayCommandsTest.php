<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduledRelayCommandsTest extends TestCase
{
    /**
     * Bug reale diagnosticato a metà settembre 2026: withoutOverlapping()
     * senza parametri tiene il lucchetto anti-sovrapposizione per 1440
     * minuti (24 ore) se un'esecuzione non lo rilascia in modo pulito (un
     * crash raro e "silenzioso", non catturabile da try/catch, ha lasciato
     * relay:pull-reports fermo per giorni più volte). Una scadenza breve fa
     * sì che il sistema si sblocchi da solo al giro successivo - ma NON così
     * breve da scadere mentre il comando sta ancora girando davvero.
     *
     * relay:pull-reports non è più in questa lista dal 14/09/2026: non è
     * più schedulato tramite Schedule::command() (gira in continuo nel
     * servizio Docker dedicato "relay-poller", vedi PullRelayReports::
     * handleLoop() e il suo lucchetto interno a parte), quindi
     * withoutOverlapping() non lo riguarda più - resta solo
     * relay:sync-machines qui.
     *
     * @return array<string, int>
     */
    private function maxExpectedExpiryByCommand(): array
    {
        return [
            'relay:sync-machines' => 10,
        ];
    }

    public function test_relay_commands_have_a_short_but_safe_overlap_lock_expiry(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $maxExpiryByCommand = $this->maxExpectedExpiryByCommand();

        $relevantEvents = collect($schedule->events())
            ->filter(fn ($event): bool => str_contains($event->command, 'relay:sync-machines'));

        $this->assertCount(1, $relevantEvents, 'relay:sync-machines deve essere schedulato.');

        foreach ($relevantEvents as $event) {
            $matchedCommand = collect($maxExpiryByCommand)->keys()->first(fn (string $command): bool => str_contains($event->command, $command));
            $this->assertNotNull($matchedCommand);

            $this->assertTrue($event->withoutOverlapping, "{$event->command} deve avere withoutOverlapping() attivo.");
            $this->assertLessThanOrEqual(
                $maxExpiryByCommand[$matchedCommand],
                $event->expiresAt,
                "{$event->command}: il lucchetto non deve restare bloccato per ore (default Laravel: 1440 minuti) - deve scadere entro pochi minuti."
            );
        }
    }
}
