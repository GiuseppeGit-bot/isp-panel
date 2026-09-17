"""Client minimale per le API JSON-RPC di Zabbix (nessun agente richiesto sui client).

Compatibile con Zabbix >= 5.4 (token API) e versioni precedenti (login utente/password).
Documentazione ufficiale: https://www.zabbix.com/documentation/current/en/manual/api
"""
from __future__ import annotations

import itertools
import logging
from typing import Any

import requests

logger = logging.getLogger(__name__)

WINDOWS_EVENT_LOG_SEVERITIES = {
    "information": 1,
    "warning": 2,
    "error": 4,
    "failure audit": 7,
    "success audit": 8,
    "critical": 9,
    "verbose": 10,
}


class ZabbixAPIError(RuntimeError):
    pass


class ZabbixClient:
    def __init__(self, url: str, api_token: str | None = None,
                 user: str | None = None, password: str | None = None,
                 timeout: int = 20, verify_ssl: bool = True):
        self.url = url
        self.timeout = timeout
        self.verify_ssl = verify_ssl
        self._id_counter = itertools.count(1)
        self._session = requests.Session()
        self._auth_token: str | None = api_token
        self._uses_api_token = bool(api_token)

        if not self._auth_token:
            if not (user and password):
                raise ValueError("Serve api_token oppure user+password")
            self._auth_token = self._login(user, password)

    # -- low level -----------------------------------------------------

    def _call(self, method: str, params: dict | list | None = None,
               auth_required: bool = True) -> Any:
        payload = {
            "jsonrpc": "2.0",
            "method": method,
            "params": params or {},
            "id": next(self._id_counter),
        }
        headers = {"Content-Type": "application/json-rpc"}
        if auth_required and self._auth_token:
            if self._uses_api_token:
                headers["Authorization"] = f"Bearer {self._auth_token}"
            else:
                payload["auth"] = self._auth_token

        resp = self._session.post(
            self.url, json=payload, headers=headers,
            timeout=self.timeout, verify=self.verify_ssl,
        )
        resp.raise_for_status()
        data = resp.json()
        if "error" in data:
            err = data["error"]
            raise ZabbixAPIError(
                f"Zabbix API error [{method}]: {err.get('message')} - {err.get('data')}"
            )
        return data["result"]

    def _login(self, user: str, password: str) -> str:
        result = self._call(
            "user.login",
            {"username": user, "password": password},
            auth_required=False,
        )
        return result

    # -- API di alto livello --------------------------------------------

    def get_hosts(self, host_group_name: str | None = None) -> list[dict]:
        """Ritorna gli host, opzionalmente filtrati per nome del gruppo."""
        params: dict[str, Any] = {
            "output": ["hostid", "host", "name", "status", "available",
                       "error", "maintenance_status"],
            "selectInterfaces": ["ip", "dns", "type", "available"],
            "selectGroups": ["name"],
        }
        if host_group_name:
            group = self._get_group_id(host_group_name)
            if group is None:
                logger.warning("Gruppo host '%s' non trovato su Zabbix", host_group_name)
                return []
            params["groupids"] = [group]

        return self._call("host.get", params)

    def _get_group_id(self, name: str) -> str | None:
        groups = self._call("hostgroup.get", {
            "output": ["groupid", "name"],
            "filter": {"name": [name]},
        })
        return groups[0]["groupid"] if groups else None

    def get_problems(self, host_ids: list[str] | None = None,
                      only_active: bool = True) -> list[dict]:
        """Problemi/allarmi attivi (equivalente al pannello Problemi di Zabbix)."""
        params: dict[str, Any] = {
            "output": "extend",
            "sortfield": ["eventid"],
            "sortorder": "DESC",
            "recent": not only_active,
        }
        if only_active:
            params["acknowledged"] = False
        if host_ids:
            params["hostids"] = host_ids

        problems = self._call("problem.get", params)
        trigger_ids = list({
            str(problem["objectid"])
            for problem in problems
            if problem.get("objectid") is not None
        })
        if not trigger_ids:
            return problems

        triggers = self._call("trigger.get", {
            "output": ["triggerid"],
            "triggerids": trigger_ids,
            "selectHosts": ["hostid", "name"],
        })
        hosts_by_trigger = {
            str(trigger["triggerid"]): trigger.get("hosts", [])
            for trigger in triggers
        }
        for problem in problems:
            problem["hosts"] = hosts_by_trigger.get(str(problem.get("objectid")), [])

        return problems

    def get_triggers_severity_summary(self, host_ids: list[str] | None = None) -> dict[str, int]:
        """Conteggio dei problemi attivi per livello di severità."""
        params: dict[str, Any] = {
            "output": ["triggerid", "priority"],
            "filter": {"value": 1},  # 1 = PROBLEM
            "monitored": True,
        }
        if host_ids:
            params["hostids"] = host_ids
        triggers = self._call("trigger.get", params)
        severities = {"0": "non classificato", "1": "informazione", "2": "avviso",
                      "3": "medio", "4": "alto", "5": "disastro"}
        summary = {label: 0 for label in severities.values()}
        for t in triggers:
            label = severities.get(str(t.get("priority", "0")), "sconosciuto")
            summary[label] = summary.get(label, 0) + 1
        return summary

    def get_power_events(self, host_ids: list[str], since: int, limit: int = 200) -> list[dict]:
        """Eventi di accensione/spegnimento/sospensione letti dal registro
        eventi di Windows raccolto dall'agente Zabbix (item "eventlog[System...]",
        già presente se l'host usa il template ufficiale "Windows by Zabbix
        agent" o equivalente - qui non configuriamo nulla di nuovo su Zabbix,
        leggiamo solo la cronologia che l'agente sta già raccogliendo).

        Se un host non ha un item eventlog sul System log (agente non
        installato, o non configurato per raccoglierlo), quell'host
        semplicemente non compare nel risultato - stesso principio "salta,
        non bloccare" già usato per gli altri controlli.
        """
        if not host_ids:
            return []

        items = self._call("item.get", {
            "output": ["itemid", "hostid", "key_"],
            "hostids": host_ids,
            "search": {"key_": "eventlog[System"},
            "searchWildcardsEnabled": True,
        })
        if not items:
            return []

        item_ids = [i["itemid"] for i in items]
        item_to_host = {i["itemid"]: i["hostid"] for i in items}

        history = self._call("history.get", {
            "output": "extend",
            "itemids": item_ids,
            "history": 2,  # 2 = valori di tipo "log" (eventlog)
            "time_from": since,
            "sortfield": "clock",
            "sortorder": "DESC",
            "limit": limit,
        })

        for entry in history:
            entry["hostid"] = item_to_host.get(entry.get("itemid"))
        return history

    def get_windows_event_logs(
        self,
        host_ids: list[str],
        since: int,
        log_names: list[str] | None = None,
        severity_names: list[str] | None = None,
        limit: int = 500,
    ) -> list[dict]:
        """Legge warning/errori dai registri eventi Windows già raccolti
        dagli item Zabbix ``eventlog[...]``.

        Non configura né interroga direttamente i PC: restituisce soltanto
        la cronologia che l'agente Windows ha già inviato a Zabbix. Per
        impostazione predefinita vengono considerati i registri System e
        Application e i livelli Warning, Error e Critical; Security resta
        escluso salvo configurazione esplicita perché può contenere dati
        sensibili.
        """
        if not host_ids:
            return []

        requested_logs = {
            name.strip().casefold()
            for name in (log_names or ["System", "Application"])
            if name.strip()
        }
        requested_severities = {
            WINDOWS_EVENT_LOG_SEVERITIES[name.strip().casefold()]
            for name in (severity_names or ["Warning", "Error", "Critical"])
            if name.strip().casefold() in WINDOWS_EVENT_LOG_SEVERITIES
        }

        items = self._call("item.get", {
            "output": ["itemid", "hostid", "key_"],
            "hostids": host_ids,
            "search": {"key_": "eventlog["},
            "filter": {"status": 0, "value_type": 2},
        })

        item_metadata: dict[str, dict[str, str]] = {}
        for item in items:
            key = item.get("key_", "")
            log_name = self._event_log_name_from_key(key)
            if log_name and log_name.casefold() in requested_logs:
                item_metadata[item["itemid"]] = {
                    "hostid": item["hostid"],
                    "log_name": log_name,
                }

        if not item_metadata:
            return []

        history = self._call("history.get", {
            "output": "extend",
            "itemids": list(item_metadata),
            "history": 2,
            "time_from": since,
            "sortfield": "clock",
            "sortorder": "DESC",
            "limit": limit,
        })

        result = []
        for entry in history:
            try:
                severity = int(entry.get("severity", 0))
            except (TypeError, ValueError):
                severity = 0

            if requested_severities and severity not in requested_severities:
                continue

            metadata = item_metadata.get(entry.get("itemid"))
            if metadata is None:
                continue

            enriched = dict(entry)
            enriched.update(metadata)
            result.append(enriched)

        return result

    @staticmethod
    def _event_log_name_from_key(key: str) -> str | None:
        """Estrae il nome del canale dal primo parametro di eventlog[]."""
        if not key.casefold().startswith("eventlog["):
            return None

        first_parameter = key[len("eventlog["):].split(",", 1)[0].rstrip("]")
        log_name = first_parameter.strip().strip('"').strip("'")
        return log_name or None

    def get_item_last_values(self, host_id: str, item_keys: list[str]) -> list[dict]:
        """Ultimi valori per una lista di chiavi item (es. metriche CPU/RAM/disco)."""
        return self._call("item.get", {
            "output": ["itemid", "name", "key_", "lastvalue", "lastclock", "units"],
            "hostids": [host_id],
            "filter": {"key_": item_keys},
        })

    def get_windows_host_metrics(self, host_id: str) -> dict[str, Any]:
        """Normalizza le metriche Windows più comuni senza dipendere dal
        nome visualizzato degli item. Supporta le chiavi dei template
        ufficiali Zabbix e lascia ``None`` quando un dato non è raccolto.
        """
        items = self._call("item.get", {
            "output": ["name", "key_", "lastvalue", "units"],
            "hostids": [host_id],
            "monitored": True,
        })
        values = {
            str(item.get("key_", "")): item.get("lastvalue")
            for item in items
            if item.get("key_")
        }

        def find(*needles: str) -> Any:
            for key, value in values.items():
                normalized = key.casefold().replace('"', "")
                if all(needle.casefold() in normalized for needle in needles):
                    return value
            return None

        def number(value: Any) -> float | None:
            try:
                return float(value)
            except (TypeError, ValueError):
                return None

        total_ram = number(find("vm.memory.size[total"))
        available_ram = number(find("vm.memory.size[available"))
        used_ram_percent = number(find("vm.memory.size[pused"))
        if used_ram_percent is None and total_ram and available_ram is not None:
            used_ram_percent = ((total_ram - available_ram) / total_ram) * 100

        disk_total = number(find("vfs.fs.size[c:", "total"))
        disk_free = number(find("vfs.fs.size[c:", "free"))
        disk_free_percent = number(find("vfs.fs.size[c:", "pfree"))
        if disk_free_percent is None and disk_total and disk_free is not None:
            disk_free_percent = (disk_free / disk_total) * 100

        cpu_used = number(find("system.cpu.util["))
        idle_cpu = number(find("system.cpu.util[", "idle"))
        if idle_cpu is not None:
            cpu_used = 100 - idle_cpu

        network_speeds = [
            number(value)
            for key, value in values.items()
            if key.casefold().startswith("net.if.speed[")
        ]
        network_speed = max((value for value in network_speeds if value is not None), default=None)

        return {
            "os": find("system.sw.os[") or find("system.uname"),
            "architecture": find("system.sw.arch"),
            "computer_name": find("system.hostname"),
            "cpu_cores": number(find("system.cpu.num")),
            "process_count": number(find("proc.num[")),
            "network_speed": f"{network_speed / 1_000_000_000:.1f} Gbps" if network_speed else None,
            "network_errors": 0,
            "disk_free_gb": disk_free / 1073741824 if disk_free is not None else None,
            "disk_total_gb": disk_total / 1073741824 if disk_total is not None else None,
            "disk_free_percent": disk_free_percent,
            "ram_total_gb": total_ram / 1073741824 if total_ram is not None else None,
            "ram_used_gb": (total_ram - available_ram) / 1073741824 if total_ram is not None and available_ram is not None else None,
            "ram_free_gb": available_ram / 1073741824 if available_ram is not None else None,
            "ram_used_percent": used_ram_percent,
            "cpu_used_percent": cpu_used,
        }

    def logout(self) -> None:
        try:
            self._call("user.logout", {})
        except (ZabbixAPIError, requests.RequestException):
            # Se Zabbix è già irraggiungibile (rete giù, host cambiato...),
            # non ha senso far fallire l'intero script solo per il logout.
            pass
