from __future__ import annotations

import sys
import unittest
from pathlib import Path
from unittest.mock import patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.zabbix_client import ZabbixClient


class ZabbixProblemsTest(unittest.TestCase):
    def test_resolves_problem_hosts_through_triggers(self) -> None:
        client = ZabbixClient(
            "https://zabbix.example/api_jsonrpc.php",
            api_token="api-token",
        )
        problems = [
            {"eventid": "10", "objectid": "100", "name": "Agent unavailable"},
            {"eventid": "11", "objectid": "101", "name": "Disk full"},
        ]
        triggers = [
            {"triggerid": "100", "hosts": [{"hostid": "1", "name": "PC-01"}]},
            {"triggerid": "101", "hosts": [{"hostid": "2", "name": "PC-02"}]},
        ]

        with patch.object(client, "_call", side_effect=[problems, triggers]) as api_call:
            result = client.get_problems(["1", "2"])

        problem_request = api_call.call_args_list[0].args[1]
        trigger_request = api_call.call_args_list[1].args[1]
        self.assertNotIn("selectHosts", problem_request)
        self.assertEqual(problem_request["hostids"], ["1", "2"])
        self.assertCountEqual(trigger_request["triggerids"], ["100", "101"])
        self.assertEqual(trigger_request["selectHosts"], ["hostid", "name"])
        self.assertEqual(result[0]["hosts"][0]["name"], "PC-01")
        self.assertEqual(result[1]["hosts"][0]["name"], "PC-02")

    def test_does_not_request_triggers_when_there_are_no_problems(self) -> None:
        client = ZabbixClient(
            "https://zabbix.example/api_jsonrpc.php",
            api_token="api-token",
        )

        with patch.object(client, "_call", return_value=[]) as api_call:
            result = client.get_problems(["1"])

        self.assertEqual(result, [])
        api_call.assert_called_once()


if __name__ == "__main__":
    unittest.main()
