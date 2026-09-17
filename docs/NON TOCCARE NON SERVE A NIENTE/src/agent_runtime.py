from __future__ import annotations

import argparse
import base64
import hashlib
import json
import logging
import os
import platform as platform_module
import shutil
import socket
import subprocess
import sys
import time
import uuid
from logging.handlers import RotatingFileHandler
from dataclasses import dataclass
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

import requests
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import padding
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

try:
    from src.system_metrics import collect_system_metrics
    from src.windows_secrets import unprotect_machine_secret
    from src.zabbix_client import ZabbixAPIError, ZabbixClient
except ImportError:  # Esecuzione diretta da dentro la directory src.
    from system_metrics import collect_system_metrics
    from windows_secrets import unprotect_machine_secret
    from zabbix_client import ZabbixAPIError, ZabbixClient

ROOT = Path(__file__).resolve().parent
RESOURCES_DIR = ROOT / "resources"
AGENT_VERSION = "2.0.0"
logger = logging.getLogger("wifire-agent")


def configure_logging(platform: str) -> None:
    if logger.handlers:
        return

    if platform == "windows":
        state_dir = Path(os.getenv("ProgramData") or Path.home()) / "WifireAgent" / "logs"
    else:
        state_dir = Path("/var/lib/wifire-agent")

    try:
        state_dir.mkdir(parents=True, exist_ok=True)
        handler: logging.Handler = RotatingFileHandler(
            state_dir / "agent.log",
            maxBytes=5 * 1024 * 1024,
            backupCount=5,
            encoding="utf-8",
        )
    except OSError:
        handler = logging.StreamHandler()

    handler.setFormatter(logging.Formatter("%(asctime)s [%(levelname)s] %(message)s"))
    logger.addHandler(handler)
    logger.setLevel(logging.INFO)


def request_with_retry(method: str, url: str, *, attempts: int = 3, **kwargs: Any) -> requests.Response:
    sender = requests.get if method == "GET" else requests.post
    last_error: requests.RequestException | None = None

    for attempt in range(1, attempts + 1):
        try:
            response = sender(url, **kwargs)
            if response.status_code < 500 or attempt == attempts:
                return response
        except requests.RequestException as exc:
            last_error = exc
            if attempt == attempts:
                raise

        time.sleep(attempt)

    raise last_error or requests.RequestException("Richiesta fallita")


@dataclass
class AgentConfig:
    api_url: str
    api_token: str
    machine_id: str
    hostname: str
    platform: str = platform_module.system().lower()
    # NON è più l'intervallo della scansione pesante (quella gira solo una
    # volta al mese o su richiesta esplicita, vedi run_service()) - è
    # l'intervallo del controllo LEGGERO: attività/inattività locale +
    # "devo lanciare la scansione pesante adesso?". 60s di default, non 300:
    # esplicitamente richiesto per accorgersi subito di un PC lasciato
    # inattivo, e per reagire in fretta a una richiesta "manda ora i dati".
    poll_interval_seconds: int = 60
    script_name: str = "monitor.ps1"
    relay_mode: bool = False
    customer_name: str = "Cliente"
    zabbix_url: str = ""
    zabbix_group: str = ""
    zabbix_token: str = ""
    zabbix_verify_ssl: bool = True


def _bundle_root() -> Path:
    if getattr(sys, "frozen", False):
        meipass = getattr(sys, "_MEIPASS", None)
        if meipass:
            return Path(meipass)
        return Path(sys.executable).resolve().parent
    return ROOT


def load_embedded_ps1(name: str) -> Path:
    base_dir = _bundle_root()
    candidate = base_dir / "resources" / name
    if not candidate.exists():
        candidate = RESOURCES_DIR / name
    if not candidate.exists():
        raise FileNotFoundError(f"Embedded PowerShell script not found: {name}")
    return candidate


