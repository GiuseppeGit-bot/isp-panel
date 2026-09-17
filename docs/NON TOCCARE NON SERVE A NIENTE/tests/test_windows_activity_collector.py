from __future__ import annotations

import unittest
from pathlib import Path


AUDIT_ROOT = Path(__file__).resolve().parents[1]


class WindowsActivityCollectorTest(unittest.TestCase):
    def test_collector_uses_forwarded_events_and_only_interactive_logon_types(self) -> None:
        script = (AUDIT_ROOT / "src" / "resources" / "windows_activity.ps1").read_text(encoding="utf-8")

        self.assertIn("LogName = 'ForwardedEvents'", script)
        self.assertIn("$logonType -notin 2,7,10,11,12,13", script)
        self.assertIn("4800", script)
        self.assertIn("4801", script)
        self.assertIn("unexpected_shutdown", script)
        self.assertIn("FullyQualifiedErrorId", script)
        self.assertNotIn("Microsoft.PowerShell.Commands.NoMatchingEventsFoundException", script)
        self.assertNotIn('LogName="Security"; Id=4624,4634', script)

    def test_add_closed_session_allows_an_empty_sessions_list(self) -> None:
        """Bug reale del 9 settembre 2026: un parametro Mandatory tipizzato
        come collezione (ArrayList) viene rifiutato da PowerShell se e'
        vuoto (Count=0), anche se e' un oggetto valido - la primissima
        sessione chiusa di ogni esecuzione riceve sempre $sessions ancora
        vuoto. Richiede AllowEmptyCollection() esplicito."""
        script = (AUDIT_ROOT / "src" / "resources" / "windows_activity.ps1").read_text(encoding="utf-8")

        self.assertIn("[AllowEmptyCollection()][System.Collections.ArrayList]$Sessions", script)

    def test_domain_setup_keeps_lock_and_hibernation_separate(self) -> None:
        client_script = (AUDIT_ROOT / "configure-wef-client.ps1").read_text(encoding="utf-8")
        collector_script = (AUDIT_ROOT / "configure-wef-collector.ps1").read_text(encoding="utf-8")

        self.assertIn("LockAfterSeconds = 600", client_script)
        self.assertIn("HibernateAfterMinutes = 30", client_script)
        self.assertIn("InactivityTimeoutSecs", client_script)
        self.assertIn("ForwardedEvents", collector_script)
        self.assertIn("SourceInitiated", collector_script)

    def test_domain_setup_manages_standby_separately_from_hibernation(self) -> None:
        """Bug reale segnalato dagli utenti De Vivo (10/09/2026): PC in
        sospensione dopo 2 minuti nonostante l'ibernazione fosse configurata
        a 30 - powercfg tratta standby-timeout-* e hibernate-timeout-*
        come due timer indipendenti, lo script gestiva solo il secondo."""
        client_script = (AUDIT_ROOT / "configure-wef-client.ps1").read_text(encoding="utf-8")

        self.assertIn("StandbyAfterMinutes = 0", client_script)
        self.assertIn("standby-timeout-ac $StandbyAfterMinutes", client_script)
        self.assertIn("standby-timeout-dc $StandbyAfterMinutes", client_script)


if __name__ == "__main__":
    unittest.main()
