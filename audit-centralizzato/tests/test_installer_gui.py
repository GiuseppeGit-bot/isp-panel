from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.installer_gui import TASK_NAME, build_parser, enroll_machine, main, perform_install, register_scheduled_task


class InstallerGuiTest(unittest.TestCase):
    def _run_and_capture_task_xml(self, executable: Path, script_name: str = "monitor.ps1") -> tuple[list, str]:
        """schtasks.exe /Create ora usa /XML (non più /TR) - bug reale del
        9 settembre 2026: senza XML il task permette più istanze in
        parallelo, causando processi accumulati quando un ciclo impiega
        più di un minuto (tipico il giorno della scansione Safety
        Scanner). Il file XML viene cancellato subito dopo la chiamata
        (finally), quindi va letto DENTRO il side_effect, mentre esiste
        ancora."""
        captured: dict[str, str] = {}

        def fake_run(cmd, **kwargs):
            if cmd[0:2] == ["schtasks.exe", "/Create"]:
                xml_path = cmd[cmd.index("/XML") + 1]
                captured["xml"] = Path(xml_path).read_text(encoding="utf-16")
            return Mock(returncode=0)

        with patch("src.installer_gui.subprocess.run", side_effect=fake_run) as run:
            register_scheduled_task(executable, script_name)

        return run.call_args_list, captured["xml"]

    def test_registers_a_light_task_running_every_minute_with_no_parallel_instances(self) -> None:
        executable = Path(r"C:\Program Files\WifireAgent\WifireAgent.exe")

        calls, xml = self._run_and_capture_task_xml(executable)

        create_command = calls[0].args[0]
        start_command = calls[1].args[0]
        self.assertEqual(create_command[0:4], ["schtasks.exe", "/Create", "/TN", TASK_NAME])
        self.assertIn("/XML", create_command)
        self.assertEqual(start_command, ["schtasks.exe", "/Run", "/TN", TASK_NAME])

        # --light, non --once: la scansione pesante la lancia solo se il
        # gestionale la chiede (Machine::shouldRunFullCheck()), non ad
        # ogni esecuzione - vedi run_light_cycle() in agent_runtime.py.
        self.assertIn(str(executable), xml)
        self.assertIn("--light --relay --script-name monitor.ps1", xml)
        # Ogni minuto, non una volta al mese: e' il controllo leggero che
        # deve girare spesso, la scansione pesante resta lui a deciderla.
        self.assertIn("<Interval>PT1M</Interval>", xml)
        # Bug reale: senza questo, più istanze potevano girare in
        # parallelo e accumularsi (visto per davvero: 6 processi
        # WifireAgent.exe bloccati insieme sullo stesso PC).
        self.assertIn("<MultipleInstancesPolicy>IgnoreNew</MultipleInstancesPolicy>", xml)

    def test_registers_the_local_only_script_when_asked(self) -> None:
        """Fase 4/5 (WiFire Agent unificato): un PC qualunque (non il DC)
        deve raccogliere solo se stesso, con monitor-local.ps1 invece del
        giro su tutto il dominio."""
        _, xml = self._run_and_capture_task_xml(
            Path(r"C:\Program Files\WifireAgent\WifireAgent.exe"), "monitor-local.ps1",
        )

        self.assertIn("--light --relay --script-name monitor-local.ps1", xml)

    def test_silent_flag_is_parsed_with_url_and_token(self) -> None:
        args = build_parser().parse_args(["--silent", "--api-url", "https://proxy.example", "--api-token", "abc"])
        self.assertTrue(args.silent)
        self.assertEqual(args.api_url, "https://proxy.example")
        self.assertEqual(args.api_token, "abc")

    @patch("src.installer_gui.perform_install")
    @patch("src.installer_gui.is_admin", return_value=True)
    def test_silent_mode_installs_directly_without_opening_a_window(self, is_admin: Mock, install: Mock) -> None:
        """Fase 4 (WiFire Agent unificato): distribuzione via GPO su ogni
        PC, nessun clic manuale - il task pianificato gira già come
        SYSTEM (amministratore), quindi niente prompt UAC da aspettare."""
        install.return_value = (True, "Fatto!")

        exit_code = main(["--silent", "--api-url", "https://proxy.example", "--api-token", "abc"])

        self.assertEqual(exit_code, 0)
        install.assert_called_once_with("https://proxy.example", "abc", "monitor.ps1", is_enrollment_token=False)

    @patch("src.installer_gui.perform_install")
    @patch("src.installer_gui.is_admin", return_value=True)
    def test_silent_mode_with_enrollment_token_marks_it_as_such(self, is_admin: Mock, install: Mock) -> None:
        """setup-gpo.ps1 distribuisce lo stesso token di iscrizione a tutti
        i PC - ogni PC deve auto-registrarsi (is_enrollment_token=True),
        non usarlo direttamente come token di macchina."""
        install.return_value = (True, "Fatto!")

        exit_code = main([
            "--silent", "--api-url", "https://proxy.example", "--enrollment-token", "iscrizione-xyz",
        ])

        self.assertEqual(exit_code, 0)
        install.assert_called_once_with(
            "https://proxy.example", "iscrizione-xyz", "monitor.ps1", is_enrollment_token=True,
        )

    @patch("src.installer_gui.is_admin", return_value=False)
    def test_silent_mode_refuses_to_run_without_admin_privileges(self, is_admin: Mock) -> None:
        exit_code = main(["--silent", "--api-url", "https://proxy.example", "--api-token", "abc"])
        self.assertEqual(exit_code, 1)

    @patch("src.installer_gui.is_admin", return_value=True)
    def test_silent_mode_requires_both_url_and_token(self, is_admin: Mock) -> None:
        exit_code = main(["--silent", "--api-url", "https://proxy.example"])
        self.assertEqual(exit_code, 1)

    def test_perform_install_copies_the_agent_configures_it_and_registers_the_task(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            fake_agent = Path(tmp) / "WifireAgent.exe"
            fake_agent.write_bytes(b"fake-exe")
            install_dir = Path(tmp) / "install"

            with patch("src.installer_gui.bundled_agent_path", return_value=fake_agent), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.write_secure_config") as write_config, \
                 patch("src.installer_gui.register_scheduled_task") as register_task:
                success, message = perform_install("https://proxy.example", "secret-token")

            self.assertTrue(success)
            self.assertIn("Fatto!", message)
            self.assertTrue((install_dir / "WifireAgent.exe").exists())
            write_config.assert_called_once()
            register_task.assert_called_once()

    def test_perform_install_reports_an_error_when_the_bundled_agent_is_missing(self) -> None:
        with patch("src.installer_gui.bundled_agent_path", return_value=Path("C:\\does-not-exist.exe")):
            success, message = perform_install("https://proxy.example", "secret-token")

        self.assertFalse(success)
        self.assertIn("non trovato", message)

    def test_enroll_machine_returns_the_machine_token_on_success(self) -> None:
        response = Mock()
        response.read.return_value = b'{"api_token": "wfa_abc123", "machine_id": "PC-01"}'
        response.__enter__ = Mock(return_value=response)
        response.__exit__ = Mock(return_value=False)

        with patch("src.installer_gui.urllib.request.urlopen", return_value=response) as urlopen:
            success, token = enroll_machine("https://proxy.example", "iscrizione-xyz", "PC-01")

        self.assertTrue(success)
        self.assertEqual(token, "wfa_abc123")
        request = urlopen.call_args.args[0]
        self.assertEqual(request.full_url, "https://proxy.example/api/relay/agent/enroll")
        self.assertEqual(request.get_header("Authorization"), "Bearer iscrizione-xyz")

    def test_enroll_machine_reports_the_error_on_rejection(self) -> None:
        import urllib.error

        error = urllib.error.HTTPError(
            "https://proxy.example/api/relay/agent/enroll", 401, "Unauthorized", None, None,
        )
        error.read = Mock(return_value=b'{"message": "Unauthorized."}')

        with patch("src.installer_gui.urllib.request.urlopen", side_effect=error):
            success, message = enroll_machine("https://proxy.example", "token-invalido", "PC-01")

        self.assertFalse(success)
        self.assertIn("401", message)


if __name__ == "__main__":
    unittest.main()