def ensure_msert_extracted() -> None:
    """Microsoft Safety Scanner incorporato nell'agente (Fase 2, "WiFire
    Agent unificato" - prima distribuito a parte via GPO): lo estrae in
    C:\\ProgramData\\WifireTools\\msert.exe al primo avvio, stesso percorso
    che monitor-local.ps1/run-safety-scanner.ps1 si aspettano già. Non fa
    nulla se non è Windows o se manca dal pacchetto (build vecchia):
    nessuna eccezione che risale fino al ciclo leggero."""
    if sys.platform != "win32":
        return
    try:
        source = load_embedded_ps1("msert.exe")
    except FileNotFoundError:
        return

    dest_dir = Path(os.environ.get("ProgramData", r"C:\ProgramData")) / "WifireTools"
    dest = dest_dir / "msert.exe"
    if dest.exists():
        return

    try:
        dest_dir.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(source, dest)
    except OSError as exc:
        logger.warning("Impossibile estrarre msert.exe: %s", exc)


def build_license_payload(machine_id: str, hostname: str, platform: str) -> dict[str, Any]:
    return {
        "machine_id": machine_id,
        "platform": platform,
        "event": "heartbeat",
        "hostname": hostname,
        "os": platform_module.platform(),
        "agent_version": AGENT_VERSION,
    }


def agent_endpoint(api_url: str, path: str) -> str:
    base = api_url.rstrip("/")
    if base.endswith("/api"):
        return base + path
    return base + "/api" + path


def installed_settings() -> dict[str, Any]:
    if sys.platform != "win32":
        return {}

    config_path = Path(os.getenv("ProgramData") or Path.home()) / "WifireAgent" / "config.json"
    if not config_path.exists():
        return {}

    settings = json.loads(config_path.read_text(encoding="utf-8"))
    for key in ("api_token", "zabbix_token"):
        protected = settings.get(f"{key}_protected")
        if protected:
            settings[key] = unprotect_machine_secret(str(protected))
    return settings


def collect_zabbix_snapshot(config: AgentConfig) -> tuple[list[dict[str, Any]], list[dict[str, Any]]]:
    if not config.zabbix_url or not config.zabbix_token:
        return [], []

    client = ZabbixClient(
        url=config.zabbix_url,
        api_token=config.zabbix_token,
        verify_ssl=config.zabbix_verify_ssl,
    )
    try:
        hosts = client.get_hosts(config.zabbix_group or None)
        host_ids = [str(host["hostid"]) for host in hosts]
        problems = client.get_problems(host_ids)
        for host in hosts:
            try:
                host["metrics"] = client.get_windows_host_metrics(str(host["hostid"]))
            except (ZabbixAPIError, requests.RequestException) as exc:
                logger.warning("Metriche Zabbix non disponibili per %s: %s", host.get("name"), exc)
                host["metrics"] = {}
        return hosts, problems
    finally:
        client.logout()


def encrypt_relay_payload(public_key_pem: str, plaintext: bytes) -> dict[str, Any]:
    public_key = serialization.load_pem_public_key(public_key_pem.encode("utf-8"))
    symmetric_key = AESGCM.generate_key(bit_length=256)
    nonce = os.urandom(12)
    ciphertext = AESGCM(symmetric_key).encrypt(nonce, plaintext, None)
    wrapped_key = public_key.encrypt(
        symmetric_key,
        padding.OAEP(
            mgf=padding.MGF1(algorithm=hashes.SHA1()),
            algorithm=hashes.SHA1(),
            label=None,
        ),
    )
    return {
        "version": 1,
        "wrapped_key": base64.b64encode(wrapped_key).decode("ascii"),
        "nonce": base64.b64encode(nonce).decode("ascii"),
        "ciphertext": base64.b64encode(ciphertext).decode("ascii"),
    }


