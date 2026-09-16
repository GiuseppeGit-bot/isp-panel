<?php

namespace Tests\Feature;

use App\Support\WindowsHostReportRenderer;
use Tests\TestCase;

class WindowsHostReportRendererTest extends TestCase
{
    public function test_health_details_preserve_available_hardware_without_inventing_missing_values(): void
    {
        $payload = ['data' => ['zabbix_hosts' => [
            ['hostid' => '1', 'host' => 'PC-HARDWARE', 'metrics' => [
                'disk_free_percent' => 50, 'ram_used_percent' => 25, 'cpu_used_percent' => 10,
                'disk_free_gb' => 100, 'disk_total_gb' => 200,
                'ram_used_gb' => 4, 'ram_total_gb' => 16, 'os' => 'Windows',
            ]],
        ], 'zabbix_problems' => []]];

        $hardware = $this->renderer()->healthDetails($payload)[0]['hardware'];

        $this->assertSame(200, $hardware['disk_total_gb']);
        $this->assertSame(4, $hardware['ram_used_gb']);
        $this->assertSame('Windows', $hardware['os']);
        $this->assertArrayNotHasKey('disk_type', $hardware);
        $this->assertArrayNotHasKey('cpu_model', $hardware);
        // Sottotesti (GB/modello CPU) commentati per ora nel partial
        // (richiesto esplicitamente, 16/09/2026: colonne più sottili) - il
        // dato resta comunque disponibile in $hardware (verificato sopra),
        // solo non stampato; la vista non produce più questo testo finché
        // il commento resta lì.
        $html = view('monitoring-reports.partials.v2.hardware-value', ['pc' => ['hardware' => $hardware], 'kind' => 'disk'])->render();
        $this->assertStringNotContainsString('100 GiB liberi / 200 GiB', $html);
    }

    public function test_v2_technical_section_does_not_render_the_repeated_hardware_detail_list(): void
    {
        $html = view('monitoring-reports.partials.v2-technical-sections', [
            'report' => (object) [
                'pc_status_summary' => [
                    'details' => [[
                        'name' => 'PC-HARDWARE',
                        'ip' => '192.168.1.10',
                        'score' => 5,
                        'score_tier' => 'status-square-5',
                        'disk' => '70.0%',
                        'disk_tier' => 'ok',
                        'ram' => '25.0%',
                        'ram_tier' => 'ok',
                        'cpu' => '10.0%',
                        'cpu_tier' => 'ok',
                        'problems' => 'Non rilevati',
                        'problems_tier' => 'ok',
                        'description' => 'OK',
                        'hardware' => ['os' => 'Windows 11 Pro', 'disk_total_gb' => 200],
                    ]],
                    'unavailable' => [],
                ],
                'security_scan_summary' => [],
            ],
        ])->render();

        $this->assertStringNotContainsString('Hardware · PC-HARDWARE', $html);
        $this->assertStringContainsString('PC-HARDWARE', $html);
    }

    private function renderer(): WindowsHostReportRenderer
    {
        return app(WindowsHostReportRenderer::class);
    }

    public function test_mentions_a_high_cpu_load_in_the_description_but_stays_silent_when_normal(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-CPU-ALTA', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 92.0]],
                    ['hostid' => '2', 'host' => 'PC-CPU-NORMALE', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 12.0]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('Il carico del processore richiede attenzione.', $html);
        // "nella norma" non compare mai in descrizione (testo libero, solo
        // menzionato quando alto) - ma la percentuale ORA compare comunque
        // in tabella, ha una colonna propria ("CPU").
        $this->assertStringNotContainsString('Il carico del processore è nella norma', $html);
        $this->assertStringContainsString('<td class="metric-critical">92.0%</td>', $html);
        $this->assertStringContainsString('<td class="metric-ok">12.0%</td>', $html);
    }

    /**
     * "Note attive" ridefinite (15/09/2026, richiesto esplicitamente): mai
     * un riferimento a Zabbix, solo problemi VERI del PC. "Zabbix agent is
     * not available"/"Active checks are not available" sono problemi del
     * MONITORAGGIO (l'agente/sensore non risponde), non del PC - restano
     * fuori sia da "Note attive" sia dal punteggio (un blip del
     * monitoraggio non deve marcare il PC come critico).
     */
    public function test_monitoring_only_zabbix_problems_are_excluded_from_active_notes_and_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-MONITORAGGIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [
                    ['name' => 'Zabbix agent is not available (or nodata for 30m)', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'Active checks are not available', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                ],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('Non rilevati', $pc['problems']);
        $this->assertStringNotContainsString('Zabbix', $pc['problems_detail']);
        $this->assertSame('5', $pc['score']);
    }

