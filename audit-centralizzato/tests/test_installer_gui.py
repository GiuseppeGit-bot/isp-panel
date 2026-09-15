from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.installer_gui import (
    TASK_NAME,
    build_parser,
    enroll_machine,
    main,
    perform_install,
    perform_update,
    register_scheduled_task,
)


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

    # --- --update-only (16/09/2026, richiesto esplicitamente: aggiornare
    # una macchina già registrata senza rifare enrollment/toccare token) ---

    def test_update_only_does_nothing_when_the_installed_agent_already_matches(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            same_bytes = b"identical-agent-bytes"
            installed_exe = install_dir / "WifireAgent.exe"
            installed_exe.write_bytes(same_bytes)
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(same_bytes)

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.enroll_machine") as enroll, \
                 patch("src.installer_gui.write_secure_config") as write_config, \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui.subprocess.run") as run:
                success, message = perform_update()

            self.assertTrue(success)
            self.assertIn("già aggiornato", message)
            # Contenuto invariato - non solo "nessuna chiamata a write":
            # verifichiamo il file stesso, non solo il mock.
            self.assertEqual(installed_exe.read_bytes(), same_bytes)
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            enroll.assert_not_called()
            write_config.assert_not_called()
            register_task.assert_not_called()
            run.assert_not_called()

    def test_update_only_replaces_the_binary_when_the_bundled_agent_is_newer(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            installed_exe = install_dir / "WifireAgent.exe"
            installed_exe.write_bytes(b"old-agent-bytes")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent-bytes-with-linkspeed-fix")

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.enroll_machine") as enroll, \
                 patch("src.installer_gui.write_secure_config") as write_config, \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui._script_name_from_existing_task", return_value="monitor-local.ps1"), \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)) as run, \
                 patch("src.installer_gui.time.sleep") as sleep:
                success, message = perform_update()

            self.assertTrue(success)
            self.assertIn("aggiornato", message)
            self.assertIn("Task ricreato con monitor-local.ps1", message)
            self.assertEqual(installed_exe.read_bytes(), b"new-agent-bytes-with-linkspeed-fix")
            # config.json non toccato - stesso identico contenuto di prima.
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            enroll.assert_not_called()
            write_config.assert_not_called()
            register_task.assert_called_once_with(installed_exe, "monitor-local.ps1")
            sleep.assert_not_called()
            # L'attività viene fermata (best-effort) prima di sovrascrivere l'exe.
            run.assert_any_call(
                ["schtasks.exe", "/End", "/TN", TASK_NAME],
                check=False, capture_output=True, creationflags=run.call_args_list[0].kwargs["creationflags"],
            )
            run.assert_any_call(
                ["taskkill.exe", "/IM", "WifireAgent.exe", "/F"],
                check=False, capture_output=True, creationflags=run.call_args_list[0].kwargs["creationflags"],
            )

    def test_update_only_without_config_refuses_and_does_not_enroll(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"  # non creata: config.json non esiste
            install_dir = Path(tmp) / "install"

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.enroll_machine") as enroll, \
                 patch("src.installer_gui.write_secure_config") as write_config, \
                 patch("src.installer_gui.register_scheduled_task") as register_task:
                success, message = perform_update()

            self.assertFalse(success)
            self.assertIn("Nessuna installazione trovata", message)
            self.assertFalse(install_dir.exists())  # nessuna installazione "a metà" creata
            enroll.assert_not_called()
            write_config.assert_not_called()
            register_task.assert_not_called()

    def test_update_only_restores_a_missing_binary_from_the_bundle_without_touching_config(self) -> None:
        """Macchina già registrata (config.json presente) ma l'exe non
        c'è più (es. cancellato per errore) - --update-only deve poterlo
        ripristinare dal bundle, mai toccando token/config nel farlo."""
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"  # non creata: l'exe non esiste
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"restored-agent-bytes")

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.enroll_machine") as enroll, \
                 patch("src.installer_gui.write_secure_config") as write_config, \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui._script_name_from_existing_task", return_value=None), \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, message = perform_update()

            self.assertTrue(success)
            self.assertEqual((install_dir / "WifireAgent.exe").read_bytes(), b"restored-agent-bytes")
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            enroll.assert_not_called()
            write_config.assert_not_called()
            # Nessuna attività esistente da cui rileggere lo script - fallback moderno per PC normali.
            register_task.assert_called_once_with(install_dir / "WifireAgent.exe", "monitor-local.ps1")

    def test_update_only_falls_back_to_monitor_local_when_existing_task_is_unreadable(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            (state_dir / "config.json").write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            (install_dir / "WifireAgent.exe").write_bytes(b"old-agent")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent")

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui._script_name_from_existing_task", return_value=None), \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, message = perform_update()

            self.assertTrue(success)
            self.assertIn("monitor-local.ps1", message)
            register_task.assert_called_once_with(install_dir / "WifireAgent.exe", "monitor-local.ps1")

    def test_update_only_never_uses_monitor_ps1_as_fallback_when_task_is_unreadable(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            (state_dir / "config.json").write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            (install_dir / "WifireAgent.exe").write_bytes(b"old-agent")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent")

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui._script_name_from_existing_task", return_value=None), \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, _ = perform_update()

            self.assertTrue(success)
            self.assertNotEqual(register_task.call_args.args[1], "monitor.ps1")

    def test_update_only_retries_copy_when_the_file_is_temporarily_locked(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            installed_exe = install_dir / "WifireAgent.exe"
            installed_exe.write_bytes(b"old-agent")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent")

            attempts = {"count": 0}

            def flaky_copyfile(source: Path, destination: Path) -> Path:
                attempts["count"] += 1
                if attempts["count"] < 3:
                    raise PermissionError("file in uso")
                destination.write_bytes(source.read_bytes())
                return destination

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.shutil.copyfile", side_effect=flaky_copyfile), \
                 patch("src.installer_gui.time.sleep") as sleep, \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui._script_name_from_existing_task", return_value="monitor-local.ps1"), \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, message = perform_update()

            self.assertTrue(success)
            self.assertIn("tentativo 3", message)
            self.assertEqual(installed_exe.read_bytes(), b"new-agent")
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            self.assertEqual(sleep.call_count, 2)
            sleep.assert_any_call(1)
            sleep.assert_any_call(2)
            register_task.assert_called_once_with(installed_exe, "monitor-local.ps1")

    def test_update_only_returns_an_error_when_copy_never_succeeds(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            installed_exe = install_dir / "WifireAgent.exe"
            installed_exe.write_bytes(b"old-agent")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent")

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.shutil.copyfile", side_effect=PermissionError("file in uso")), \
                 patch("src.installer_gui.time.sleep") as sleep, \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, message = perform_update()

            self.assertFalse(success)
            self.assertIn("fallita dopo 5 tentativi", message)
            self.assertEqual(installed_exe.read_bytes(), b"old-agent")
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            self.assertEqual(sleep.call_count, 4)
            register_task.assert_not_called()

    def test_update_only_returns_an_error_when_the_post_copy_hash_does_not_match(self) -> None:
        with tempfile.TemporaryDirectory() as tmp:
            state_dir = Path(tmp) / "state"
            state_dir.mkdir()
            config_path = state_dir / "config.json"
            config_path.write_text('{"api_token_protected": "unchanged"}', encoding="utf-8")

            install_dir = Path(tmp) / "install"
            install_dir.mkdir()
            installed_exe = install_dir / "WifireAgent.exe"
            installed_exe.write_bytes(b"old-agent")
            bundled_exe = Path(tmp) / "bundled" / "WifireAgent.exe"
            bundled_exe.parent.mkdir()
            bundled_exe.write_bytes(b"new-agent")

            def corrupting_copyfile(source: Path, destination: Path) -> Path:
                destination.write_bytes(b"corrupted-agent")
                return destination

            with patch("src.installer_gui.STATE_DIR", state_dir), \
                 patch("src.installer_gui.INSTALL_DIR", install_dir), \
                 patch("src.installer_gui.bundled_agent_path", return_value=bundled_exe), \
                 patch("src.installer_gui.shutil.copyfile", side_effect=corrupting_copyfile), \
                 patch("src.installer_gui.register_scheduled_task") as register_task, \
                 patch("src.installer_gui.subprocess.run", return_value=Mock(returncode=0)):
                success, message = perform_update()

            self.assertFalse(success)
            self.assertIn("SHA256 post-copia non coincide", message)
            self.assertEqual(config_path.read_text(encoding="utf-8"), '{"api_token_protected": "unchanged"}')
            register_task.assert_not_called()

    @patch("src.installer_gui.perform_update")
    @patch("src.installer_gui.is_admin", return_value=True)
    def test_update_only_cli_flag_calls_perform_update(self, is_admin: Mock, update: Mock) -> None:
        update.return_value = (True, "Agente già aggiornato: nessuna modifica necessaria.")

        exit_code = main(["--update-only"])

        self.assertEqual(exit_code, 0)
        update.assert_called_once_with()

    @patch("src.installer_gui.is_admin", return_value=False)
    def test_update_only_refuses_to_run_without_admin_privileges(self, is_admin: Mock) -> None:
        exit_code = main(["--update-only"])
        self.assertEqual(exit_code, 1)

    @patch("src.installer_gui.perform_update")
    @patch("src.installer_gui.perform_install")
    @patch("src.installer_gui.is_admin", return_value=True)
    def test_update_only_combined_with_silent_flags_is_rejected(
        self, is_admin: Mock, install: Mock, update: Mock,
    ) -> None:
        """--update-only e --silent/--api-url/token sono alternativi: mai
        un percorso in cui un aggiornamento possa scivolare nell'enrollment."""
        exit_code = main([
            "--update-only", "--silent", "--api-url", "https://proxy.example", "--api-token", "abc",
        ])

        self.assertEqual(exit_code, 1)
        install.assert_not_called()
        update.assert_not_called()

    @patch("src.installer_gui.perform_install")
    @patch("src.installer_gui.is_admin", return_value=True)
    def test_normal_silent_install_still_works_unaffected_by_update_only(
        self, is_admin: Mock, install: Mock,
    ) -> None:
        """Regressione: l'aggiunta di --update-only non deve cambiare in
        nulla il comportamento di --silent già esistente."""
        install.return_value = (True, "Fatto!")

        exit_code = main(["--silent", "--api-url", "https://proxy.example", "--api-token", "abc"])

        self.assertEqual(exit_code, 0)
        install.assert_called_once_with("https://proxy.example", "abc", "monitor.ps1", is_enrollment_token=False)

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
