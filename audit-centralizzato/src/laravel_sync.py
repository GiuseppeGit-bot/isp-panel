"""Comunicazione col gestionale Laravel: da lì il bot chiede, per ogni
cliente, quali moduli eseguire (zabbix/osint - "cosa il cliente paga per
avere"), e lì invia i risultati di ogni report generato, così lo storico
("quando è stato inviato, se è stato ricevuto") vive nel gestionale stesso.

Non scrive mai direttamente sul DB di Laravel: parla solo con l'endpoint API
protetto da token condiviso (vedi il modulo app/Http/Controllers/Api/
AuditReportController.php nel progetto Laravel).

Ogni funzione qui è difensiva: un problema di rete/API verso il gestionale
non deve mai bloccare la generazione/invio del report stesso.
"""
from __future__ import annotations

import json
import logging
from typing import Any

import requests

logger = logging.getLogger(__name__)


def fetch_client_settings(
    api_url: str,
    api_token: str,
    timeout: int = 15,
) -> dict[int, dict[str, Any]] | None:
    """Chiede al gestionale, per ogni cliente con almeno un modulo attivo,
    quali moduli eseguire e a chi inviare il report.

    Ritorna un dizionario {laravel_client_id: {...}} quando Laravel risponde,
    anche se è vuoto (nessun cliente attivo). Ritorna None in caso di
    problemi di rete/API o configurazione assente: questa distinzione evita
    di riattivare il fallback locale per clienti deliberatamente disabilitati
    nel gestionale.
    """
    if not api_url or not api_token:
        logger.debug("Integrazione Laravel non configurata: nessun parametro per-cliente disponibile.")
        return None

    try:
        resp = requests.get(
            api_url.rstrip("/") + "/audit/customers-settings",
            headers={"Authorization": f"Bearer {api_token}"},
            timeout=timeout,
        )
        resp.raise_for_status()
        raw = resp.json().get("clients", {})
        # Le chiavi JSON sono sempre stringhe: le riportiamo a int per
        # confrontarle comodamente con laravel_client_id (che è un intero).
        return {int(k): v for k, v in raw.items()}
    except (requests.RequestException, ValueError) as exc:
        logger.warning(
            "Impossibile recuperare i parametri clienti dal gestionale: %s. "
            "Uso il fallback locale (esegui tutti i moduli configurati in clients.yaml).",
            exc,
        )
        return None


def push_report_to_laravel(
    api_url: str,
    api_token: str,
    laravel_client_id: int,
    generated_at_iso: str,
    modules_run: list[str],
    active_problems_count: int,
    ssl_warning_count: int,
    ssl_error_count: int,
    spf_missing: bool,
    dmarc_missing: bool,
    dnsbl_listed_count: int,
    findings: dict | None = None,
    email_sent_at_iso: str | None = None,
    email_send_error: str | None = None,
    timeout: int = 30,
) -> bool:
    """Ritorna True se l'invio è riuscito. Non solleva mai eccezioni verso il
    chiamante: un problema di rete/API verso il gestionale non deve bloccare
    la generazione del report.

    `findings` è il dato grezzo completo raccolto per questo cliente. Il
    gestionale lo storicizza e lo incorpora nel report mensile unico.
    """
    if not api_url or not api_token:
        logger.debug("Integrazione Laravel non configurata: salto la sincronizzazione.")
        return False

    fields = {
        "customer_id": str(laravel_client_id),
        "generated_at": generated_at_iso,
        "modules_run": json.dumps(modules_run),
        "active_problems_count": str(active_problems_count),
        "ssl_warning_count": str(ssl_warning_count),
        "ssl_error_count": str(ssl_error_count),
        "spf_missing": "1" if spf_missing else "0",
        "dmarc_missing": "1" if dmarc_missing else "0",
        "dnsbl_listed_count": str(dnsbl_listed_count),
    }
    if findings is not None:
        fields["findings"] = json.dumps(findings)
    if email_sent_at_iso:
        fields["email_sent_at"] = email_sent_at_iso
    if email_send_error:
        fields["email_send_error"] = email_send_error

    try:
        resp = requests.post(
            api_url.rstrip("/") + "/audit/reports",
            data=fields,
            headers={"Authorization": f"Bearer {api_token}"},
            timeout=timeout,
        )
        resp.raise_for_status()
        logger.info("Storico aggiornato su Laravel per customer_id=%s", laravel_client_id)
        return True
    except requests.RequestException as exc:
        logger.warning("Impossibile aggiornare lo storico su Laravel: %s", exc)
        return False