    /**
     * Un problema reale (un servizio Windows non in esecuzione, disco
     * pieno, ecc.) deve continuare a comparire nelle Note attive - il
     * filtro toglie solo il "rumore" del monitoraggio, non i problemi
     * veri. NON deve più però abbassare il punteggio (correzione
     * 16/09/2026, richiesta esplicitamente: "le note attive sono una
     * stronzata, voglio una valutazione oggettiva" - i problemi Zabbix
     * dipendono troppo dal template/dalla configurazione del cliente per
     * essere un segnale oggettivo; il punteggio ora usa solo disco/RAM/
     * CPU, eventi Windows ed eventuale rete lenta, vedi rating()).
     */
    public function test_a_genuine_windows_service_problem_still_appears_in_active_notes(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-SERVIZIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [
                    ['name' => 'Un servizio del PC non è in esecuzione', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                ],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('1', $pc['problems']);
        $this->assertStringContainsString('Un servizio del PC non è in esecuzione', $pc['problems_detail']);
        $this->assertSame('5', $pc['score']);
    }

    /**
     * Eventi Windows da verificare (spegnimenti anomali/riavvii inattesi,
     * vedi DeviceUptimeAnalyzer) e velocità di rete sotto 1 Gbps ORA
     * pesano sul punteggio al posto dei problemi Zabbix (correzione
     * 16/09/2026) - iniettati nel payload da
     * UpdateMonthlyMonitoringReport::withDeviceUptimeSignals(), qui
     * simulati direttamente nei metrics per testare rating() in
     * isolamento da quel merge.
     */
    public function test_windows_events_severity_and_slow_network_lower_the_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-EVENTI', 'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                        'windows_events_severity' => 'critical', 'network_speed' => '100 Mbps',
                    ]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        // Disco/RAM/CPU regolari da soli darebbero 5; -2 eventi Windows
        // critici, -1 rete sotto 1 Gbps = 2.
        $this->assertSame('2', $pc['score']);
    }

    public function test_missing_windows_events_data_does_not_penalize_the_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-SENZA-EVENTI', 'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                    ]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('5', $pc['score']);
    }

    /**
     * Bug reale segnalato il 16/09/2026: un PC con RAM media di periodo
     * 78,4% (verde, sotto soglia) mostrava comunque Stato 4 senza nessuna
     * colonna gialla/rossa - rating() leggeva l'istantaneo grezzo
     * (ram_used_percent), non la media mostrata in tabella
     * (ram_used_percent_avg, vedi monthlyOrInstant()). Ora deve usare la
     * stessa fonte, altrimenti il punteggio è incomprensibile per chi
     * legge il report.
     */
    public function test_score_uses_the_period_average_shown_in_the_table_not_the_raw_instant_snapshot(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-MEDIA', 'metrics' => [
                        'disk_free_percent' => 50,
                        // Istantaneo alto (avrebbe fatto scendere lo Stato),
                        // ma la media del periodo, quella mostrata in tabella,
                        // resta sotto soglia.
                        'ram_used_percent' => 95,
                        'ram_used_percent_avg' => 78.4,
                        'cpu_used_percent' => 10,
                    ]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('5', $pc['score']);
    }

    public function test_zabbix_inactivity_periods_without_a_real_user_do_not_appear_in_presence_by_user(): void
    {
        // presenceByUser() è raggruppata per PERSONA (richiesto
        // esplicitamente, "per utente è più comodo") - i periodi di
        // inattività Zabbix (PC spento/irraggiungibile) non hanno un
        // utente vero associato, restano fuori da questa vista (restano
        // comunque nella descrizione di ogni PC in "Salute PC", vedi
        // zabbixInactivitySummary()).
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 10,
                    ]],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                        'activity' => ['intervals' => [['started_at' => '2026-09-05T08:00:00+00:00', 'minutes' => 90]]],
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertSame([], $presence);
    }

    public function test_lists_each_individual_inactivity_period_zabbix_found_not_just_the_total(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                        'activity' => [
                            'hours' => 142.5, 'daily_average' => 7.1, 'cycles' => 2, 'anomalous' => false,
                            'intervals' => [
                                ['started_at' => '2026-09-15T20:00:00+00:00', 'minutes' => 600],
                                ['started_at' => '2026-09-10T08:00:00+00:00', 'minutes' => 60],
                            ],
                        ],
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('Spento/irraggiungibile: il 15/09/2026 alle 22:00 per 600 minuti, il 10/09/2026 alle 10:00 per 60 minuti.', $html);
        // Nessun tag HTML "crudo": la cella dove finisce passa da e(), un
        // tag qui apparirebbe scritto per esteso invece di essere disegnato.
        $this->assertStringNotContainsString('<ul', $html);
    }

    public function test_shows_todays_first_and_last_screen_unlock_from_this_pcs_own_security_log(): void
    {
        // Sblocco schermo DI QUESTO PC (non del Domain Controller - vedi
        // ADMonitorPro.psm1::Get-RemoteComputersMetrics): il segnale di
        // presenza vera confermato con dati reali, diverso dal login/
        // logout del DC (solo autenticazioni di rete, mai affidabile).
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 10,
                        'FirstUnlockToday' => '2026-09-03T08:32:00', 'LastUnlockToday' => '2026-09-03T18:05:00', 'UnlockCountToday' => 7,
                    ]],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('Oggi: primo sblocco schermo alle 08:32, ultimo alle 18:05 (7 sblocchi).', $html);
    }

    public function test_says_nothing_about_todays_presence_when_the_pc_was_never_unlocked(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 10,
                    ]],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringNotContainsString('sblocco schermo', $html);
    }

    public function test_shows_the_last_windows_update_installed_on_this_pc_via_winrm(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 10,
                        'LastUpdateId' => 'KB5044284', 'LastUpdateInstalledOn' => '2026-08-12',
                    ]],
                ]],
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('Ultimo aggiornamento Windows installato il 12/08/2026 (KB5044284).', $html);
    }

    public function test_says_nothing_about_windows_updates_when_the_data_is_missing(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // Nessuna colonna dedicata "Ultimo aggiornamento Windows" (tolta
        // su richiesta esplicita) - senza il dato, la frase libera in
        // descrizione (windowsUpdateSummary()) semplicemente non compare.
        $this->assertStringNotContainsString('installato il', $html);
        $this->assertStringNotContainsString('Ultimo aggiornamento Windows', $html);
    }

    public function test_colors_the_cpu_column_by_the_same_thresholds_used_for_the_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-OK', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 50.0]],
                    ['hostid' => '2', 'host' => 'PC-MEDIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 85.0]],
                    ['hostid' => '3', 'host' => 'PC-CRITICO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 95.0]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('<td class="metric-ok">50.0%</td>', $html);
        $this->assertStringContainsString('<td class="metric-medium">85.0%</td>', $html);
        $this->assertStringContainsString('<td class="metric-critical">95.0%</td>', $html);
    }

    public function test_says_nothing_about_inactivity_periods_when_zabbix_has_none(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                        'activity' => ['hours' => 720.0, 'daily_average' => 24.0, 'cycles' => 0, 'anomalous' => false],
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringNotContainsString('Spento/irraggiungibile:', $html);
    }

    public function test_flags_an_anomalous_number_of_shutdowns_in_the_description(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10,
                        'activity' => ['hours' => 40.0, 'daily_average' => 1.3, 'cycles' => 65, 'anomalous' => true],
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('65', $html);
        $this->assertStringContainsString('anomalo', $html);
    }

    public function test_renders_one_row_per_pc_with_a_colored_square_per_exact_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '101',
                    'host' => 'WIN-PROD-RDP',
                    'name' => 'WIN-PROD-RDP',
                    'status' => '0',
                    'interfaces' => [['ip' => '192.168.16.106']],
                    'metrics' => [
                        'disk_free_gb' => 222.93, 'disk_total_gb' => 253.40, 'disk_free_percent' => 88.0,
                        'ram_total_gb' => 3.96, 'ram_used_gb' => 3.08, 'ram_used_percent' => 77.4,
                        'cpu_used_percent' => 6.0,
                    ],
                ]],
                'zabbix_problems' => [[
                    'name' => 'Un servizio del PC non è in esecuzione',
                    'clock' => 1746701200,
                    'hosts' => [['hostid' => '101']],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // Una sola tabella con una riga per PC, non una tabella per host.
        $this->assertSame(1, substr_count($html, '<table'));
        // "RAM media"/"CPU media" (richiesto esplicitamente, 11/09/2026:
        // il Business Insight è mensile, RAM/CPU vanno mostrate come media
        // del periodo, non come singola lettura) - "Disco libero" resta
        // invariato, è sempre l'ultima rilevazione, mai una media.
        // "Note attive" tolta dalla tabella (richiesta esplicitamente, 16/09/2026).
        $this->assertStringContainsString(
            '<th>Nome</th><th>IP/DNS</th><th>Stato</th><th>Disco libero</th><th>RAM media</th><th>CPU media</th><th>Descrizione stato</th>',
            $html
        );
        // Dato solo da Zabbix in questo payload (nessun remote_metrics) -
        // segno "†" richiesto esplicitamente (16/09/2026) per i PC il cui
        // dato non viene da un agente diretto sulla postazione.
        $this->assertStringContainsString('<td>WIN-PROD-RDP •</td>', $html);
        $this->assertStringContainsString('192.168.16.106', $html);
        $this->assertStringContainsString('88.0%', $html);
        $this->assertStringContainsString('77.4%', $html);
        // La CPU (6.0%, usata comunque per il rating) ha ora una colonna
        // propria - "Inattività"/"Media ore" sono state tolte.
        $this->assertStringContainsString('<td class="metric-ok">6.0%</td>', $html);
        // Quadrato colorato + voto nella colonna Stato per il punteggio
        // esatto - correzione 16/09/2026: i problemi Zabbix ("Note attive")
        // non pesano più sul punteggio (restano solo come colonna
        // informativa, vedi rating()), quindi disco/RAM/CPU tutti regolari
        // danno 5/5 anche con un problema Zabbix elencato.
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        $this->assertStringContainsString('REGOLARE (rating 5/5)', $html);
        $this->assertStringNotContainsString('—', $html);
        // Solo tag/classi ammessi da ReportHtmlSanitizer: sopravvive a un
        // salvataggio manuale.
        $this->assertStringNotContainsString('<div', $html);
        $this->assertStringNotContainsString('<svg', $html);
        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_falls_back_to_the_local_disk_when_no_zabbix_host_is_available(): void
    {
        $payload = [
            'hostname' => 'PC-SENZA-ZABBIX',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'disk' => [['FreeBytes' => 10737418240, 'SizeBytes' => 107374182400, 'UsedPct' => 90]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('PC-SENZA-ZABBIX', $html);
        $this->assertStringContainsString('N/D', $html); // RAM/CPU non disponibili sul solo agente locale
    }

    public function test_renders_one_row_per_zabbix_host_not_only_the_agent_pc(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    ['hostid' => '2', 'host' => 'PC-LUCA', 'name' => 'PC-LUCA', 'metrics' => ['disk_free_percent' => 5, 'ram_used_percent' => 95, 'cpu_used_percent' => 92]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // Dato solo da Zabbix in questo payload - segno "†" richiesto
        // esplicitamente (16/09/2026).
        $this->assertStringContainsString('<td>PC-MARIO •</td>', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        $this->assertStringContainsString('<td>PC-LUCA •</td>', $html);
        $this->assertStringContainsString('class="status-square-1">1</td>', $html);
        // Una sola riga per PC, non duplicata.
        $this->assertSame(1, substr_count($html, 'PC-MARIO'));
        $this->assertSame(1, substr_count($html, 'PC-LUCA'));
    }

    /**
     * "Apparati di rete" non è più dentro $report->html (tolta su
     * richiesta esplicita - vedi il commento su render()), quindi né gli
     * apparati né il loro stato/voto compaiono più nell'html generato:
     * solo networkDevices() (dati puri, per la sezione fissa lato
     * gestionale) li conosce.
     */
    public function test_keeps_network_devices_out_of_the_editable_html_but_returns_them_as_data(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    [
                        'hostid' => '9', 'host' => 'Switch PoE UBNT', 'name' => 'Switch PoE UBNT', 'status' => '0',
                        'interfaces' => [['ip' => '192.168.1.2']], 'is_network_device' => true,
                        'metrics' => [
                            'firmware_current' => '1.2.0',
                            'firmware_latest' => '1.4.0',
                            'firmware_update_status' => 'update_available',
                        ],
                    ],
                    [
                        'hostid' => '10', 'host' => 'Firewall_RouterOS', 'name' => 'Firewall_RouterOS', 'status' => '0',
                        'interfaces' => [['ip' => '192.168.1.1']], 'is_network_device' => true,
                        'metrics' => ['no_telemetry' => true],
                    ],
                ],
                'zabbix_problems' => [[
                    'name' => 'Unavailable by ICMP ping',
                    'clock' => 1746701200,
                    'hosts' => [['hostid' => '10']],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // Il PC vero resta nella tabella principale, con voto. Dato solo
        // da Zabbix in questo payload - segno "†" richiesto esplicitamente
        // (16/09/2026), mai la parola "Zabbix" (verificato sotto).
        $this->assertStringContainsString('<td>PC-MARIO •</td>', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        $this->assertStringNotContainsString('Apparati di rete', $html);
        $this->assertStringNotContainsString('Switch PoE UBNT', $html);
        // Il report è per il cliente: non deve mai nominare il tool di
        // monitoraggio interno usato per raccoglierlo.
        $this->assertStringNotContainsString('Zabbix', $html);

        $devices = $this->renderer()->networkDevices($payload);

        $this->assertCount(2, $devices);
        $switch = collect($devices)->firstWhere('name', 'Switch PoE UBNT');
        $this->assertNotNull($switch);
        $this->assertSame('192.168.1.2', $switch['ip']);
        $this->assertSame('ok', $switch['status_tier']);
        $this->assertSame('Regolare', $switch['status_label']);
        $this->assertSame('1.2.0', $switch['firmware_current']);
        $this->assertSame('critical', $switch['firmware_tier']);
        $this->assertSame('Da aggiornare (ultima: 1.4.0)', $switch['firmware_label']);

        $firewall = collect($devices)->firstWhere('name', 'Firewall_RouterOS');
        $this->assertNotNull($firewall);
        $this->assertSame('critical', $firewall['status_tier']);
        $this->assertSame('Problema rilevato', $firewall['status_label']);
        $this->assertStringContainsString('Unavailable by ICMP ping', $firewall['problems']);
    }

    public function test_deduplicates_pcs_and_network_devices_from_the_same_payload(): void
    {
        $pc = ['hostid' => '1', 'host' => 'PC-MARIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]];
        $switch = [
            'hostid' => '9', 'host' => 'SW-CORE', 'status' => '0',
            'interfaces' => [['ip' => '192.168.1.2']], 'is_network_device' => true,
            'metrics' => ['firmware_current' => '1.2.0'],
        ];
        $payload = [
            'data' => ['zabbix_hosts' => [$pc, $pc, $switch, $switch], 'zabbix_problems' => []],
        ];

        $html = $this->renderer()->render($payload);
        $devices = $this->renderer()->networkDevices($payload);

        $this->assertSame(1, substr_count($html, '<td>PC-MARIO •</td>'));
        $this->assertCount(1, $devices);
        $this->assertSame('SW-CORE', $devices[0]['name']);
        $this->assertSame('Verifica non configurata', $devices[0]['firmware_label']);
    }

    /**
     * Ordine richiesto esplicitamente: password in scadenza, PC (tabella
     * principale), e per ultimi i PC senza dati sufficienti - i meno
     * urgenti da leggere, in fondo. Né "Presenze e ore rilevate dalle
     * sessioni Windows" né "Apparati di rete" compaiono più qui (tolte su
     * richiesta esplicita - vedi i commenti su render()).
     */
    public function test_orders_the_report_sections_passwords_then_pcs_then_nd(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-MARIO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    ['hostid' => '2', 'host' => 'PC-SENZA-DATI', 'metrics' => ['no_telemetry' => true]],
                    [
                        'hostid' => '9', 'host' => 'Switch PoE UBNT', 'name' => 'Switch PoE UBNT', 'status' => '0',
                        'interfaces' => [['ip' => '192.168.1.2']], 'is_network_device' => true,
                        'metrics' => ['no_telemetry' => true],
                    ],
                ],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'period_from' => '2026-09-01T00:00:00Z',
                    'period_to' => '2026-09-03T12:00:00Z',
                    'totals' => [[
                        'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO', 'Hours' => 15.5,
                        'DailyAverageHours' => 7.75, 'DaysWithActivity' => 2, 'Sessions' => 4, 'IncompleteSessions' => 0,
                    ]],
                ],
                'password_expiry' => [[
                    'Count' => 1,
                    'value' => [['DisplayName' => 'Mario Rossi', 'SamAccountName' => 'mario.rossi', 'DaysLeft' => 5]],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $passwordsPos = strpos($html, 'Password in scadenza');
        $pcTablePos = strpos($html, 'Salute PC (1)');
        $ndPos = strpos($html, 'PC senza dati disponibili');

        $this->assertNotFalse($passwordsPos);
        $this->assertNotFalse($pcTablePos);
        $this->assertNotFalse($ndPos);
        $this->assertLessThan($pcTablePos, $passwordsPos);
        $this->assertLessThan($ndPos, $pcTablePos);
        $this->assertStringContainsString('<h3>Salute PC (1)</h3><table class="health-table">', $html);
        $this->assertStringNotContainsString('Presenze e ore rilevate dalle sessioni Windows', $html);
        $this->assertStringNotContainsString('Apparati di rete', $html);
    }

    /**
     * Un <details>/<summary> ("Leggi di più") era stato provato per le
     * descrizioni lunghe - tolto: Tiptap appiattisce questi tag in testo
     * semplice non appena il report viene aperto nell'editor (nessuno
     * schema per loro), incollando "Leggi di più" al testo successivo
     * senza nemmeno uno spazio - verificato per davvero nell'editor. Resta
     * solo il carattere più piccolo, testo sempre intero e visibile.
     */
    public function test_shows_the_full_description_always_never_behind_a_toggle(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [['hostid' => '1', 'host' => 'PC-CRITICO', 'metrics' => [
                    'disk_free_percent' => 5, 'ram_used_percent' => 95, 'cpu_used_percent' => 92,
                ]]],
                'zabbix_problems' => [[
                    'name' => 'Un servizio del PC non è in esecuzione',
                    'clock' => 1746701200,
                    'hosts' => [['hostid' => '1']],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('<td class="status-description">', $html);
        $this->assertStringNotContainsString('<details>', $html);
        $this->assertStringNotContainsString('Leggi di più', $html);
        $this->assertStringContainsString('CRITICO (rating 1/5)', $html);
    }

    public function test_lists_every_expiring_password_individually_not_as_a_count(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'disk' => [['FreeBytes' => 1073741824, 'SizeBytes' => 10737418240, 'UsedPct' => 90]],
                'password_expiry' => [[
                    'Count' => 2,
                    'value' => [
                        ['DisplayName' => 'Mario Rossi', 'SamAccountName' => 'mario.rossi', 'DaysLeft' => 5, 'PasswordLastSet' => '/Date(1781072657264)/'],
                        ['DisplayName' => 'Luca Bianchi', 'SamAccountName' => 'luca.bianchi', 'DaysLeft' => -10, 'PasswordLastSet' => '/Date(1760091912097)/'],
                    ],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('Password in scadenza (2)', $html);
        $this->assertStringContainsString('Mario Rossi', $html);
        $this->assertStringContainsString('Scade tra 5 giorni', $html);
        $this->assertStringContainsString('Luca Bianchi', $html);
        $this->assertStringContainsString('Scaduta da 10 giorni', $html);
        // Mai un numero aggregato al posto dell'elenco.
        $this->assertStringNotContainsString('2 password', $html);
    }

    public function test_password_expiry_colors_fill_the_entire_expiry_cell(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'password_expiry' => [[
                    'Count' => 5,
                    'value' => [
                        ['DisplayName' => 'Scaduta', 'DaysLeft' => -2],
                        ['DisplayName' => 'Una settimana', 'DaysLeft' => 7],
                        ['DisplayName' => 'Due settimane', 'DaysLeft' => 14],
                        ['DisplayName' => 'Un mese', 'DaysLeft' => 30],
                        ['DisplayName' => 'Regolare', 'DaysLeft' => 31],
                    ],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('<td class="password-expiry-critical">Scaduta da 2 giorni</td>', $html);
        $this->assertStringContainsString('<td class="password-expiry-critical">Scade tra 7 giorni</td>', $html);
        $this->assertStringContainsString('<td class="password-expiry-warning">Scade tra 14 giorni</td>', $html);
        $this->assertStringContainsString('<td class="password-expiry-caution">Scade tra 30 giorni</td>', $html);
        $this->assertStringContainsString('<td class="password-expiry-ok">Scade tra 31 giorni</td>', $html);
    }

    public function test_prefers_metrics_collected_directly_by_our_own_agent_over_zabbix(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [['hostid' => '1', 'host' => 'PC-MARIO', 'metrics' => ['no_telemetry' => true]]],
                'zabbix_problems' => [],
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'pc-mario.devivo.lan', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'OS' => 'Windows 11 Pro', 'IPAddress' => '192.168.1.20',
                        'CpuCores' => 8, 'CpuUsedPercent' => 12.5, 'ProcessCount' => 180,
                        'RamTotalBytes' => 17179869184, 'RamFreeBytes' => 8589934592, 'RamUsedPercent' => 50.0,
                        'DiskTotalBytes' => 256000000000, 'DiskFreeBytes' => 128000000000, 'DiskFreePercent' => 50.0,
                        'LoggedOnUser' => 'mario.rossi',
                    ]],
                ]],
                'password_expiry' => [[
                    'Count' => 1,
                    'value' => [['DisplayName' => 'Mario Rossi', 'SamAccountName' => 'mario.rossi', 'DaysLeft' => 3]],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('192.168.1.20', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        // La CPU (12.5%, sotto le soglie di attenzione) ha una colonna
        // propria ("CPU"), colorata ok.
        $this->assertStringContainsString('<td class="metric-ok">12.5%</td>', $html);
        // La password dell'utente collegato su QUESTO pc appare nella sua
        // riga (colonna Descrizione stato), non solo nell'elenco generico sotto.
        $this->assertStringContainsString('Mario Rossi: scade tra 3 giorni', $html);
    }

    /**
     * Fase 2 "Estensione bot per dati hardware/rete" (15/09/2026): un
     * agente aggiornato manda anche velocita' di rete/CPU/tipo disco -
     * finiscono nella stessa riga hardware gia' usata per disco/RAM/CPU.
     */
    public function test_maps_hardware_and_network_fields_from_an_updated_agent_payload(): void
    {
        $payload = ['data' => ['remote_metrics' => [[
            'Count' => 1,
            'value' => [[
                'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                'CpuCores' => 12, 'RamTotalBytes' => 1, 'RamFreeBytes' => 1, 'RamUsedPercent' => 40.0,
                'DiskTotalBytes' => 1, 'DiskFreeBytes' => 1, 'DiskFreePercent' => 50.0,
                'LastBootUpTime' => '2026-09-10T06:00:00Z',
                'NetworkAdapterName' => 'Ethernet', 'NetworkSpeedBps' => 1000000000,
                'CpuModel' => 'Intel Core i5-9500T', 'CpuLogicalProcessors' => 6, 'CpuMaxClockMhz' => 2200,
                'DiskTypeLabel' => 'NVMe',
            ]],
        ]]]];

        $details = $this->renderer()->healthDetails($payload);
        $hardware = $details[0]['hardware'];

        $this->assertSame('Intel Core i5-9500T', $hardware['cpu_model']);
        $this->assertSame(6, $hardware['cpu_threads']);
        $this->assertSame(2200, $hardware['cpu_frequency_mhz']);
        $this->assertSame('NVMe', $hardware['disk_type']);
        $this->assertSame('1,0 Gbps', $details[0]['network_speed']);
        $this->assertSame('ok', $details[0]['network_speed_tier']);

        $html = $this->renderPcHealthTable($details);
        $this->assertStringContainsString('<td class="metric-ok" data-insight-key="network_speed"', $html);
        $this->assertStringContainsString('1,0 Gbps', $html);
    }

    /**
     * Un agente non ancora aggiornato non manda questi campi: il report
     * deve restare invariato (nessun errore, "Dato non disponibile" dove
     * serve) - stessa garanzia gia' verificata per gli altri dati opzionali.
     */
    public function test_stays_backward_compatible_with_a_payload_without_the_new_hardware_fields(): void
    {
        $payload = ['data' => ['remote_metrics' => [[
            'Count' => 1,
            'value' => [[
                'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                'CpuCores' => 8, 'RamTotalBytes' => 1, 'RamFreeBytes' => 1, 'RamUsedPercent' => 40.0,
                'DiskTotalBytes' => 1, 'DiskFreeBytes' => 1, 'DiskFreePercent' => 50.0,
            ]],
        ]]]];

        $details = $this->renderer()->healthDetails($payload);
        $hardware = $details[0]['hardware'];

        $this->assertArrayNotHasKey('cpu_model', $hardware);
        $this->assertArrayNotHasKey('disk_type', $hardware);
        $this->assertSame('Dato non disponibile', $details[0]['network_speed']);

        $html = $this->renderPcHealthTable($details);
        $this->assertStringContainsString('Dato non disponibile', $html);
    }

    /**
     * Sotto 1 Gbps il dato tecnico e' "da verificare" (arancio), MAI un
     * guasto certo - stessa soglia gia' usata per la fonte Zabbix.
     */
    public function test_a_100_mbps_link_is_classified_as_medium_and_a_gigabit_link_as_ok(): void
    {
        $slow = ['data' => ['remote_metrics' => [[
            'Count' => 1,
            'value' => [['Host' => 'PC-LENTO', 'Name' => 'PC-LENTO', 'Reachable' => true, 'RamUsedPercent' => 40.0, 'NetworkSpeedBps' => 100000000]],
        ]]]];
        $fast = ['data' => ['remote_metrics' => [[
            'Count' => 1,
            'value' => [['Host' => 'PC-VELOCE', 'Name' => 'PC-VELOCE', 'Reachable' => true, 'RamUsedPercent' => 40.0, 'NetworkSpeedBps' => 1000000000]],
        ]]]];

        $this->assertStringContainsString('<td class="metric-medium" data-insight-key="network_speed"', $this->renderPcHealthTable($this->renderer()->healthDetails($slow)));
        $this->assertStringContainsString('<td class="metric-ok" data-insight-key="network_speed"', $this->renderPcHealthTable($this->renderer()->healthDetails($fast)));
    }

    /**
     * Indurimento (15/09/2026, richiesto esplicitamente dopo il debug
     * reale della Fase 2): NetworkSpeedBps arriva da un payload JSON
     * esterno, mai tipizzato a monte - una stringa numerica valida deve
     * funzionare come un numero vero.
     */
    public function test_accepts_a_numeric_string_network_speed(): void
    {
        $payload = ['data' => ['remote_metrics' => [[
            'Count' => 1,
            'value' => [['Host' => 'PC-STRINGA', 'Name' => 'PC-STRINGA', 'Reachable' => true, 'RamUsedPercent' => 40.0, 'NetworkSpeedBps' => '1000000000']],
        ]]]];

        $details = $this->renderer()->healthDetails($payload);

        $this->assertSame('1,0 Gbps', $details[0]['network_speed']);
    }

    /**
     * Un valore malformato (stringa non numerica, array) non deve MAI
     * generare un TypeError che blocca l'intero report - deve solo
     * risultare "Dato non disponibile", come qualunque altro dato mancante.
     */
    public function test_a_malformed_network_speed_value_does_not_break_the_report(): void
    {
        foreach (['errore', ['non', 'un', 'numero'], (object) ['x' => 1]] as $malformed) {
            $payload = ['data' => ['remote_metrics' => [[
                'Count' => 1,
                'value' => [['Host' => 'PC-MALFORMATO', 'Name' => 'PC-MALFORMATO', 'Reachable' => true, 'RamUsedPercent' => 40.0, 'NetworkSpeedBps' => $malformed]],
            ]]]];

            $details = $this->renderer()->healthDetails($payload);

            $this->assertSame('Dato non disponibile', $details[0]['network_speed']);
            $this->assertStringContainsString('Dato non disponibile', $this->renderPcHealthTable($details));
        }
    }

    /** @param  list<array<string, mixed>>  $details  da WindowsHostReportRenderer::healthDetails() */
    private function renderPcHealthTable(array $details): string
    {
        return view('monitoring-reports.partials.v2-technical-sections', [
            'report' => (object) [
                'pc_status_summary' => ['details' => $details, 'unavailable' => []],
                'security_scan_summary' => [],
            ],
        ])->render();
    }

    public function test_falls_back_to_zabbix_data_for_a_pc_our_agent_could_not_reach(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '55', 'host' => 'pc-mario.devivo.lan', 'name' => 'PC-MARIO',
                    'interfaces' => [['ip' => '10.0.0.5']],
                    'metrics' => ['disk_free_percent' => 60, 'ram_used_percent' => 40, 'cpu_used_percent' => 20],
                ]],
                'zabbix_problems' => [],
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [['Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => false, 'Error' => 'WinRM non raggiungibile']],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('10.0.0.5', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        $this->assertStringNotContainsString('WinRM non raggiungibile o non abilitato', $html);
    }

    public function test_keeps_a_zabbix_only_host_with_no_matching_entry_in_our_own_collection(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '77', 'host' => 'PC-LUCA', 'name' => 'PC-LUCA',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [],
                'remote_metrics' => [['Count' => 0, 'value' => []]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // "Zabbix-only" per davvero qui (remote_metrics vuoto) - segno "†"
        // richiesto esplicitamente (16/09/2026).
        $this->assertStringContainsString('<td>PC-LUCA •</td>', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
    }

    public function test_puts_a_pc_with_insufficient_data_in_a_separate_section_not_the_main_table(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    [
                        'hostid' => '1', 'host' => 'PC-OK', 'name' => 'PC-OK',
                        'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                    ],
                    [
                        'hostid' => '10711', 'host' => 'DESKTOP-RECEPTION', 'name' => 'DESKTOP-RECEPTION',
                        'interfaces' => [['ip' => '185.112.62.11']],
                        'metrics' => [
                            'os' => null, 'computer_name' => null, 'cpu_cores' => null,
                            'disk_free_percent' => null, 'ram_used_percent' => null, 'cpu_used_percent' => null,
                            'no_telemetry' => true,
                        ],
                    ],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // Solo Zabbix in questo payload (nessun remote_metrics) - segno "†"
        // richiesto esplicitamente (16/09/2026). DESKTOP-RECEPTION invece
        // finisce nella sezione "senza dati", non marcato: non è un dato
        // Zabbix, è l'assenza totale di dato.
        $this->assertStringContainsString('<td>PC-OK •</td>', $html);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        // La sezione a parte, non righe grigie nella tabella principale.
        $this->assertStringContainsString('PC senza dati disponibili (1)', $html);
        $this->assertStringContainsString('DESKTOP-RECEPTION', $html);
        $this->assertStringContainsString('Il PC non è raggiungibile: non arrivano dati da questa macchina.', $html);
        // Niente riferimenti tecnici a Zabbix/WinRM/agente nella spiegazione.
        $this->assertStringNotContainsString('Zabbix', $html);
        $this->assertStringNotContainsString('WinRM', $html);
    }

    public function test_puts_a_pc_our_agent_could_not_reach_in_the_separate_section(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'pc-spento.devivo.lan', 'Name' => 'PC-SPENTO', 'Reachable' => false,
                        'Error' => 'WinRM non raggiungibile',
                    ]],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringContainsString('PC senza dati disponibili (1)', $html);
        $this->assertStringContainsString('PC-SPENTO', $html);
        $this->assertStringNotContainsString('WinRM', $html);
    }

    public function test_lists_a_domain_computer_with_no_monitoring_data_at_all_in_the_separate_section_with_last_logon(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO', 'name' => 'PC-MARIO',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [],
                'computers_all' => [[
                    'Count' => 2,
                    'value' => [
                        ['Name' => 'PC-MARIO', 'Host' => 'pc-mario.devivo.lan', 'OS' => 'Windows 11 Pro', 'Online' => true],
                        ['Name' => 'PC-NON-MONITORATO', 'Host' => 'pc-non-monitorato.devivo.lan', 'OS' => 'Windows 10 Pro', 'Online' => false, 'LastLogonDate' => '/Date(1787555533561)/'],
                    ],
                ]],
            ],
        ];

        $html = $this->renderer()->render($payload);

        // PC-MARIO ha già una riga con dati veri (da zabbix_hosts): non va
        // duplicato nella sezione senza dati.
        $this->assertSame(1, substr_count($html, 'PC-MARIO'));
        $this->assertStringContainsString('PC senza dati disponibili (1)', $html);
        $this->assertStringContainsString('PC-NON-MONITORATO', $html);
        $this->assertStringContainsString('24/08/2026', $html);
        $this->assertStringContainsString('Il PC non è mai stato raggiunto.', $html);
    }

    /**
     * Tolta su richiesta esplicita: era ridondante con il grafico a torta
     * fisso "Distribuzione stato PC" (MonitoringReport::pc_status_summary,
     * mai dentro $report->html - vedi status-pie-chart.blade.php), che
     * mostra già la stessa distribuzione OK/Medio/Critico/N-D.
     */
    public function test_never_renders_the_summary_table_regardless_of_how_many_pcs(): void
    {
        $manyPcs = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-OK', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    ['hostid' => '2', 'host' => 'PC-MEDIO', 'metrics' => ['disk_free_percent' => 15, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    ['hostid' => '3', 'host' => 'PC-CRITICO', 'metrics' => ['disk_free_percent' => 5, 'ram_used_percent' => 95, 'cpu_used_percent' => 92]],
                    ['hostid' => '4', 'host' => 'PC-ND', 'metrics' => ['no_telemetry' => true]],
                ],
                'zabbix_problems' => [],
            ],
        ];
        $onePc = [
            'hostname' => 'PC-SOLO',
            'data' => [
                'zabbix_hosts' => [['hostid' => '1', 'host' => 'PC-SOLO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]]],
                'zabbix_problems' => [],
            ],
        ];

        $this->assertStringNotContainsString('Riepilogo PC monitorati', $this->renderer()->render($manyPcs));
        $this->assertStringNotContainsString('Riepilogo PC monitorati', $this->renderer()->render($onePc));
    }

    public function test_reports_no_active_problems_when_there_are_none(): void
    {
        $payload = [
            'hostname' => 'PC-OK',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1',
                    'host' => 'PC-OK',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        // "Note attive" non è più una colonna della tabella narrativa
        // (richiesto esplicitamente, 16/09/2026) - il dato resta comunque
        // in healthDetails() (usato dalla tabella strutturata/popup).
        $pc = $this->renderer()->healthDetails($payload)[0];
        $this->assertSame('Non rilevati', $pc['problems']);

        $html = $this->renderer()->render($payload);
        $this->assertStringContainsString('class="status-square-5">5</td>', $html);
        $this->assertStringContainsString('REGOLARE (rating 5/5)', $html);
    }

    public function test_health_details_exposes_active_problem_text_for_the_v2_tutorial(): void
    {
        $payload = [
            'hostname' => 'PC-ALERT',
            'data' => [
                'zabbix_hosts' => [[
                    'hostid' => '1',
                    'host' => 'PC-ALERT',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10],
                ]],
                'zabbix_problems' => [[
                    'name' => 'Spazio disco basso',
                    'clock' => 1_788_861_600,
                    'hosts' => [['hostid' => '1']],
                ]],
            ],
        ];

        $details = $this->renderer()->healthDetails($payload);

        $this->assertSame('1', $details[0]['problems']);
        $this->assertStringContainsString('Spazio disco basso', $details[0]['problems_detail']);
    }

    public function test_summary_counts_matches_the_rendered_table(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-OK', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                    ['hostid' => '2', 'host' => 'PC-ND', 'metrics' => ['no_telemetry' => true]],
                ],
                'zabbix_problems' => [],
                'computers_all' => [[
                    'Count' => 1,
                    'value' => [['Name' => 'PC-DOMINIO', 'Host' => 'pc-dominio.devivo.lan', 'OS' => 'Windows 10 Pro', 'Online' => false]],
                ]],
            ],
        ];

        $counts = $this->renderer()->summaryCounts($payload);

        $this->assertSame(['total' => 3, 'ok' => 1, 'medium' => 0, 'critical' => 0, 'nd' => 2], $counts);
    }

    public function test_unavailable_details_exposes_non_communicating_pcs_for_the_v2_table(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-ND', 'metrics' => ['no_telemetry' => true]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $unavailable = $this->renderer()->unavailableDetails($payload);

        $this->assertCount(1, $unavailable);
        $this->assertSame('PC-ND', $unavailable[0]['name']);
        // Testo unificato "dati mancanti" (15/09/2026, richiesto
        // esplicitamente) - parla solo di dati insufficienti, mai di
        // "raggiungibilità" tecnica (linguaggio più semplice per un
        // lettore non tecnico).
        $this->assertSame('I dati della postazione non sono sufficienti per una valutazione completa nel periodo.', $unavailable[0]['description']);
    }

    public function test_activity_histogram_buckets_pcs_by_daily_average_hours(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-1', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10, 'activity' => ['daily_average' => 1.0]]],
                    ['hostid' => '2', 'host' => 'PC-2', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10, 'activity' => ['daily_average' => 7.5]]],
                    ['hostid' => '3', 'host' => 'PC-3', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10, 'activity' => ['daily_average' => 8.5]]],
                    // Nessun dato di attività (Zabbix senza il trigger per questo host).
                    ['hostid' => '4', 'host' => 'PC-4', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $histogram = $this->renderer()->activityHistogram($payload);

        $this->assertSame([
            '0-2h' => 1, '2-4h' => 0, '4-6h' => 0, '6-8h' => 1, '8h+' => 1, 'N/D' => 1,
        ], $histogram['buckets']);
        // Media solo sui 3 PC con dato reale: (1.0 + 7.5 + 8.5) / 3 = 5.67,
        // arrotondata a una cifra decimale.
        $this->assertSame(5.7, $histogram['average']);
    }

    public function test_activity_histogram_average_is_null_when_no_pc_has_the_data(): void
    {
        $payload = [
            'hostname' => 'PC-OK',
            'data' => [
                'zabbix_hosts' => [['hostid' => '1', 'host' => 'PC-OK', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]]],
                'zabbix_problems' => [],
            ],
        ];

        $histogram = $this->renderer()->activityHistogram($payload);

        $this->assertNull($histogram['average']);
        $this->assertSame(1, $histogram['buckets']['N/D']);
    }

    /**
     * "Totali per utente e PC"/"Dettaglio giornaliero" (render()) e
     * "Sessioni rilevate"/"Accessi falliti" non sono più dentro
     * $report->html - la sezione "Presenze e ore rilevate dalle sessioni
     * Windows" è stata tolta su richiesta esplicita (ridondante con la
     * sezione fissa "Presenze per utente", vedi presenceByUser() sotto).
     */
    /**
     * Bug reale, segnalato dall'utente: sblocchi/accessi ravvicinati che si
     * chiudono a vicenda quasi subito (windows_activity.ps1,
     * "nuovo_evento_inizio") producevano decine di sessioni da 0 minuti in
     * fila - rumore senza nessuna presenza reale da mostrare.
     */
    public function test_zero_minute_sessions_are_filtered_out_as_noise(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T06:22:00Z', 'End' => '2026-09-01T06:22:00Z', 'Minutes' => 0, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T06:22:10Z', 'End' => '2026-09-01T06:22:10Z', 'Minutes' => 0, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence[0]['entries']);
        $this->assertSame('8h 0m', $presence[0]['entries'][0]['duration']);
    }

    public function test_quality_uses_words_instead_of_a_raw_fraction(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-02T07:00:00Z', 'End' => '2026-09-02T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-03T07:00:00Z', 'End' => null, 'Minutes' => 60, 'Complete' => false],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertSame('Buono (2/3)', $presence[0]['quality_label']);
        $this->assertSame('medium', $presence[0]['quality_tier']);
    }

    public function test_a_day_under_one_hour_of_presence_does_not_appear_at_all(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // Un solo accesso di 20 minuti in un giorno: rumore,
                        // non deve comparire affatto (né nei totali né nel
                        // dettaglio) - richiesto esplicitamente ("se non
                        // rileviamo meno di 1 ora di acceso non lo mettiamo
                        // neanche nel report").
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T07:20:00Z', 'Minutes' => 20, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-02T07:00:00Z', 'End' => '2026-09-02T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence[0]['entries']);
        $this->assertSame('8h 0m', $presence[0]['entries'][0]['duration']);
        $this->assertSame('8h 0m', $presence[0]['total_hours']);
    }

    public function test_a_day_over_ten_hours_does_not_appear_at_all(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // 11 ore in un giorno solo: quasi certamente un
                        // logout mancato, non un dato vero su cui basare un
                        // controllo di presenza - richiesto esplicitamente
                        // di NON mostrarlo affatto (in un primo tempo
                        // restava visibile con un avviso, tolto perché
                        // toglieva credibilità a tutto il resto).
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T06:00:00Z', 'End' => '2026-09-01T17:00:00Z', 'Minutes' => 660, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-02T07:00:00Z', 'End' => '2026-09-02T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence[0]['entries']);
        $this->assertCount(1, $presence[0]['days']);
        $this->assertSame('8h 0m', $presence[0]['total_hours']);
        $this->assertSame('8h 0m', $presence[0]['daily_average']);
    }

    public function test_known_non_human_windows_accounts_are_excluded_from_presence_by_user(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // Account creati/gestiti da Windows, mai una persona
                        // reale - "Presenze per utente" li mostrava come
                        // fossero dipendenti (segnalato: "troppo confusionaria").
                        ['User' => 'DEVIVO\\defaultuser0', 'Computer' => 'PC-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T09:00:00Z', 'Minutes' => 120, 'Complete' => true],
                        ['User' => 'DEVIVO\\Administrator', 'Computer' => 'PC-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T09:00:00Z', 'Minutes' => 120, 'Complete' => true],
                        ['User' => 'DEVIVO\\PC-1$', 'Computer' => 'PC-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T09:00:00Z', 'Minutes' => 120, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence);
        $this->assertSame('DEVIVO\\mario', $presence[0]['user']);
    }

    public function test_lenovo_temporary_profile_accounts_are_excluded(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // Profilo temporaneo creato da Lenovo Vantage/
                        // Windows Update durante l'installazione di un
                        // driver - mai una persona reale (segnalato: decine
                        // di righe "lenovo_tmp_XXXXX").
                        ['User' => 'DESKTOP-1\\lenovo_tmp_dwtnOAWA', 'Computer' => 'DESKTOP-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T09:00:00Z', 'Minutes' => 120, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'DESKTOP-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence);
        $this->assertSame('DEVIVO\\mario', $presence[0]['user']);
    }

    public function test_a_user_whose_only_sessions_are_filtered_out_as_noise_does_not_appear_at_all(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // Un solo accesso di 5 minuti in un giorno: sotto la
                        // soglia minima, va scartato del tutto - senza il
                        // fix, restava una riga "fantasma" con ogni colonna
                        // a N/D invece di sparire (segnalato: "perché c'è
                        // questa cosa così").
                        ['User' => 'DEVIVO\\miriana', 'Computer' => 'PC-1', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T07:05:00Z', 'Minutes' => 5, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(0, $presence);
    }

    public function test_any_same_day_gap_between_sessions_counts_as_inactivity(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        // Qualunque buco nella giornata conta, non solo un
                        // blocco schermo (il registro non distingue un
                        // blocco automatico della policy NIS2 da un logout
                        // normale seguito da un nuovo login - richiesto
                        // esplicitamente di contarli comunque entrambi).
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T11:00:00Z', 'Minutes' => 240, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T13:00:00Z', 'End' => '2026-09-01T17:00:00Z', 'Minutes' => 240, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertSame('2h 0m', $presence[0]['inactivity']);
        $this->assertSame('estimated', $presence[0]['days'][0]['inactivity_source']);
    }

    public function test_real_zabbix_idle_data_replaces_the_estimate_when_available(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T11:00:00Z', 'Minutes' => 240, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T13:00:00Z', 'End' => '2026-09-01T17:00:00Z', 'Minutes' => 240, 'Complete' => true],
                    ],
                ],
                // Mouse/tastiera davvero fermi 30 minuti, non le 2 ore che
                // la stima dai buchi tra sessioni calcolerebbe - il dato
                // reale deve sostituire la stima, non affiancarla.
                'zabbix_idle_intervals' => [
                    'PC-MARIO' => [
                        ['started_at' => '2026-09-01T11:00:00Z', 'minutes' => 30],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertSame('30m', $presence[0]['inactivity']);
        $this->assertSame('zabbix', $presence[0]['days'][0]['inactivity_source']);
    }

    public function test_zabbix_idle_data_is_clipped_to_the_working_span(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T15:00:00Z', 'Minutes' => 480, 'Complete' => true],
                    ],
                ],
                // Un intervallo di inattività che inizia PRIMA del login e
                // finisce DOPO il logout - deve contare solo la parte
                // dentro l'orario di lavoro (7-15), non i 60 minuti interi.
                'zabbix_idle_intervals' => [
                    'PC-MARIO' => [
                        ['started_at' => '2026-09-01T06:45:00Z', 'minutes' => 60],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertSame('45m', $presence[0]['inactivity']);
    }

    public function test_days_summary_shows_first_login_last_logout_worked_time_and_inactivity(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T07:00:00Z', 'End' => '2026-09-01T11:00:00Z', 'Minutes' => 240, 'Complete' => true],
                        ['User' => 'DEVIVO\\mario', 'Computer' => 'PC-MARIO', 'Start' => '2026-09-01T13:00:00Z', 'End' => '2026-09-01T17:00:00Z', 'Minutes' => 240, 'Complete' => true],
                    ],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);
        $day = $presence[0]['days'][0];

        $this->assertSame('09:00', $day['first_login']);
        $this->assertSame('19:00', $day['last_logout']);
        $this->assertSame('8h 0m', $day['worked']);
        $this->assertSame('2h 0m', $day['inactivity']);
    }

    public function test_windows_sessions_data_only_feeds_presence_by_user_not_the_editable_html(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'period_from' => '2026-09-01T00:00:00Z',
                    'period_to' => '2026-09-03T12:00:00Z',
                    'totals' => [[
                        'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO', 'Hours' => 15.5,
                        'DailyAverageHours' => 7.75, 'DaysWithActivity' => 2, 'Sessions' => 4, 'IncompleteSessions' => 1,
                    ]],
                    'daily_totals' => [[
                        'Date' => '2026-09-02', 'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO',
                        'Hours' => 7.5, 'Sessions' => 2, 'IncompleteSessions' => 0,
                    ]],
                    'sessions' => [[
                        'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO',
                        'Start' => '2026-09-02T06:00:00Z', 'End' => '2026-09-02T13:30:00Z', 'Minutes' => 450,
                        'StartReason' => 'login', 'EndReason' => 'lock', 'Complete' => true,
                    ]],
                    'events' => [[
                        'Time' => '2026-09-02T14:00:00Z', 'Computer' => 'PC-MARIO',
                        'User' => 'DEVIVO\\mario.rossi', 'Type' => 'sleep', 'Label' => 'Sospensione',
                    ]],
                ],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringNotContainsString('Presenze e ore rilevate dalle sessioni Windows', $html);
        $this->assertStringNotContainsString('Totali per utente e PC', $html);
        $this->assertStringNotContainsString('Sessioni rilevate', $html);
        $this->assertStringNotContainsString('Sospensione', $html);

        $presence = $this->renderer()->presenceByUser($payload);

        $this->assertCount(1, $presence);
        $this->assertSame('DEVIVO\\mario.rossi', $presence[0]['user']);
        $this->assertSame('7h 30m', $presence[0]['total_hours']);
        $this->assertSame('Regolare (1/1)', $presence[0]['quality_label']);
        // Solo la sessione vera: gli eventi di sistema (sospensione ecc.)
        // sono un concetto per PC, non per persona - restano fuori da
        // questa vista (vedi il commento su presenceByUser()).
        $this->assertCount(1, $presence[0]['entries']);
        $this->assertSame('PC-MARIO', $presence[0]['entries'][0]['pc']);
        $this->assertSame('Completa', $presence[0]['entries'][0]['quality']);
    }

    public function test_presence_by_user_does_not_leak_the_raw_start_end_reason_codes(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [[
                        'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO',
                        'Start' => '2026-09-02T06:00:00Z', 'End' => '2026-09-02T13:30:00Z', 'Minutes' => 450,
                        'StartReason' => 'login', 'EndReason' => 'lock', 'Complete' => true,
                    ]],
                ],
            ],
        ];

        $presence = $this->renderer()->presenceByUser($payload);
        $entry = $presence[0]['entries'][0];

        // StartReason/EndReason (login, unlock, lock...) sono gergo tecnico
        // tolto su richiesta esplicita - non devono comparire da nessuna
        // parte nella riga, nemmeno nel dettaglio.
        $this->assertNotContains('login', $entry);
        $this->assertNotContains('lock', $entry);
    }

    /**
     * Bug reale, segnalato dall'utente: con "sessions"/"events" ma senza
     * "totals"/"daily_totals" (dettaglio ora tutto in "Presenze per
     * utente", vedi presenceByUser()), questa sezione mostrava titolo e
     * paragrafo introduttivo seguiti dal vuoto - sembrava una sezione rotta
     * invece che semplicemente spostata altrove.
     */
    public function test_shows_nothing_when_only_sessions_and_events_exist_without_totals_or_daily_totals(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [],
                'zabbix_problems' => [],
                'user_activity' => [
                    'status' => 'available',
                    'sessions' => [[
                        'User' => 'DEVIVO\\mario.rossi', 'Computer' => 'PC-MARIO',
                        'Start' => '2026-09-02T06:00:00Z', 'End' => '2026-09-02T13:30:00Z', 'Minutes' => 450,
                        'Complete' => true,
                    ]],
                    'events' => [[
                        'Time' => '2026-09-02T14:00:00Z', 'Computer' => 'PC-MARIO',
                        'User' => 'DEVIVO\\mario.rossi', 'Type' => 'sleep', 'Label' => 'Sospensione',
                    ]],
                ],
            ],
        ];

        $html = $this->renderer()->render($payload);

        $this->assertStringNotContainsString('Presenze e ore rilevate dalle sessioni Windows', $html);

        // Il dato non è perso: resta nella sezione fissa "Presenze per utente".
        $presence = $this->renderer()->presenceByUser($payload);
        $this->assertCount(1, $presence);
        $this->assertCount(1, $presence[0]['entries']);
    }

    public function test_activity_histogram_prefers_real_windows_sessions_over_pc_uptime(): void
    {
        $payload = [
            'data' => [
                'user_activity' => ['status' => 'available', 'totals' => [
                    ['DailyAverageHours' => 7.5],
                    ['DailyAverageHours' => 8.5],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-1',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10, 'activity' => ['daily_average' => 1.0]],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $histogram = $this->renderer()->activityHistogram($payload);

        $this->assertSame('windows_sessions', $histogram['source']);
        $this->assertSame(1, $histogram['buckets']['6-8h']);
        $this->assertSame(1, $histogram['buckets']['8h+']);
        $this->assertSame(8.0, $histogram['average']);
    }

    /**
     * "Windows Event Forwarding non configurato" mostrava un messaggio
     * nel corpo modificabile - non più, da quando la sezione è stata
     * tolta da lì (vedi il test sopra): con WEF non configurato,
     * presenceByUser() semplicemente non ha sessioni da mostrare, e
     * "Presenze per utente" resta silenziosamente assente (stessa idea di
     * renderNetworkDevices() senza apparati), niente titolo seguito dal
     * vuoto.
     */
    public function test_stays_silent_in_the_editable_html_when_windows_event_forwarding_is_not_configured(): void
    {
        $html = $this->renderer()->render([
            'data' => [
                'user_activity' => [
                    'status' => 'not_configured',
                    'message' => 'Windows Event Forwarding non configurato.',
                    'period_from' => '2026-09-01',
                    'period_to' => '2026-09-03',
                ],
            ],
        ]);

        $this->assertStringNotContainsString('Dati non disponibili', $html);
        $this->assertStringNotContainsString('Windows Event Forwarding', $html);

        $presence = $this->renderer()->presenceByUser([
            'data' => [
                'user_activity' => [
                    'status' => 'not_configured',
                    'message' => 'Windows Event Forwarding non configurato.',
                ],
            ],
        ]);

        $this->assertSame([], $presence);
    }

    /**
     * Richiesto esplicitamente (16/09/2026): un segno sul nome per i PC il
     * cui dato viene solo dal sistema di monitoraggio di rete, MAI la
     * parola "Zabbix" nel report - il cliente non è tecnico.
     */
    public function test_marks_a_zabbix_only_pc_but_never_a_pc_reached_directly(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-DIRETTO', 'name' => 'PC-DIRETTO', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'remote_metrics' => [['Count' => 1, 'value' => [
                    ['Host' => 'PC-DIRETTO', 'Name' => 'PC-DIRETTO', 'Reachable' => true, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 10, 'DiskFreePercent' => 50],
                ]]],
                'zabbix_problems' => [],
            ],
        ];

        $pcs = $this->renderer()->healthDetails($payload);

        $this->assertCount(1, $pcs);
        $this->assertSame('PC-DIRETTO', $pcs[0]['name']);
        $this->assertFalse($pcs[0]['monitoring_only_source']);

        $html = $this->renderer()->render($payload);
        $this->assertStringNotContainsString('•', $html);
        $this->assertStringNotContainsString('Zabbix', $html);
    }

    public function test_marks_a_zabbix_only_pc_in_health_details_without_altering_the_matching_name(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-SOLO-ZABBIX', 'name' => 'PC-SOLO-ZABBIX', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [],
            ],
        ];

        $pcs = $this->renderer()->healthDetails($payload);

        // 'name' resta pulito (nessun simbolo) - DeviceUptimeAnalyzer::
        // mergeIntoPcDetails() lo usa per abbinare eventi avvio/spegnimento
        // per nome; il flag distinto permette al livello di rendering di
        // decidere se mostrare il segno.
        $this->assertSame('PC-SOLO-ZABBIX', $pcs[0]['name']);
        $this->assertTrue($pcs[0]['monitoring_only_source']);
    }

    /**
     * "Note attive" ripulita anche dalle notifiche di software da
     * aggiornare (richiesto esplicitamente, 16/09/2026: "levami le
     * stupidaggini come l'aggiornamento di Google") - non impediscono né
     * peggiorano il funzionamento del PC, sono solo informazioni.
     */
    public function test_software_update_notices_are_excluded_from_active_notes_and_score(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'PC-AGGIORNAMENTI', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [
                    ['name' => 'Google Chrome: update available', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'Aggiornamento disponibile per Adobe Reader', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'Software obsoleto rilevato: 7-Zip 19.0', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                ],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('Non rilevati', $pc['problems']);
        $this->assertSame('5', $pc['score']);
    }

    /**
     * Controllo incrociato CPU con Zabbix (richiesto esplicitamente,
     * 16/09/2026, dopo aver visto molti PC ancora con medie CPU basse
     * nonostante i fix del bot già fatti - il rollout dell'agente
     * aggiornato non è ancora ovunque): sotto il 25%, se Zabbix rileva un
     * valore più alto per lo stesso PC, va mostrato quello. "Se Zabbix
     * mette la media a 50 e il bot a 20, mette quello di Zabbix" (parole
     * dell'utente).
     */
    public function test_uses_the_higher_zabbix_cpu_reading_when_the_agent_average_is_under_25_percent(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 20,
                        'CpuUsedPercentAvg' => 20,
                    ]],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 50],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('50.0%', $pc['cpu']);
    }

    /**
     * Sopra il 25% l'agente resta l'unica fonte, anche se Zabbix indica un
     * valore diverso (più alto o più basso) - nessuna ragione di dubitare
     * di un dato già ragionevole.
     */
    public function test_ignores_zabbix_cpu_when_the_agent_average_is_already_25_percent_or_above(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 50, 'RamUsedPercent' => 30, 'CpuUsedPercent' => 40,
                        'CpuUsedPercentAvg' => 40,
                    ]],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 90],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('40.0%', $pc['cpu']);
    }

    /**
     * Unione vera bot<->Zabbix campo per campo (richiesto esplicitamente,
     * 16/09/2026: "il bot manda i dati, se nel report manca un dato cerca
     * in Zabbix, se non lo trova N/D, idem viceversa") - non solo per la
     * CPU (che ha già il suo controllo incrociato sotto il 25%): quando il
     * bot non ha raccolto RAM/disco/velocità rete per un PC ma Zabbix sì
     * per lo stesso host, si mostra il dato di Zabbix invece di N/D.
     */
    public function test_falls_back_to_zabbix_for_ram_disk_and_network_speed_when_the_bot_is_missing_them(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        // Bot senza disco/RAM/rete (versione vecchia
                        // dell'agente, o raccolta fallita solo per quei
                        // campi) - solo CPU disponibile.
                        'CpuUsedPercent' => 10, 'CpuUsedPercentAvg' => 10,
                    ]],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 42.5, 'ram_used_percent' => 61.0,
                        'cpu_used_percent' => 10, 'network_speed' => '1,0 Gbps',
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('42.5%', $pc['disk']);
        $this->assertSame('61.0%', $pc['ram']);
        $this->assertSame('1,0 Gbps', $pc['network_speed']);
    }

    /**
     * Il bot resta la fonte primaria: se ha il dato, vince sempre, anche
     * se Zabbix per lo stesso PC segna un valore diverso (RAM/disco/rete
     * non hanno la soglia speciale della CPU).
     */
    public function test_bot_data_wins_over_zabbix_for_ram_disk_and_network_speed_when_both_have_it(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'remote_metrics' => [[
                    'Count' => 1,
                    'value' => [[
                        'Host' => 'PC-MARIO', 'Name' => 'PC-MARIO', 'Reachable' => true,
                        'DiskFreePercent' => 20.0, 'RamUsedPercent' => 15.0,
                        'CpuUsedPercent' => 10, 'CpuUsedPercentAvg' => 10,
                        'NetworkSpeedBps' => 1_000_000_000,
                    ]],
                ]],
                'zabbix_hosts' => [[
                    'hostid' => '1', 'host' => 'PC-MARIO',
                    'metrics' => [
                        'disk_free_percent' => 99.0, 'ram_used_percent' => 5.0,
                        'cpu_used_percent' => 10, 'network_speed' => '100 Mbps',
                    ],
                ]],
                'zabbix_problems' => [],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('20.0%', $pc['disk']);
        $this->assertSame('15.0%', $pc['ram']);
        $this->assertSame('1,0 Gbps', $pc['network_speed']);
    }

    /**
     * "Note attive" ripulita anche da inattività prolungata e servizi
     * ausiliari di aggiornamento fermi (richiesto esplicitamente,
     * 16/09/2026, caso reale DESKTOP-DRAGONETTI mostrato dall'utente: "le
     * note attive non devono avere né inattività prolungata né gli
     * aggiornamenti stupidi, solo problemi veri") - un PC fermo perché
     * nessuno lo sta usando, o un helper di aggiornamento di terze parti
     * non attivo, non sono problemi del PC.
     */
    public function test_idle_inactivity_and_updater_service_notices_are_excluded_from_active_notes(): void
    {
        $payload = [
            'hostname' => 'WIN-DC-01',
            'data' => [
                'zabbix_hosts' => [
                    ['hostid' => '1', 'host' => 'DESKTOP-DRAGONETTI', 'metrics' => ['disk_free_percent' => 50, 'ram_used_percent' => 30, 'cpu_used_percent' => 10]],
                ],
                'zabbix_problems' => [
                    ['name' => 'Windows: "GoogleUpdaterService152.0.7933.0" (Servizio di Google Updater) is not running (startup type automatic)', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'Windows: "GoogleUpdaterInternalService152.0.7933.0" (Servizio interno di Google Updater) is not running (startup type automatic)', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'Inattività prolungata', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                    ['name' => 'PC DESKTOP-DRAGONETTI: inattivo da oltre 2 minuti', 'clock' => 1_788_861_600, 'hosts' => [['hostid' => '1']]],
                ],
            ],
        ];

        $pc = $this->renderer()->healthDetails($payload)[0];

        $this->assertSame('Non rilevati', $pc['problems']);
        $this->assertSame('5', $pc['score']);
    }
}