def get_license_status(config: AgentConfig | str, api_token: str | None = None, machine_id: str | None = None, client_id: int | str | None = None, timeout: int = 10) -> dict[str, Any]:
    if isinstance(config, str):
        if api_token is None or machine_id is None:
            raise ValueError("Per la compatibilità legacy servono api_token e machine_id.")
        config = AgentConfig(
            api_url=config,
            api_token=api_token,
            machine_id=machine_id,
            hostname=socket.gethostname(),
            platform="windows",
        )

    payload = build_license_payload(config.machine_id, config.hostname, config.platform)
    path = "/relay/agent/license-check" if config.relay_mode else "/agent/license-check"
    url = agent_endpoint(config.api_url, path)

    try:
        response = request_with_retry(
            "POST",
            url,
            headers={
                "Authorization": f"Bearer {config.api_token}",
                "Content-Type": "application/json",
            },
            data=json.dumps(payload),
            timeout=timeout,
        )
    except requests.RequestException as exc:
        return {"active": False, "status": "offline", "reason": str(exc)}

    try:
        result = response.json()
    except ValueError:
        return {"active": False, "status": "invalid_response", "reason": "invalid_json"}

    result["http_status"] = response.status_code
    return result


def check_license(config: AgentConfig | str, api_token: str | None = None, machine_id: str | None = None, client_id: int | str | None = None, timeout: int = 10) -> bool:
    return bool(get_license_status(config, api_token, machine_id, client_id, timeout).get("active", False))


def fetch_config(config: AgentConfig, timeout: int = 15) -> dict[str, Any]:
    if config.relay_mode:
        return {"active": True, "poll_interval_seconds": config.poll_interval_seconds}

    url = agent_endpoint(config.api_url, "/agent/config")
    try:
        response = request_with_retry(
            "GET",
            url,
            headers={"Authorization": f"Bearer {config.api_token}"},
            timeout=timeout,
        )
        if response.status_code != 200:
            return {"active": False, "reason": f"http_{response.status_code}"}
        return response.json()
    except requests.RequestException as exc:
        return {"active": False, "reason": str(exc)}


def run_monitoring_script(
    script_name: str = "monitor.ps1",
    *,
    machine_id: str,
    client_id: int | str,
    output_path: str | None = None,
    period_from: str | None = None,
    period_to: str | None = None,
    security_scan_interval_hours: int | None = None,
) -> subprocess.CompletedProcess[str]:
    script_path = load_embedded_ps1(script_name)
    args = [
        "powershell.exe",
        "-NoProfile",
        "-ExecutionPolicy",
        "Bypass",
        "-File",
        str(script_path),
        "-MachineId",
        str(machine_id),
        "-ClientId",
        str(client_id),
        "-PwdExpiryDays",
        os.getenv("AGENT_PWD_EXPIRY_DAYS", "14"),
    ]
    # Intervallo scelto dal tecnico con "manda ora i dati" (Machine::
    # requestFullCheck($from, $to)) - se assente, il vecchio comportamento
    # (-ActivityHoursBack 0 = dal primo del mese ad ora) resta invariato.
    if period_from and period_to:
        args.extend(["-PeriodFrom", period_from, "-PeriodTo", period_to])
    else:
        args.extend(["-ActivityHoursBack", os.getenv("AGENT_ACTIVITY_HOURS_BACK", "0")])
    if output_path:
        args.extend(["-OutputPath", output_path])
    # -SecurityScanIntervalHours esiste solo su monitor-local.ps1 (Fase 1/3
    # del "WiFire Agent unificato") - monitor.ps1 (il giro su tutto il
    # dominio) non lo dichiara nel suo param(), passarlo lì darebbe un
    # errore "parametro non trovato".
    if security_scan_interval_hours is not None and script_name == "monitor-local.ps1":
        args.extend(["-SecurityScanIntervalHours", str(security_scan_interval_hours)])

    # Bug reale: WifireAgent.exe è compilato con --noconsole (nessuna finestra
    # per l'exe stesso), ma senza questo flag Windows apre comunque una NUOVA
    # finestra di prompt per ogni powershell.exe lanciato da qui - una ad ogni
    # ciclo di monitoraggio (ogni 5 minuti di default), quindi ben visibile
    # sul PC del cliente anche se l'agente stesso non ha mai avuto finestra.
    # CREATE_NO_WINDOW esiste solo su Windows: getattr con fallback 0 evita un
    # AttributeError se mai eseguito su un altro sistema operativo (qui non
    # dovrebbe succedere: run_cycle() chiama questa funzione solo quando
    # config.platform == "windows", ma il fallback resta comunque innocuo).
    creation_flags = getattr(subprocess, "CREATE_NO_WINDOW", 0)

    # 180s erano troppo pochi su un Domain Controller reale (più utenti/PC
    # AD da enumerare che su un PC normale): andava in timeout regolarmente
    # prima ancora di produrre un output, con lo script magari a metà
    # dell'enumerazione. Nessun limite di default: il ciclo è schedulato
    # una volta al mese, non è mai urgente, meglio aspettare che finisca
    # piuttosto che troncarlo a metà. Chi vuole comunque un tetto (es. per
    # accorgersi di uno script davvero bloccato) può impostare
    # AGENT_SCRIPT_TIMEOUT_SECONDS.
    raw_timeout = os.getenv("AGENT_SCRIPT_TIMEOUT_SECONDS", "")
    timeout_seconds = int(raw_timeout) if raw_timeout.strip() else None

    return subprocess.run(
        args, capture_output=True, text=True, timeout=timeout_seconds,
        creationflags=creation_flags,
    )


