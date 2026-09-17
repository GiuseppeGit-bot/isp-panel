from __future__ import annotations

import sys
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.zabbix_client import ZabbixClient


class ZabbixAuthenticationTest(unittest.TestCase):
    def test_api_token_uses_only_bearer_header(self) -> None:
        client = ZabbixClient(
            "https://zabbix.example/api_jsonrpc.php",
            api_token="api-token",
        )
        response = Mock()
        response.json.return_value = {"result": []}
        client._session.post = Mock(return_value=response)

        client._call("hostgroup.get")

        request = client._session.post.call_args.kwargs
        self.assertEqual(request["headers"]["Authorization"], "Bearer api-token")
        self.assertNotIn("auth", request["json"])

    def test_user_login_session_uses_legacy_auth_property(self) -> None:
        with patch.object(ZabbixClient, "_login", return_value="session-token"):
            client = ZabbixClient(
                "https://zabbix.example/api_jsonrpc.php",
                user="api-user",
                password="secret",
            )

        response = Mock()
        response.json.return_value = {"result": []}
        client._session.post = Mock(return_value=response)

        client._call("hostgroup.get")

        request = client._session.post.call_args.kwargs
        self.assertNotIn("Authorization", request["headers"])
        self.assertEqual(request["json"]["auth"], "session-token")


if __name__ == "__main__":
    unittest.main()
