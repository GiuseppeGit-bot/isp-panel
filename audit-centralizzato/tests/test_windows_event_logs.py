from __future__ import annotations

import sys
import unittest
from pathlib import Path
from unittest.mock import patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.report_builder import format_windows_event_logs
from src.zabbix_client import ZabbixClient


class ZabbixWindowsEventLogsTest(unittest.TestCase):
    def test_reads_only_requested_logs_and_severities(self) -> None:
        client = ZabbixClient("https://zabbix.example/api_jsonrpc.php", api_token="token")

        items = [
            {"itemid": "10", "hostid": "1", "key_": 'eventlog[System,,"Warning|Error"]'},
            {"itemid": "11", "hostid": "1", "key_": "eventlog[Application]"},
            {"itemid": "12", "hostid": "1", "key_": "eventlog[Security]"},
            {"itemid": "13", "hostid": "1", "key_": "eventlog.count[System]"},
        ]
        history = [
            {"itemid": "10", "severity": "2", "value": "warning"},
            {"itemid": "11", "severity": "4", "value": "error"},
            {"itemid": "12", "severity": "9", "value": "security critical"},
            {"itemid": "10", "severity": "1", "value": "information"},
        ]

        with patch.object(client, "_call", side_effect=[items, history]) as api_call:
            result = client.get_windows_event_logs(["1"], since=100)

        self.assertEqual([event["value"] for event in result], ["warning", "error"])
        self.assertEqual([event["log_name"] for event in result], ["System", "Application"])

        history_request = api_call.call_args_list[1].args[1]
        item_request = api_call.call_args_list[0].args[1]
        self.assertEqual(item_request["filter"], {"status": 0, "value_type": 2})
        self.assertEqual(history_request["itemids"], ["10", "11"])
        self.assertEqual(history_request["history"], 2)
        self.assertEqual(history_request["time_from"], 100)

    def test_returns_empty_without_windows_log_items(self) -> None:
        client = ZabbixClient("https://zabbix.example/api_jsonrpc.php", api_token="token")

        with patch.object(client, "_call", return_value=[
            {"itemid": "20", "hostid": "1", "key_": "agent.ping"},
        ]) as api_call:
            result = client.get_windows_event_logs(["1"], since=100)

        self.assertEqual(result, [])
        api_call.assert_called_once()


class FormatWindowsEventLogsTest(unittest.TestCase):
    def test_formats_sorts_truncates_and_deduplicates_events(self) -> None:
        events = [
            {
                "hostid": "1",
                "log_name": "System",
                "logeventid": "41",
                "severity": "9",
                "source": "Kernel-Power",
                "timestamp": "200",
                "value": "  Arresto   inatteso del sistema  ",
            },
            {
                "hostid": "1",
                "log_name": "System",
                "logeventid": "41",
                "severity": "9",
                "source": "Kernel-Power",
                "timestamp": "200",
                "value": "Arresto inatteso del sistema",
            },
            {
                "hostid": "2",
                "log_name": "Application",
                "logeventid": "1000",
                "severity": "4",
                "source": "Application Error",
                "timestamp": "100",
                "value": "x" * 100,
            },
        ]

        result = format_windows_event_logs(
            events,
            {"1": "PC-Ufficio", "2": "PC-Magazzino"},
            message_max_length=40,
        )

        self.assertEqual(len(result), 2)
        self.assertEqual(result[0]["host_name"], "PC-Ufficio")
        self.assertEqual(result[0]["severity_label"], "Critico")
        self.assertEqual(result[0]["message"], "Arresto inatteso del sistema")
        self.assertEqual(result[1]["severity_label"], "Errore")
        self.assertEqual(len(result[1]["message"]), 40)
        self.assertTrue(result[1]["message"].endswith("…"))

if __name__ == "__main__":
    unittest.main()