def _parse_event_time(value: Any) -> datetime | None:
    if not isinstance(value, str):
        return None
    text = value.strip()
    if text.endswith("Z"):
        text = text[:-1] + "+00:00"
    try:
        return datetime.fromisoformat(text)
    except ValueError:
        return None


def _hibernate_correlated_shutdowns(events: list[Any]) -> set[str]:
    """Rispecchia DeviceUptimeAnalyzer::findHibernateCorrelatedShutdowns()
    (app/Support/DeviceUptimeAnalyzer.php) - un 6008 seguito, prima del
    prossimo spegnimento regolare, da una vera ripresa da sospensione
    (resume) e' un ciclo di ibernazione pianificato via GPO, non un
    guasto: va escluso qui esattamente come lato Laravel, altrimenti il
    banner in cima al report e la tabella Salute PC mostrerebbero numeri
    diversi per lo stesso PC (richiesto esplicitamente, 16/09/2026)."""
    correlated: set[str] = set()
    pending: str | None = None
    for event in events:
        if not isinstance(event, dict):
            continue
        event_type = event.get("Type")
        if event_type == "unexpected_shutdown":
            pending = event.get("Time")
        elif event_type == "resume" and pending is not None:
            correlated.add(pending)
            pending = None
        elif event_type == "shutdown":
            pending = None
    return correlated


def _is_regular_automated_cycle(shutdown_times: list[Any]) -> bool:
    """Rispecchia DeviceUptimeAnalyzer::isRegularAutomatedCycle() - stesse
    soglie (minimo 4 eventi, variazione massima 15%, distanza media
    massima 6 ore): intervalli statisticamente regolari indicano un
    timer/presa di risparmio energetico, non un guasto hardware reale."""
    parsed = sorted(t for t in (_parse_event_time(v) for v in shutdown_times) if t is not None)
    if len(parsed) < 4:
        return False

    gaps_minutes = [(parsed[i] - parsed[i - 1]).total_seconds() / 60 for i in range(1, len(parsed))]
    average_gap = sum(gaps_minutes) / len(gaps_minutes)
    if average_gap <= 0 or average_gap > 360:
        return False

    variance = sum((gap - average_gap) ** 2 for gap in gaps_minutes) / len(gaps_minutes)
    standard_deviation = variance ** 0.5

    return (standard_deviation / average_gap) <= 0.15


