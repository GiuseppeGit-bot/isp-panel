from __future__ import annotations

import sys
import unittest
from pathlib import Path
from unittest.mock import Mock, patch

import requests

AUDIT_ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(AUDIT_ROOT))

from src.laravel_sync import fetch_client_settings
from src.main import resolve_client_settings


class FetchClientSettingsTest(unittest.TestCase):
    @patch("src.laravel_sync.requests.get")
    def test_preserves_empty_successful_response(self, get: Mock) -> None:
        response = Mock()
        response.raise_for_status.return_value = None
        response.json.return_value = {"clients": {}}
        get.return_value = response

        self.assertEqual(fetch_client_settings("https://panel.example/api", "token"), {})

    @patch("src.laravel_sync.requests.get")
    def test_returns_none_when_laravel_is_unreachable(self, get: Mock) -> None:
        get.side_effect = requests.ConnectionError("offline")

        self.assertIsNone(fetch_client_settings("https://panel.example/api", "token"))


class ResolveClientSettingsTest(unittest.TestCase):
    def test_disables_mapped_client_omitted_by_reachable_laravel(self) -> None:
        settings = resolve_client_settings(
            {
                "name": "Cliente disattivato",
                "laravel_client_id": 42,
                "domains": ["example.test"],
                "recipients": ["fallback@example.test"],
            },
            laravel_settings={},
        )

        self.assertFalse(settings["zabbix_enabled"])
        self.assertFalse(settings["osint_enabled"])
        self.assertEqual(settings["recipients"], [])

    def test_uses_local_fallback_only_when_laravel_is_unavailable(self) -> None:
        settings = resolve_client_settings(
            {
                "name": "Cliente fallback",
                "laravel_client_id": 42,
                "domains": ["example.test"],
                "recipients": ["fallback@example.test"],
            },
            laravel_settings=None,
        )

        self.assertTrue(settings["zabbix_enabled"])
        self.assertTrue(settings["osint_enabled"])
        self.assertEqual(settings["recipients"], ["fallback@example.test"])


if __name__ == "__main__":
    unittest.main()
