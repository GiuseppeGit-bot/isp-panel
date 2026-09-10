<?php

namespace App\Services;

use App\Models\CustomerSite;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Integrazione FreeRADIUS in sola lettura.
 *
 * Legge lo stato delle sessioni PPPoE dalla tabella radacct.
 * Non esegue INSERT, UPDATE o DELETE sul database FreeRADIUS.
 */
class FreeRadiusService
{
    public function getSessionStatus(?CustomerSite $site): array
    {
        if (! $site?->radius_username) {
            return $this->notConfigured();
        }

        if (! config('freeradius.enabled', false)) {
            return [
                'is_configured' => false,
                'message' => 'Integrazione FreeRADIUS disabilitata.',
            ];
        }

        try {
            $session = DB::connection(config('freeradius.connection', 'freeradius'))
                ->table('radacct')
                ->select([
                    'username',
                    'acctsessionid',
                    'nasipaddress',
                    'framedipaddress',
                    'acctstarttime',
                    'acctstoptime',
                    'acctsessiontime',
                    'acctinputoctets',
                    'acctoutputoctets',
                    'callingstationid',
                    'acctterminatecause',
                ])
                ->where('username', $site->radius_username)
                ->whereNull('acctstoptime')
                ->orderByDesc('acctstarttime')
                ->first();

            if (! $session) {
                return [
                    'is_configured' => true,
                    'session_status' => 'offline',
                    'ip_assigned' => null,
                    'session_uptime' => null,
                    'data_usage_gb' => 0,
                    'last_check' => now()->toDateTimeString(),
                    'message' => 'Nessuna sessione PPPoE attiva.',
                ];
            }

            $inputBytes = (int) ($session->acctinputoctets ?? 0);
            $outputBytes = (int) ($session->acctoutputoctets ?? 0);
            $totalBytes = $inputBytes + $outputBytes;

            return [
                'is_configured' => true,
                'session_status' => 'active',
                'ip_assigned' => $session->framedipaddress,
                'session_uptime' => $this->formatDuration(
                    (int) ($session->acctsessiontime ?? 0)
                ),
                'data_usage_gb' => round(
                    $totalBytes / 1024 / 1024 / 1024,
                    2
                ),
                'nas_ip' => $session->nasipaddress,
                'calling_station_id' => $session->callingstationid,
                'session_id' => $session->acctsessionid,
                'started_at' => $session->acctstarttime,
                'last_check' => now()->toDateTimeString(),
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'is_configured' => true,
                'session_status' => 'error',
                'ip_assigned' => null,
                'session_uptime' => null,
                'data_usage_gb' => 0,
                'last_check' => now()->toDateTimeString(),
                'message' => 'Impossibile leggere il database FreeRADIUS.',
            ];
        }
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $parts = [];

        if ($days > 0) {
            $parts[] = $days.'g';
        }

        if ($hours > 0) {
            $parts[] = $hours.'h';
        }

        $parts[] = $minutes.'m';

        return implode(' ', $parts);
    }

    private function notConfigured(): array
    {
        return [
            'is_configured' => false,
            'message' => 'Nessuna username RADIUS configurata per il cliente.',
        ];
    }
}