def activity_alerts(payload: dict[str, Any]) -> tuple[str | None, list[str]]:
    activity = payload.get("data", {}).get("user_activity", {})
    if isinstance(activity, list):
        activity = activity[0] if activity and isinstance(activity[0], dict) else {}
    if not isinstance(activity, dict) or not activity:
        return None, []

    severity: str | None = None
    reasons: list[str] = []
    status = str(activity.get("status") or "not_configured")
    if status in {"not_configured", "no_events", "error"}:
        severity = "warning"
        reasons.append(str(activity.get("message") or "Raccolta eventi Windows non disponibile."))

    failed_logons = int(activity.get("failed_logons") or 0)
    if failed_logons >= 20:
        severity = "critical"
        reasons.append(f"{failed_logons} accessi interattivi falliti nel periodo.")
    elif failed_logons >= 5:
        severity = severity or "warning"
        reasons.append(f"{failed_logons} accessi interattivi falliti nel periodo.")

    events = activity.get("events") if isinstance(activity.get("events"), list) else []
    hibernate_correlated = _hibernate_correlated_shutdowns(events)
    genuine_shutdown_times = [
        event.get("Time")
        for event in events
        if isinstance(event, dict) and event.get("Type") == "unexpected_shutdown" and event.get("Time") not in hibernate_correlated
    ]
    if _is_regular_automated_cycle(genuine_shutdown_times):
        # Ciclo automatico regolare (timer/GPO) - non un guasto, va tolto
        # dal conteggio ovunque, non solo abbassato di gravità (richiesto
        # esplicitamente, 16/09/2026).
        genuine_shutdown_times = []
    unexpected_shutdowns = len(genuine_shutdown_times)
    if unexpected_shutdowns > 0:
        severity = severity or "warning"
        reasons.append(f"{unexpected_shutdowns} spegnimenti anomali rilevati.")

    if activity.get("max_events_reached") is True:
        severity = severity or "warning"
        reasons.append("Raggiunto il limite massimo di eventi: il periodo potrebbe essere incompleto.")

    return severity, reasons


def normalize_report(config: AgentConfig, payload: dict[str, Any]) -> dict[str, Any]:
    generated_at = payload.get("timestamp") or datetime.now(timezone.utc).isoformat()
    derived_severity, derived_alerts = activity_alerts(payload)
    summary = {
        "hostname": config.hostname,
        "machine_id": config.machine_id,
        "platform": config.platform,
        "status": payload.get("status", "ok"),
        "counts": payload.get("counts", {}),
        "activity_alerts": derived_alerts,
    }

    return {
        "machine_id": config.machine_id,
        "report_type": "monthly",
        "status": payload.get("status", "ok"),
        "summary": summary,
        "payload": payload,
        "severity": payload.get("severity") or derived_severity,
        "generated_at": generated_at,
        "platform": config.platform,
        "hostname": config.hostname,
        # Anche /agent/report deve poter aggiornare OS/versione agente,
        # non solo /agent/license-check e /agent/heartbeat: senza questi
        # due campi Machine.os/agent_version restavano "stantii" finché
        # non arrivava un heartbeat o un license-check separato.
        "os": platform_module.platform(),
        "agent_version": AGENT_VERSION,
    }


def post_report(config: AgentConfig, report: dict[str, Any], timeout: int = 20) -> dict[str, Any]:
    url = agent_endpoint(config.api_url, "/agent/report")
    try:
        response = request_with_retry(
            "POST",
            url,
            headers={
                "Authorization": f"Bearer {config.api_token}",
                "Content-Type": "application/json",
            },
            data=json.dumps(report),
            timeout=timeout,
        )
        if response.status_code >= 400:
            return {"ok": False, "status": response.status_code, "reason": response.text}
        return {"ok": True, **response.json()}
    except requests.RequestException as exc:
        return {"ok": False, "status": "network_error", "reason": str(exc)}


def post_relay_report(
    config: AgentConfig,
    report: dict[str, Any],
    public_key_pem: str,
    timeout: int = 60,
) -> dict[str, Any]:
    report_uuid = str(uuid.uuid4())
    # L'agente invia esclusivamente dati strutturati. HTML e PDF vengono
    # creati una sola volta dal gestionale, dopo modifica e approvazione.
    plaintext_payload: dict[str, Any] = {"report": report}
    plaintext = json.dumps(
        plaintext_payload,
        separators=(",", ":"),
        ensure_ascii=False,
    ).encode("utf-8")
    request_payload = {
        "uuid": report_uuid,
        "generated_at": report["generated_at"],
        "content_sha256": hashlib.sha256(plaintext).hexdigest(),
        "envelope": encrypt_relay_payload(public_key_pem, plaintext),
    }
    try:
        response = request_with_retry(
            "POST",
            agent_endpoint(config.api_url, "/relay/agent/reports"),
            headers={
                "Authorization": f"Bearer {config.api_token}",
                "Content-Type": "application/json",
            },
            data=json.dumps(request_payload),
            timeout=timeout,
        )
        if response.status_code >= 400:
            return {"ok": False, "status": response.status_code, "reason": response.text}
        return {"ok": True, **response.json()}
    except requests.RequestException as exc:
        return {"ok": False, "status": "network_error", "reason": str(exc)}


