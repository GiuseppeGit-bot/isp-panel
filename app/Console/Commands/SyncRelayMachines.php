<?php

namespace App\Console\Commands;

use App\Models\Machine;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('relay:sync-machines')]
#[Description('Sincronizza sul proxy cloud le macchine autorizzate e i relativi hash token')]
class SyncRelayMachines extends Command
{
    public function handle(): int
    {
        $relayUrl = rtrim((string) config('services.relay.url'), '/');
        $controlToken = (string) config('services.relay.control_token');
        $publicKeyPath = (string) config('services.relay.public_key_path');
        if ($relayUrl === '' || $controlToken === '') {
            return self::SUCCESS;
        }

        $publicKey = $publicKeyPath !== '' && is_file($publicKeyPath)
            ? file_get_contents($publicKeyPath)
            : null;

        $machines = Machine::query()
            ->with(['customer.sites' => fn ($query) => $query
                ->whereNull('danea_excluded_at')
                ->whereNotNull('zabbix_host_group')])
            ->whereNotNull('api_token_hash')
            ->get()
            ->map(fn (Machine $machine): array => [
                'machine_id' => $machine->machine_id,
                'external_customer_id' => $machine->customer_id,
                'customer_name' => $machine->customer->name,
                'api_token_hash' => $machine->api_token_hash,
                'active' => $machine->isAgentUsable(),
                'license_expires_at' => $machine->customer->agent_license_expires_at?->toIso8601String(),
                'encryption_public_key' => $publicKey ?: null,
                'zabbix_group' => data_get($machine->configuration, 'zabbix_group')
                    ?: $machine->customer->sites->first()?->zabbix_host_group,
                // Il proxy lo restituisce all'agente al prossimo
                // license-check (ogni ciclo, anche quello leggero): unico
                // modo per far arrivare "manda ora i dati" a una macchina
                // dietro il relay, senza aprire nessuna connessione in
                // entrata verso la rete del cliente.
                'run_full_check' => $machine->shouldRunFullCheck(),
                'full_check_period_from' => $machine->full_check_period_from?->format('Y-m-d'),
                'full_check_period_to' => $machine->full_check_period_to?->format('Y-m-d'),
                'security_scan_interval_hours' => $machine->customer->security_scan_interval_hours,
            ])
            ->all();

        // BUG REALE trovato l'11/09/2026 (stesso di PullRelayReports): senza
        // ->asJson() il body parte come form-urlencoded invece di JSON, e il
        // relay Python non riesce a leggerlo correttamente - risponde comunque
        // "ok" ma i dati (incluso il flag run_full_check per "manda ora i
        // dati") non arrivano mai davvero agli agenti.
        try {
            // BUG REALE trovato il 14/09/2026: questa chiamata è invocata
            // anche da PullRelayReports via callSilently() subito dopo ogni
            // import - senza try/catch, un blip di rete qui faceva risalire
            // l'eccezione fino a relay:pull-reports e crashava anche quello
            // (exit 255), stesso problema già risolto altrove per lo stesso
            // motivo (vedi troubleshooting 11/09/2026).
            $response = Http::acceptJson()->asJson()
                ->withToken($controlToken)
                ->connectTimeout(5)
                ->timeout(20)
                ->retry(3, 500)
                ->post($relayUrl.'/api/relay/control/machines/sync', [
                    'replace' => true,
                    'machines' => $machines,
                ]);
        } catch (Throwable $exception) {
            report($exception);
            $this->warn('Connessione al relay fallita, verrà ritentata al prossimo giro: '.$exception->getMessage());

            return self::FAILURE;
        }

        if ($response->failed()) {
            $this->error('Sincronizzazione relay fallita: HTTP '.$response->status());

            return self::FAILURE;
        }

        $this->info('Macchine sincronizzate sul relay: '.count($machines));

        return self::SUCCESS;
    }
}
