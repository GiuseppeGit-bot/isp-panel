<?php

namespace App\Support\Demo;

/**
 * Dataset fittizi per la preview locale del Business Insight V2 (vedi
 * BusinessInsightDemoDataBuilder) - una classe sola, ordinata, invece di
 * array hardcoded sparsi dentro le view (richiesto esplicitamente).
 *
 * Ogni riga PC rispetta ESATTAMENTE lo shape che
 * WindowsHostReportRenderer::healthRow()/unavailableDetails() produce già
 * in produzione (stessi nomi di chiave, stesse classi di tier
 * metric-ok/medium/critical/nd e status-square-1..5) - i partial reali
 * (v2-technical-sections.blade.php, ecc.) non sanno la differenza fra
 * questi dati e quelli veri.
 *
 * Nota (15/09/2026, aggiornata): dei 3 controlli PC della Fase 3, "ore
 * medie di accensione" e "spegnimenti/riavvii anomali" (Event ID
 * 6005/6006/6008 + "Eventi Windows da verificare") sono ora implementati
 * nel template reale - qui NON si costruisce a mano lo shape già calcolato
 * da DeviceUptimeAnalyzer (rischio di disallineamento), si passano solo
 * gli eventi grezzi ('device_events', stesso formato di
 * data.user_activity.events) e BusinessInsightDemoDataBuilder li fa
 * passare dalla STESSA classe usata in produzione.
 *
 * Nota (Fase 2 "Estensione bot per dati hardware/rete", 15/09/2026,
 * aggiornata): "velocità scheda di rete"/"tipo disco"/"modello CPU" sono
 * ora raccolti davvero da monitor-local.ps1 e passano per
 * WindowsHostReportRenderer::hostFromRemoteMetrics() in produzione - qui
 * restano comunque valori di esempio fissi (di serie 1,0 Gbps/SSD, con
 * qualche PC esplicitamente a 100 Mbps per mostrare il caso "Da
 * verificare"), perché la preview locale non gira mai un vero agente.
 */
class BusinessInsightDemoScenarios
{
    /** @return array{pc_status_summary: array, activity_summary: array, presence_summary: array, security_scan_summary: array, device_events: list<array{Computer: string, Type: string, Time: string}>} */
    public function for(string $scenario): array
    {
        return match ($scenario) {
            'regular' => $this->regular(),
            'warning' => $this->warning(),
            'critical' => $this->critical(),
            default => $this->mixed(),
        };
    }