def run_cycle(config: AgentConfig) -> dict[str, Any]:
    license = get_license_status(config)
    if not license.get("active"):
        # Il proxy relay risponde ai token non validi/macchine non attive
        # con {"message": "Unauthorized."} (nessun campo "reason") - senza
        # questo fallback il log diceva solo "license_inactive" e basta,
        # indistinguibile da un vero blocco licenza lato gestionale.
        reason = license.get("reason") or license.get("message") or "license_inactive"
        http_status = license.get("http_status")
        if http_status is not None:
            reason = f"{reason} (http_status={http_status})"
        return {"active": False, "status": "blocked", "reason": reason}

    cfg = fetch_config(config)
    if not cfg.get("active"):
        return {"active": False, "status": "blocked", "reason": cfg.get("reason", "config_unavailable")}

    # NB: in relay_mode lo Zabbix "via proxy" non esiste più (il proxy nella
    # rete del cliente fa solo store-and-forward dei pacchetti cifrati,
    # nessuna funzione Zabbix - decisione architetturale, vedi RIEPILOGO.md).
    # config.zabbix_url resta vuoto: collect_zabbix_snapshot() lo rileva e
    # ritorna liste vuote senza errori, i dati Zabbix per il PDF li unisce
    # solo il gestionale, che interroga Zabbix in locale.
    if license.get("customer_name"):
        config.customer_name = str(license["customer_name"])

    payload: dict[str, Any]
    script_return_code = 0
    if config.platform == "windows":
        result = run_monitoring_script(
            script_name=config.script_name,
            machine_id=config.machine_id,
            client_id=license.get("customer_id"),
            output_path=None,
            period_from=license.get("full_check_period_from"),
            period_to=license.get("full_check_period_to"),
            security_scan_interval_hours=license.get("security_scan_interval_hours"),
        )
        script_return_code = result.returncode
        stdout = result.stdout.strip()
        stderr = result.stderr.strip()
        try:
            payload = json.loads(stdout) if stdout else {}
        except json.JSONDecodeError:
            payload = {
                "status": "error",
                "reason": "invalid_json_output",
                "stdout": result.stdout,
                "stderr": result.stderr,
            }
        if result.returncode != 0:
            payload.setdefault("status", "error")
            payload.setdefault("reason", "powershell_script_failed")
            payload.setdefault("powershell_exit_code", result.returncode)
            if stderr:
                payload.setdefault("stderr", stderr)
            if stdout:
                payload.setdefault("stdout", stdout)
        payload.setdefault("status", "ok" if result.returncode == 0 else "error")
        try:
            zabbix_hosts, zabbix_problems = collect_zabbix_snapshot(config)
        except (ZabbixAPIError, requests.RequestException, ValueError) as exc:
            logger.warning("Zabbix non disponibile, il report AD locale continua: %s", exc)
            zabbix_hosts, zabbix_problems = [], []
        payload.setdefault("data", {})["zabbix_hosts"] = zabbix_hosts
        payload["data"]["zabbix_problems"] = zabbix_problems
    else:
        payload = collect_system_metrics().to_dict()
        payload["status"] = "ok"

    payload.setdefault("machine_id", config.machine_id)
    payload.setdefault("client_id", license.get("customer_id"))
    normalized = normalize_report(config, payload)
    if config.relay_mode and config.platform == "windows":
        public_key = str(license.get("encryption_public_key") or "")
        if not public_key:
            return {"active": False, "status": "blocked", "reason": "relay_public_key_missing"}

        report_result = post_relay_report(config, normalized, public_key)
    else:
        report_result = post_report(config, normalized)

    return {
        "active": True,
        "license": license,
        "config": cfg,
        "script_return_code": script_return_code,
        "report": report_result,
        "machine": normalized,
    }


