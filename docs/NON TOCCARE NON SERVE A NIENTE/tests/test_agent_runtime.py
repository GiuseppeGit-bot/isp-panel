from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.agent_runtime import AgentConfig, activity_alerts, check_license, ensure_msert_extracted, load_embedded_ps1, main, post_relay_report, run_cycle, run_light_cycle


class AgentRuntimeTest(unittest.TestCase):
    @patch("src.agent_runtime.requests.post")
    def test_license_is_active_when_backend_returns_true(self, post: Mock) -> None:
        response = Mock()
        response.status_code = 200
        response.json.return_value = {"active": True, "status": "licensed"}
        post.return_value = response

        self.assertTrue(
            check_license(
                "https://panel.example/api",
                "test-token",
                "machine-001",
                42,
            )
        )

    @patch("src.agent_runtime.requests.post")
    def test_license_is_blocked_when_backend_rejects(self, post: Mock) -> None:
        response = Mock()
        response.status_code = 403
        response.json.return_value = {"active": False, "reason": "expired"}
        post.return_value = response

        self.assertFalse(
            check_license(
                "https://panel.example/api",
                "test-token",
                "machine-001",
                42,
            )
        )

    def test_embedded_ps1_is_available(self) -> None:
        script_path = load_embedded_ps1("monitor.ps1")
        self.assertTrue(script_path.exists())
        script = script_path.read_text(encoding="utf-8")
        self.assertIn("param(", script)
        self.assertIn('Import-Module $modulePath -Force -WarningAction SilentlyContinue', script)
        self.assertIn("Read-NormalizedJsonArray", script)
        self.assertIn('$passwordExpiryNormalized = @(Read-NormalizedJsonArray', script)
        self.assertIn('Get-WifireWindowsActivity', script)
        self.assertIn('user_activity = $activityNormalized', script)
        self.assertNotIn('New-ReportHtmlMailPlusModern', script)
        self.assertNotIn("computers_all = @($allStatus)", script)

    def test_ensure_msert_extracted_copies_the_bundled_scanner_once(self) -> None:
        """Microsoft Safety Scanner incorporato nell'agente (Fase 2) -
        estratto in ProgramData al primo avvio, mai ricopiato se già
        presente (evita di riscrivere ~35MB ad ogni ciclo leggero)."""
        with tempfile.TemporaryDirectory() as tmp:
            program_data = Path(tmp) / "ProgramData"
            source = Path(tmp) / "bundled-msert.exe"
            source.write_bytes(b"fake-msert-binary")

            with patch("src.agent_runtime.sys.platform", "win32"), \
                 patch("src.agent_runtime.load_embedded_ps1", return_value=source), \
                 patch.dict("src.agent_runtime.os.environ", {"ProgramData": str(program_data)}):
                ensure_msert_extracted()
                dest = program_data / "WifireTools" / "msert.exe"
                self.assertTrue(dest.exists())
                self.assertEqual(dest.read_bytes(), b"fake-msert-binary")

                # Secondo avvio: il file "vero" resta quello scritto sopra,
                # non viene sovrascritto da una nuova sorgente diversa.
                source.write_bytes(b"a-different-newer-build")
                ensure_msert_extracted()
                self.assertEqual(dest.read_bytes(), b"fake-msert-binary")

    def test_ensure_msert_extracted_does_nothing_when_missing_from_an_old_build(self) -> None:
        with patch("src.agent_runtime.sys.platform", "win32"), \
             patch("src.agent_runtime.load_embedded_ps1", side_effect=FileNotFoundError):
            ensure_msert_extracted()  # non deve sollevare nulla

    def test_windows_cycle_preserves_powershell_error_details_when_stdout_is_empty(self) -> None:
        config = AgentConfig(
            api_url="https://relay.example",
            api_token="machine-token",
            machine_id="windows-001",
            hostname="PC-01",
            platform="windows",
            relay_mode=True,
        )
        powershell_result = Mock(returncode=1, stdout="", stderr="Errore raccolta AD")

        with (
            patch(
                "src.agent_runtime.get_license_status",
                return_value={
                    "active": True,
                    "customer_id": 83,
                    "encryption_public_key": "public-key",
                },
            ),
            patch("src.agent_runtime.fetch_config", return_value={"active": True}),
            patch("src.agent_runtime.run_monitoring_script", return_value=powershell_result),
            patch("src.agent_runtime.post_relay_report", return_value={"ok": True}) as post_report,
        ):
            result = run_cycle(config)

        self.assertTrue(result["active"])
        report = post_report.call_args.args[1]
        self.assertEqual(report["payload"]["reason"], "powershell_script_failed")
        self.assertEqual(report["payload"]["powershell_exit_code"], 1)
        self.assertEqual(report["payload"]["stderr"], "Errore raccolta AD")

    def test_windows_cycle_sends_structured_data_without_generating_a_local_pdf(self) -> None:
        config = AgentConfig(
            api_url="https://relay.example",
            api_token="machine-token",
            machine_id="windows-001",
            hostname="PC-01",
            platform="windows",
            relay_mode=True,
        )
        powershell_result = Mock(returncode=0, stdout='{"status": "ok", "data": {}}', stderr="")

        with (
            patch(
                "src.agent_runtime.get_license_status",
                return_value={"active": True, "customer_id": 83, "encryption_public_key": "public-key"},
            ),
            patch("src.agent_runtime.fetch_config", return_value={"active": True}),
            patch("src.agent_runtime.run_monitoring_script", return_value=powershell_result),
            patch("src.agent_runtime.post_relay_report", return_value={"ok": True}) as post_report,
        ):
            result = run_cycle(config)

        self.assertTrue(result["active"])
        self.assertTrue(result["report"]["ok"])
        post_report.assert_called_once()
        self.assertEqual(3, len(post_report.call_args.args))

    @patch("src.agent_runtime.encrypt_relay_payload")
    @patch("src.agent_runtime.requests.post")
    def test_post_relay_report_sends_only_structured_data(self, post: Mock, encrypt: Mock) -> None:
        config = AgentConfig(
            api_url="https://relay.example",
            api_token="machine-token",
            machine_id="windows-001",
            hostname="PC-01",
            platform="windows",
            relay_mode=True,
        )
        response = Mock(status_code=201)
        response.json.return_value = {"status": "queued"}
        post.return_value = response
        encrypt.side_effect = lambda public_key_pem, plaintext: {"ciphertext_len": len(plaintext)}

        result = post_relay_report(config, {"generated_at": "2026-09-03T00:00:00Z"}, "public-key-pem")

        self.assertTrue(result["ok"])
        plaintext = encrypt.call_args.args[1]
        self.assertNotIn(b"pdf_base64", plaintext)

    def test_activity_alerts_detect_collection_failures_failed_logons_and_shutdowns(self) -> None:
        severity, reasons = activity_alerts({
            "data": {
                "user_activity": {
                    "status": "available",
                    "failed_logons": 20,
                    "max_events_reached": True,
                    "events": [{"Type": "unexpected_shutdown"}],
                },
            },
        })

        self.assertEqual("critical", severity)
        self.assertEqual(3, len(reasons))
        self.assertTrue(any("20 accessi" in reason for reason in reasons))
        self.assertTrue(any("spegnimenti anomali" in reason for reason in reasons))

    def test_activity_alerts_excludes_shutdowns_correlated_with_a_hibernate_resume(self) -> None:
        severity, reasons = activity_alerts({
            "data": {
                "user_activity": {
                    "status": "available",
                    "events": [
                        {"Type": "unexpected_shutdown", "Time": "2026-09-15T10:00:00Z"},
                        {"Type": "resume", "Time": "2026-09-15T18:00:00Z"},
                    ],
                },
            },
        })

        self.assertIsNone(severity)
        self.assertEqual([], reasons)

    def test_activity_alerts_excludes_a_statistically_regular_shutdown_cycle(self) -> None:
        # Caso reale DESKTOP-3CO4HG5 (16/09/2026): una presa/timer che
        # spegne il PC ogni 30 minuti tutto il giorno - deve sparire dal
        # banner esattamente come dalla tabella Salute PC lato Laravel
        # (DeviceUptimeAnalyzer::isRegularAutomatedCycle()), non solo
        # avere una gravità più bassa.
        severity, reasons = activity_alerts({
            "data": {
                "user_activity": {
                    "status": "available",
                    "events": [
                        {"Type": "unexpected_shutdown", "Time": f"2026-09-15T{hour:02d}:00:00Z"}
                        for hour in range(0, 12, 1)
                    ],
                },
            },
        })

        self.assertIsNone(severity)
        self.assertEqual([], reasons)

    def test_activity_alerts_still_reports_irregular_genuine_shutdowns(self) -> None:
        severity, reasons = activity_alerts({
            "data": {
                "user_activity": {
                    "status": "available",
                    "events": [
                        {"Type": "unexpected_shutdown", "Time": "2026-09-15T09:13:00Z"},
                        {"Type": "unexpected_shutdown", "Time": "2026-09-15T14:47:00Z"},
                    ],
                },
            },
        })

        self.assertEqual("warning", severity)
        self.assertTrue(any("2 spegnimenti anomali" in reason for reason in reasons))

    def test_activity_alerts_warn_when_wef_is_not_configured(self) -> None:
        severity, reasons = activity_alerts({
            "data": {"user_activity": [{"status": "not_configured", "message": "WEF assente"}]},
        })

        self.assertEqual("warning", severity)
        self.assertEqual(["WEF assente"], reasons)

    def test_linux_cycle_uses_native_metrics_without_powershell(self) -> None:
        config = AgentConfig(
            api_url="https://panel.example/api",
            api_token="machine-token",
            machine_id="linux-001",
            hostname="server-01",
            platform="linux",
        )
        metrics = Mock()
        metrics.to_dict.return_value = {
            "hostname": "server-01",
            "cpu_percent": 12.5,
            "memory_percent": 40.0,
        }

        with (
            patch("src.agent_runtime.get_license_status", return_value={"active": True, "customer_id": 83}),
            patch("src.agent_runtime.fetch_config", return_value={"active": True}),
            patch("src.agent_runtime.collect_system_metrics", return_value=metrics),
            patch("src.agent_runtime.run_monitoring_script") as powershell,
            patch("src.agent_runtime.post_report", return_value={"ok": True}) as post_report,
        ):
            result = run_cycle(config)

        powershell.assert_not_called()
        self.assertTrue(result["active"])
        report = post_report.call_args.args[1]
        self.assertEqual(report["payload"]["cpu_percent"], 12.5)
        self.assertEqual(report["payload"]["client_id"], 83)

    def test_main_survives_a_run_cycle_crash_without_a_console(self) -> None:
        # Regressione: un exe compilato --noconsole lanciato da Task
        # Scheduler in background non ha sys.stdout - main() non deve mai
        # propagare un'eccezione di run_cycle() (altrimenti: exit code 1,
        # nessuna riga di log, nessun modo di capire cosa sia successo).
        argv = [
            "--once",
            "--relay",
            "--api-url",
            "https://panel.example/api",
            "--api-token",
            "machine-token",
            "--machine-id",
            "machine-001",
            "--hostname",
            "PC-01",
        ]

        with (
            patch("src.agent_runtime.installed_settings", return_value={}),
            patch("src.agent_runtime.run_cycle", side_effect=RuntimeError("script powershell in timeout")),
            patch("sys.stdout", None),
        ):
            exit_code = main(argv)

        self.assertEqual(exit_code, 1)

    def test_main_does_not_crash_when_stdout_is_missing(self) -> None:
        argv = [
            "--once",
            "--api-url",
            "https://panel.example/api",
            "--api-token",
            "machine-token",
            "--machine-id",
            "machine-001",
            "--hostname",
            "PC-01",
        ]

        with (
            patch("src.agent_runtime.installed_settings", return_value={}),
            patch("src.agent_runtime.run_cycle", return_value={"active": True, "report": {"ok": True}}),
            patch("sys.stdout", None),
        ):
            exit_code = main(argv)

        self.assertEqual(exit_code, 0)

    def test_light_flag_runs_the_full_scan_only_when_the_backend_says_its_time(self) -> None:
        argv = [
            "--light", "--relay",
            "--api-url", "https://panel.example/api",
            "--api-token", "machine-token",
            "--machine-id", "machine-001",
            "--hostname", "PC-01",
        ]

        with (
            patch("src.agent_runtime.installed_settings", return_value={}),
            patch("src.agent_runtime.get_license_status", return_value={"active": True, "run_full_check": False}),
            patch("src.agent_runtime.run_cycle") as run_cycle_mock,
        ):
            exit_code = main(argv)

        self.assertEqual(exit_code, 0)
        # Il punto di questo flag: NON deve lanciare la scansione pesante
        # se il gestionale non l'ha chiesta (una volta al mese, o su
        # richiesta esplicita "manda ora i dati") - a differenza di
        # --once, che la forza sempre.
        run_cycle_mock.assert_not_called()

    def test_light_flag_does_run_the_full_scan_when_the_backend_asks_for_it(self) -> None:
        argv = [
            "--light", "--relay",
            "--api-url", "https://panel.example/api",
            "--api-token", "machine-token",
            "--machine-id", "machine-001",
            "--hostname", "PC-01",
        ]

        with (
            patch("src.agent_runtime.installed_settings", return_value={}),
            patch("src.agent_runtime.get_license_status", return_value={"active": True, "run_full_check": True}),
            patch("src.agent_runtime.run_cycle", return_value={"active": True, "report": {"ok": True}}) as run_cycle_mock,
        ):
            exit_code = main(argv)

        self.assertEqual(exit_code, 0)
        run_cycle_mock.assert_called_once()

    def test_license_inactive_logs_only_once_per_transition(self) -> None:
        # Bug reale segnalato dall'utente (16/09/2026): "ogni minuto nei log
        # compare licenza non attiva" - run_light_cycle() interroga la
        # licenza ad ogni tick del Task Scheduler (ogni minuto, per design),
        # ma prima loggava un warning identico ad OGNI chiamata anche se lo
        # stato non cambiava mai, riempiendo agent.log di rumore inutile.
        config = AgentConfig(
            api_url="https://panel.example/api", api_token="t", machine_id="machine-001",
            hostname="PC-01", relay_mode=True,
        )
        with tempfile.TemporaryDirectory() as tmp:
            with (
                patch("src.agent_runtime._license_state_path", return_value=Path(tmp) / "license-state.json"),
                patch("src.agent_runtime.get_license_status", return_value={"active": False, "reason": "license_expired"}),
                patch("src.agent_runtime.logger") as logger_mock,
            ):
                run_light_cycle(config)
                run_light_cycle(config)
                run_light_cycle(config)

            # 3 controlli identici di fila -> un solo warning, non 3: solo
            # la PRIMA transizione verso "non attiva" deve essere loggata.
            logger_mock.warning.assert_called_once()

    def test_license_state_change_is_logged_again(self) -> None:
        config = AgentConfig(
            api_url="https://panel.example/api", api_token="t", machine_id="machine-001",
            hostname="PC-01", relay_mode=True,
        )
        with tempfile.TemporaryDirectory() as tmp:
            state_path = Path(tmp) / "license-state.json"
            with patch("src.agent_runtime._license_state_path", return_value=state_path):
                with (
                    patch("src.agent_runtime.get_license_status", return_value={"active": False, "reason": "license_expired"}),
                    patch("src.agent_runtime.logger") as logger_mock,
                ):
                    run_light_cycle(config)
                    logger_mock.warning.assert_called_once()

                # La licenza torna attiva: e' una transizione nuova, va
                # loggata (a livello info, non warning) anche se il ciclo
                # precedente aveva gia' loggato la propria transizione.
                with (
                    patch("src.agent_runtime.get_license_status", return_value={"active": True, "run_full_check": False}),
                    patch("src.agent_runtime.logger") as logger_mock,
                ):
                    run_light_cycle(config)
                    logger_mock.info.assert_called_once()
                    logger_mock.warning.assert_not_called()

    def test_light_flag_survives_a_crash_without_a_console(self) -> None:
        argv = [
            "--light", "--relay",
            "--api-url", "https://panel.example/api",
            "--api-token", "machine-token",
            "--machine-id", "machine-001",
            "--hostname", "PC-01",
        ]

        with (
            patch("src.agent_runtime.installed_settings", return_value={}),
            patch("src.agent_runtime.get_license_status", side_effect=RuntimeError("rete irraggiungibile")),
            patch("sys.stdout", None),
        ):
            exit_code = main(argv)

        self.assertEqual(exit_code, 1)


if __name__ == "__main__":
    unittest.main()
