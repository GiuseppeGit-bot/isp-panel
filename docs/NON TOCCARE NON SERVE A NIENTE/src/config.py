"""Caricamento configurazione: variabili d'ambiente (.env) + clients.yaml."""
from __future__ import annotations

import os
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

import yaml
from dotenv import load_dotenv

BASE_DIR = Path(__file__).resolve().parent.parent


@dataclass
class ZabbixConfig:
    """Zabbix "di riserva", usato SOLO come fallback per un cliente che non
    ha (ancora) un laravel_client_id mappato, o quando il gestionale non è
    raggiungibile - vedi resolve_client_settings() in main.py. Il percorso
    normale (cliente mappato + Laravel raggiungibile) usa invece l'url/
    token/gruppo host che arrivano da Laravel, PER SEDE, non questi.
    """
    url: str
    api_token: str | None
    user: str | None
    password: str | None


@dataclass
class LaravelConfig:
    api_url: str | None
    api_token: str | None

    @property
    def enabled(self) -> bool:
        return bool(self.api_url and self.api_token)


@dataclass
class AppConfig:
    zabbix: ZabbixConfig | None
    laravel: LaravelConfig
    clients: list[dict[str, Any]]
    options: dict[str, Any] = field(default_factory=dict)


def load_config(clients_yaml_path: str | Path | None = None) -> AppConfig:
    """Carica .env (se presente) e il file clients.yaml indicato."""
    load_dotenv(BASE_DIR / ".env")

    # Facoltativo: solo fallback per clienti non ancora mappati su Laravel
    # (vedi ZabbixConfig). Il percorso normale non lo richiede più.
    zabbix_url = os.getenv("ZABBIX_URL", "")
    zabbix: ZabbixConfig | None = None
    if zabbix_url:
        zabbix = ZabbixConfig(
            url=zabbix_url,
            api_token=os.getenv("ZABBIX_API_TOKEN") or None,
            user=os.getenv("ZABBIX_USER") or None,
            password=os.getenv("ZABBIX_PASSWORD") or None,
        )
        if not zabbix.api_token and not (zabbix.user and zabbix.password):
            raise RuntimeError(
                "ZABBIX_URL impostato ma manca ZABBIX_API_TOKEN oppure ZABBIX_USER + ZABBIX_PASSWORD in .env"
            )

    laravel = LaravelConfig(
        api_url=os.getenv("LARAVEL_API_URL") or None,
        api_token=os.getenv("LARAVEL_API_TOKEN") or None,
    )

    path = Path(clients_yaml_path) if clients_yaml_path else BASE_DIR / "config" / "clients.yaml"
    if not path.exists():
        raise RuntimeError(
            f"File di configurazione clienti non trovato: {path}\n"
            "Copia config/clients.example.yaml in config/clients.yaml e personalizzalo."
        )
    with open(path, "r", encoding="utf-8") as f:
        raw = yaml.safe_load(f) or {}

    return AppConfig(
        zabbix=zabbix,
        laravel=laravel,
        clients=raw.get("clients", []),
        options=raw.get("options", {}),
    )