def _license_state_path(platform: str) -> Path:
    if platform == "windows":
        state_dir = Path(os.getenv("ProgramData") or Path.home()) / "WifireAgent"
    else:
        state_dir = Path("/var/lib/wifire-agent")

    return state_dir / "license-state.json"


def _log_license_transition(platform: str, active: bool, reason: str | None) -> None:
    """Logga lo stato licenza solo quando CAMBIA rispetto all'ultimo ciclo
    leggero, non ad ogni controllo (ogni minuto, per design - vedi
    run_light_cycle()). Senza questo, un cliente con licenza davvero
    disattivata per giorni riempie agent.log con la stessa identica riga
    ogni 60 secondi, rendendo impossibile trovare altro dentro. Lo stato
    va salvato su disco (non in memoria) perche' il processo Python parte
    da zero ad ogni tick del Task Scheduler (--light), non gira in
    continuo tra un minuto e l'altro.
    """
    path = _license_state_path(platform)
    previous_reason: str | None = None
    try:
        if path.exists():
            previous_reason = json.loads(path.read_text(encoding="utf-8")).get("reason")
    except (OSError, ValueError):
        previous_reason = None

    current_reason = None if active else (reason or "license_inactive")
    if current_reason == previous_reason:
        return

    if active:
        logger.info("Licenza tornata attiva (era: %s).", previous_reason or "sconosciuto")
    else:
        logger.warning("Licenza non attiva, salto i cicli leggeri finche' non cambia: %s", current_reason)

    try:
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps({"reason": current_reason}), encoding="utf-8")
    except OSError:
        pass


def run_light_cycle(config: AgentConfig) -> dict[str, Any]:
    """UN controllo leggero: chiede solo se è il momento della scansione
    pesante (Machine::shouldRunFullCheck() lato Laravel - una volta al
    mese in automatico, o subito su richiesta esplicita "manda ora i
    dati") e la lancia se sì, invece di farlo ad ogni giro come prima.
    L'inattività dei singoli PC la calcola Zabbix (già installato su
    ognuno), non l'agente in locale - vedi ZabbixApiService lato
    gestionale. Usata sia da run_service() (loop continuo) sia dal flag
    --light di main() (un'esecuzione sola, per Task Scheduler - vedi
    installer_gui.py::register_scheduled_task, che lo richiama ogni
    minuto invece di far girare un processo sempre acceso)."""
    license = get_license_status(config)
    if not license.get("active"):
        reason = license.get("reason") or license.get("message") or "license_inactive"
        _log_license_transition(config.platform, active=False, reason=reason)

        return {"active": False, "reason": reason, "ran_full_check": False}

    _log_license_transition(config.platform, active=True, reason=None)

    if not license.get("run_full_check"):
        return {"active": True, "ran_full_check": False}

    result = run_cycle(config)
    logger.info(
        "Scansione completa eseguita: active=%s reason=%s report_ok=%s",
        result.get("active"),
        result.get("reason"),
        (result.get("report") or {}).get("ok"),
    )

    return {**result, "ran_full_check": True}


def run_service(config: AgentConfig) -> None:
    """Loop continuo (ogni poll_interval_seconds, 60s di default) per chi
    preferisce un processo sempre acceso invece della scansione via Task
    Scheduler (--light, usato dall'installer) - stessa logica di
    run_light_cycle(), ripetuta qui invece che ad ogni avvio del processo."""
    while True:
        try:
            run_light_cycle(config)
        except Exception as exc:  # pragma: no cover - runtime guard
            logger.exception("Errore durante il ciclo agente: %s", exc)
        time.sleep(config.poll_interval_seconds)