    private function regular(): array
    {
        $details = [
            $this->pc('RECEPTION-PC', '192.168.1.10', 5, ['62.0%', 'ok'], ['41.0%', 'ok'], ['9.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('UFFICIO-01', '192.168.1.11', 5, ['58.0%', 'ok'], ['38.5%', 'ok'], ['12.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('UFFICIO-02', '192.168.1.12', 5, ['70.0%', 'ok'], ['45.0%', 'ok'], ['15.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('MAGAZZINO-01', '192.168.1.13', 5, ['55.0%', 'ok'], ['50.0%', 'ok'], ['20.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('AMMINISTRAZIONE', '192.168.1.14', 5, ['66.0%', 'ok'], ['48.0%', 'ok'], ['11.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
        ];

        return [
            'pc_status_summary' => ['total' => 5, 'ok' => 5, 'medium' => 0, 'critical' => 0, 'nd' => 0, 'details' => $details, 'unavailable' => []],
            'activity_summary' => ['buckets' => ['0-2h' => 0, '2-4h' => 1, '4-6h' => 3, '6-8h' => 1, '8h+' => 0, 'N/D' => 0], 'average' => 5.4],
            'presence_summary' => [
                $this->user('DEMO\\anna.verdi', '8h 10m', '8h 10m', 'Regolare (5/5)', 'ok', '0h 20m', 'ok'),
                $this->user('DEMO\\marco.bianchi', '7h 40m', '7h 40m', 'Regolare (5/5)', 'ok', '0h 15m', 'ok'),
            ],
            'security_scan_summary' => $this->safetyScannerDays(allClean: true),
            'device_events' => [
                ['Computer' => 'RECEPTION-PC', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'RECEPTION-PC', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(18)->toIso8601String()],
            ],
        ];
    }

    private function warning(): array
    {
        $details = [
            $this->pc('RECEPTION-PC', '192.168.1.10', 5, ['60.0%', 'ok'], ['40.0%', 'ok'], ['10.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('UFFICIO-01', '192.168.1.11', 4, ['18.0%', 'medium'], ['55.0%', 'ok'], ['20.0%', 'ok'], 0, 'MEDIO (rating 4/5). Spazio su disco da monitorare (sotto il 20%).'),
            $this->pc('UFFICIO-02', '192.168.1.12', 4, ['65.0%', 'ok'], ['84.0%', 'medium'], ['22.0%', 'ok'], 0, 'MEDIO (rating 4/5). Utilizzo RAM da monitorare.', ['100 Mbps', 'medium']),
            $this->pc('MAGAZZINO-01', '192.168.1.13', 3, ['15.0%', 'medium'], ['82.0%', 'medium'], ['65.0%', 'ok'], 0, 'MEDIO (rating 3/5). Spazio su disco e RAM da monitorare.'),
            $this->pc('AMMINISTRAZIONE', '192.168.1.14', 5, ['70.0%', 'ok'], ['35.0%', 'ok'], ['8.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
        ];
        $unavailable = [
            ['name' => 'PORTATILE-TECNICO', 'description' => 'Il PC non è raggiungibile: non arrivano dati da questa macchina.', 'last_access' => '3 giorni fa'],
        ];

        return [
            'pc_status_summary' => ['total' => 6, 'ok' => 2, 'medium' => 3, 'critical' => 0, 'nd' => 1, 'details' => $details, 'unavailable' => $unavailable],
            'activity_summary' => ['buckets' => ['0-2h' => 1, '2-4h' => 2, '4-6h' => 2, '6-8h' => 1, '8h+' => 0, 'N/D' => 1], 'average' => 3.8],
            'presence_summary' => [
                $this->user('DEMO\\anna.verdi', '6h 50m', '6h 50m', 'Regolare (4/5)', 'ok', '0h 40m', 'ok'),
                $this->user('DEMO\\marco.bianchi', '4h 10m', '4h 10m', 'Da verificare (2/5)', 'medium', '2h 05m', 'medium'),
            ],
            'security_scan_summary' => $this->safetyScannerDays(allClean: true),
            // UFFICIO-01: un secondo avvio senza uno spegnimento
            // registrato in mezzo -> 1 "riavvio inatteso" (severità
            // "medium" / "Da monitorare").
            'device_events' => [
                ['Computer' => 'UFFICIO-01', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'UFFICIO-01', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(14)->toIso8601String()],
                ['Computer' => 'UFFICIO-01', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(18)->toIso8601String()],
            ],
        ];
    }

    private function critical(): array
    {
        $details = [
            $this->pc('RECEPTION-PC', '192.168.1.10', 5, ['60.0%', 'ok'], ['40.0%', 'ok'], ['10.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('SERVER-FILE', '192.168.1.20', 1, ['4.0%', 'critical'], ['95.0%', 'critical'], ['91.0%', 'critical'], 2, 'CRITICO (rating 1/5). Spazio su disco quasi esaurito, RAM e CPU sature, 2 problemi attivi.'),
            $this->pc('UFFICIO-03', '192.168.1.15', 2, ['9.0%', 'critical'], ['70.0%', 'ok'], ['30.0%', 'ok'], 1, 'CRITICO (rating 2/5). Spazio su disco quasi esaurito.'),
            $this->pc('MAGAZZINO-01', '192.168.1.13', 4, ['55.0%', 'ok'], ['80.0%', 'medium'], ['18.0%', 'ok'], 0, 'MEDIO (rating 4/5). Utilizzo RAM da monitorare.'),
        ];
        $unavailable = [
            ['name' => 'PORTATILE-TECNICO', 'description' => 'Il PC non è raggiungibile: non arrivano dati da questa macchina.', 'last_access' => '6 giorni fa'],
            ['name' => 'CASSA-02', 'description' => 'Il PC non è mai stato raggiunto.', 'last_access' => 'N/D'],
        ];

        return [
            'pc_status_summary' => ['total' => 6, 'ok' => 1, 'medium' => 1, 'critical' => 2, 'nd' => 2, 'details' => $details, 'unavailable' => $unavailable],
            'activity_summary' => ['buckets' => ['0-2h' => 2, '2-4h' => 2, '4-6h' => 1, '6-8h' => 0, '8h+' => 0, 'N/D' => 1], 'average' => 2.1],
            'presence_summary' => [
                $this->user('DEMO\\luca.neri', '2h 20m', '2h 20m', 'Da verificare (1/5)', 'critical', '4h 30m', 'critical'),
                $this->user('DEMO\\anna.verdi', '5h 00m', '5h 00m', 'Da verificare (3/5)', 'medium', '1h 10m', 'medium'),
            ],
            // Un giorno con una minaccia simulata, non risolta - esattamente
            // lo shape che security-scan-summary.blade.php si aspetta
            // (date/scanned_at/all_clean/findings).
            'security_scan_summary' => $this->safetyScannerDays(allClean: false),
            // SERVER-FILE: 3 spegnimenti anomali nel periodo -> severità
            // "critical" / "Da verificare" (soglia >= 3, vedi
            // DeviceUptimeAnalyzer::SEVERITY_CRITICAL_FROM).
            'device_events' => [
                ['Computer' => 'SERVER-FILE', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(2)->addHours(8)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(2)->addHours(15)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(9)->addHours(8)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(9)->addHours(20)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(16)->addHours(8)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(16)->addHours(11)->toIso8601String()],
            ],
        ];
    }

    private function mixed(): array
    {
        $details = [
            $this->pc('RECEPTION-PC', '192.168.1.10', 5, ['62.0%', 'ok'], ['41.0%', 'ok'], ['9.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('UFFICIO-01', '192.168.1.11', 5, ['58.0%', 'ok'], ['38.5%', 'ok'], ['12.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('UFFICIO-02', '192.168.1.12', 4, ['17.0%', 'medium'], ['70.0%', 'ok'], ['15.0%', 'ok'], 0, 'MEDIO (rating 4/5). Spazio su disco da monitorare (sotto il 20%).', ['100 Mbps', 'medium']),
            $this->pc('UFFICIO-03', '192.168.1.15', 4, ['60.0%', 'ok'], ['81.0%', 'medium'], ['20.0%', 'ok'], 0, 'MEDIO (rating 4/5). Utilizzo RAM da monitorare.'),
            $this->pc('MAGAZZINO-01', '192.168.1.13', 3, ['12.0%', 'medium'], ['85.0%', 'medium'], ['70.0%', 'ok'], 0, 'MEDIO (rating 3/5). Spazio su disco e RAM da monitorare.'),
            $this->pc('SERVER-FILE', '192.168.1.20', 1, ['4.0%', 'critical'], ['95.0%', 'critical'], ['91.0%', 'critical'], 2, 'CRITICO (rating 1/5). Spazio su disco quasi esaurito, RAM e CPU sature, 2 problemi attivi.'),
            $this->pc('AMMINISTRAZIONE', '192.168.1.14', 5, ['66.0%', 'ok'], ['48.0%', 'ok'], ['11.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
            $this->pc('CASSA-01', '192.168.1.21', 5, ['74.0%', 'ok'], ['30.0%', 'ok'], ['7.0%', 'ok'], 0, 'REGOLARE (rating 5/5). Nessuna criticità rilevata.'),
        ];
        $unavailable = [
            ['name' => 'PORTATILE-TECNICO', 'description' => 'Il PC non è raggiungibile: non arrivano dati da questa macchina.', 'last_access' => '2 giorni fa'],
            ['name' => 'CASSA-02', 'description' => 'Il PC non è mai stato raggiunto.', 'last_access' => 'N/D'],
        ];

        return [
            'pc_status_summary' => ['total' => 10, 'ok' => 4, 'medium' => 3, 'critical' => 1, 'nd' => 2, 'details' => $details, 'unavailable' => $unavailable],
            'activity_summary' => ['buckets' => ['0-2h' => 1, '2-4h' => 2, '4-6h' => 3, '6-8h' => 2, '8h+' => 1, 'N/D' => 1], 'average' => 4.7],
            'presence_summary' => [
                $this->user('DEMO\\anna.verdi', '8h 10m', '8h 10m', 'Regolare (5/5)', 'ok', '0h 20m', 'ok'),
                $this->user('DEMO\\marco.bianchi', '6h 45m', '6h 45m', 'Regolare (4/5)', 'ok', '0h 50m', 'ok'),
                $this->user('DEMO\\luca.neri', '3h 05m', '3h 05m', 'Da verificare (2/5)', 'medium', '2h 40m', 'medium'),
                $this->user('DEMO\\giulia.russo', '1h 15m', '1h 15m', 'Da verificare (1/5)', 'critical', '5h 00m', 'critical'),
            ],
            'security_scan_summary' => $this->safetyScannerDays(allClean: false),
            // Dataset misto: SERVER-FILE con 2 spegnimenti anomali
            // (severità "medium" / "Da monitorare", sotto la soglia
            // "critical" di 3) + UFFICIO-03 con 1 riavvio inatteso.
            'device_events' => [
                ['Computer' => 'SERVER-FILE', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(2)->addHours(8)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(2)->addHours(15)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addDays(9)->addHours(8)->toIso8601String()],
                ['Computer' => 'SERVER-FILE', 'Type' => 'unexpected_shutdown', 'Time' => now()->startOfMonth()->addDays(9)->addHours(20)->toIso8601String()],
                ['Computer' => 'UFFICIO-03', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'UFFICIO-03', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(13)->toIso8601String()],
                ['Computer' => 'UFFICIO-03', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(18)->toIso8601String()],
                ['Computer' => 'RECEPTION-PC', 'Type' => 'boot', 'Time' => now()->startOfMonth()->addHours(8)->toIso8601String()],
                ['Computer' => 'RECEPTION-PC', 'Type' => 'shutdown', 'Time' => now()->startOfMonth()->addHours(18)->toIso8601String()],
            ],
        ];
    }

    /**
     * @param  array{0: string, 1: string}  $disk  [valore, tier]
     * @param  array{0: string, 1: string}  $ram
     * @param  array{0: string, 1: string}  $cpu
     * @return array<string, mixed>
     */
    /**
     * @param  array{0: string, 1: string}  $networkSpeed  [valore, tier] - Fase 3 "Nuovi controlli PC" (15/09/2026): di serie 1 Gbps/regolare, esplicitato solo dove serve dimostrare un caso "Da verificare".
     */
    private function pc(
        string $name,
        string $ip,
        int $score,
        array $disk,
        array $ram,
        array $cpu,
        int $problemsCount,
        string $description,
        array $networkSpeed = ['1,0 Gbps', 'ok'],
    ): array {
        return [
            'name' => $name,
            'ip' => $ip,
            'score' => (string) $score,
            'score_tier' => 'status-square-'.$score,
            'disk' => $disk[0], 'disk_tier' => $disk[1],
            'ram' => $ram[0], 'ram_tier' => $ram[1],
            'cpu' => $cpu[0], 'cpu_tier' => $cpu[1],
            'network_speed' => $networkSpeed[0], 'network_speed_tier' => $networkSpeed[1],
            'problems' => $problemsCount === 0 ? 'Non rilevati' : (string) $problemsCount,
            'problems_detail' => $problemsCount === 0 ? 'Non rilevati' : "{$problemsCount} problemi attivi rilevati (dati di esempio).",
            'problems_tier' => $problemsCount === 0 ? 'ok' : ($problemsCount === 1 ? 'medium' : 'critical'),
            // Testo allineato a WindowsHostReportRenderer::statusDescription()
            // (stessa regola esatta, richiesta esplicitamente 15/09/2026) -
            // $description resta come parametro per leggibilità delle
            // chiamate sopra, ma il testo mostrato è sempre quello
            // "ufficiale" per punteggio, mai uno personalizzato qui.
            'description' => match (true) {
                $score === 5 => 'Le principali risorse della postazione non mostrano anomalie significative nei dati disponibili.',
                $score === 4 => 'La postazione è operativa, ma uno o più indicatori tecnici meritano monitoraggio.',
                default => 'La postazione presenta segnali tecnici da verificare, come risorse sotto soglia, eventi Windows o dati incompleti.',
            },
            'hardware' => [
                'disk_free_gb' => 120.0,
                'disk_total_gb' => 500.0,
                'disk_type' => 'SSD',
                'ram_used_gb' => 6.0,
                'ram_total_gb' => 16.0,
                'cpu_model' => 'Intel Core i5 (dato di esempio)',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function user(
        string $user,
        string $totalHours,
        string $dailyAverage,
        string $qualityLabel,
        string $qualityTier,
        string $inactivity,
        string $inactivityTier,
    ): array {
        return [
            'user' => $user,
            'total_hours' => $totalHours,
            'daily_average' => $dailyAverage,
            'quality_label' => $qualityLabel,
            'quality_tier' => $qualityTier,
            'inactivity' => $inactivity,
            'inactivity_tier' => $inactivityTier,
            'days' => [
                [
                    'date' => now()->subDays(1)->toDateString(),
                    'date_label' => now()->subDays(1)->translatedFormat('l j F Y'),
                    'first_login' => '08:55', 'last_logout' => '17:40',
                    'worked' => $totalHours, 'inactivity' => $inactivity, 'inactivity_tier' => $inactivityTier,
                    'inactivity_source' => 'estimated',
                ],
            ],
            'entries' => [
                ['pc' => 'RECEPTION-PC', 'start' => now()->subDays(1)->format('d/m/Y').' 08:55', 'end' => now()->subDays(1)->format('d/m/Y').' 17:40', 'duration' => $totalHours, 'quality' => 'Completa'],
            ],
        ];
    }

    /** @return list<array{date: string, scanned_at: string, all_clean: bool, findings: array<int, array{hostname: string, message: string, resolved: bool}>}> */
    private function safetyScannerDays(bool $allClean): array
    {
        $days = [];
        for ($i = 4; $i >= 1; $i--) {
            $date = now()->subDays($i);
            $days[] = [
                'date' => $date->toDateString(),
                'scanned_at' => $date->format('Y-m-d').' 03:00:00',
                'all_clean' => true,
                'findings' => [],
            ];
        }

        $lastDay = now();
        $days[] = [
            'date' => $lastDay->toDateString(),
            'scanned_at' => $lastDay->format('Y-m-d').' 03:00:00',
            'all_clean' => $allClean,
            'findings' => $allClean ? [] : [
                ['hostname' => 'SERVER-FILE', 'message' => 'Minaccia rilevata (dato di esempio: Trojan:Win32/Wacatac)', 'resolved' => false],
            ],
        ];

        return $days;
    }
}