def build_parser() -> argparse.ArgumentParser:
    settings = installed_settings()
    parser = argparse.ArgumentParser(description="Wifire agent for customer machines.")
    parser.add_argument("--once", action="store_true", help="forza SUBITO la scansione completa e termina (test manuale - ignora shouldRunFullCheck)")
    parser.add_argument("--light", action="store_true", help="un controllo leggero e termina: lancia la scansione completa solo se e' il momento (usato da Task Scheduler, ogni minuto)")
    parser.add_argument("--service", action="store_true", help="esegue il loop continuo in background invece che via Task Scheduler")
    parser.add_argument("--api-url", default=settings.get("api_url") or os.getenv("AGENT_API_URL") or os.getenv("LARAVEL_API_URL"), help="URL base del relay o gestionale")
    parser.add_argument("--api-token", default=settings.get("api_token") or os.getenv("AGENT_API_TOKEN") or os.getenv("AUDIT_INGEST_TOKEN"), help="token API della macchina")
    parser.add_argument("--machine-id", default=settings.get("machine_id") or os.getenv("AGENT_MACHINE_ID") or os.getenv("MACHINE_ID") or socket.gethostname(), help="ID macchina")
    parser.add_argument("--hostname", default=settings.get("hostname") or os.getenv("AGENT_HOSTNAME") or socket.gethostname(), help="hostname macchina")
    parser.add_argument("--poll-interval", type=int, default=int(os.getenv("AGENT_POLL_INTERVAL_SECONDS") or "60"), help="intervallo del controllo leggero in secondi (attività locale + verifica scansione pesante pendente)")
    parser.add_argument("--script-name", default="monitor.ps1", help="script PowerShell incorporato da eseguire")
    parser.add_argument("--relay", action="store_true", default=bool(settings.get("relay_mode")), help="usa il proxy cloud cifrato")
    parser.add_argument("--customer-name", default=settings.get("customer_name") or "Cliente", help="nome cliente nel PDF")
    parser.add_argument("--zabbix-url", default=settings.get("zabbix_url") or "")
    parser.add_argument("--zabbix-group", default=settings.get("zabbix_group") or "")
    parser.add_argument("--zabbix-token", default=settings.get("zabbix_token") or "")
    return parser


def main(argv: list[str] | None = None) -> int:
    parser = build_parser()
    args = parser.parse_args(argv)

    if not args.api_url or not args.api_token:
        parser.error("AGENT_API_URL e AGENT_API_TOKEN sono obbligatori o vanno passati come argomenti.")

    config = AgentConfig(
        api_url=args.api_url,
        api_token=args.api_token,
        machine_id=args.machine_id,
        hostname=args.hostname,
        platform=platform_module.system().lower(),
        poll_interval_seconds=args.poll_interval,
        script_name=args.script_name,
        relay_mode=args.relay,
        customer_name=args.customer_name,
        zabbix_url=args.zabbix_url,
        zabbix_group=args.zabbix_group,
        zabbix_token=args.zabbix_token,
    )
    configure_logging(config.platform)
    ensure_msert_extracted()

    if args.service:
        run_service(config)
        return 0

    if args.light:
        try:
            run_light_cycle(config)
        except Exception as exc:  # pragma: no cover - runtime guard
            logger.exception("Controllo leggero fallito: %s", exc)
            return 1

        return 0

    # Bug reale: compilato --noconsole/--windowed, quando Task Scheduler
    # lancia l'exe in background sys.stdout è None - un print() qui andava
    # in crash con AttributeError ("'NoneType' object has no attribute
    # 'write'") ancora prima di scrivere qualunque riga di log, e qualsiasi
    # eccezione sollevata da run_cycle() (es. lo script PowerShell in
    # timeout) restava non intercettata: l'unica traccia era "exit code 1"
    # in Task Scheduler, log completamente vuoto, nessun modo di capire
    # cosa fosse successo davvero.
    try:
        result = run_cycle(config)
    except Exception as exc:  # pragma: no cover - runtime guard
        logger.exception("Ciclo agente fallito: %s", exc)
        return 1

    logger.info(
        "Ciclo completato: active=%s reason=%s report_ok=%s",
        result.get("active"),
        result.get("reason"),
        (result.get("report") or {}).get("ok"),
    )
    if sys.stdout is not None:
        print(json.dumps(result, indent=2, default=str))
    return 0 if result.get("active") else 1


if __name__ == "__main__":
    raise SystemExit(main())
