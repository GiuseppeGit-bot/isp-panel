"""Orchestratore principale: per ogni cliente, interroga Zabbix (una sede
alla volta, ognuna col suo gruppo host) e/o esegue i controlli OSINT/
perimetrali (solo i moduli che il cliente ha attivi sul gestionale) e invia
i dati strutturati al gestionale, unico responsabile del report finale.

Uso:
    python -m src.main --config config/clients.yaml
    python -m src.main --only-client "Cliente Esempio SRL"
    python -m src.main --dry-run           # nessuna chiamata Zabbix/DNS/SSL, solo verifica config
"""
from __future__ import annotations

import argparse
import logging
import sys

import datetime as dt
import requests

from dataclasses import asdict

from .config import AppConfig, ZabbixConfig, load_config
from .laravel_sync import (
    fetch_client_settings,
    push_report_to_laravel,
)
from .osint_checks import (
    check_dns_records,
    check_public_ip,
    check_ssl_certificate,
)
from .report_builder import build_host_evaluations, format_power_events, format_windows_event_logs, resolve_reporting_period
from .zabbix_client import ZabbixAPIError, ZabbixClient

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
)
logger = logging.getLogger("audit")


class ZabbixClientPool:
    """Riusa un ZabbixClient per (url, token) invece di riconnettersi ad
    ogni sede: molte sedi di clienti diversi condividono spesso lo stesso
    server Zabbix (un solo MSP che monitora tutti), quindi la stessa
    connessione autenticata basta per tutte.
    """

    def __init__(self) -> None:
        self._clients: dict[tuple[str, str], ZabbixClient | None] = {}

    def get(self, url: str, token: str) -> ZabbixClient | None:
        key = (url, token)

        if key not in self._clients:
            try:
                self._clients[key] = ZabbixClient(url=url, api_token=token)
            except (ZabbixAPIError, ValueError, Exception) as exc:  # non deve bloccare l'intero run
                logger.error("Impossibile connettersi a Zabbix (%s): %s", url, exc)
                self._clients[key] = None

        return self._clients[key]

    def logout_all(self) -> None:
        for client in self._clients.values():
            if client is not None:
                client.logout()


def resolve_client_settings(
    client: dict,
    laravel_settings: dict[int, dict[str, Any]] | None,
    fallback_zabbix: ZabbixConfig | None = None,
) -> dict[str, Any]:
    """Decide cosa eseguire per questo cliente: quali moduli, e per Zabbix
    la lista delle sue sedi (ognuna col proprio gruppo host).

    Il gestionale Laravel è la fonte di verità ("cosa il cliente paga per
    avere" e "dove sono i suoi PC"): se il cliente ha un laravel_client_id
    mappato e Laravel ha risposto, usiamo esattamente quei parametri. Se
    Laravel non è raggiungibile/non configurato, o il cliente non è
    mappato, ripieghiamo sul comportamento storico: esegui tutto quello che
    clients.yaml configura per lui, con UNA sola "sede" implicita basata su
    zabbix_host_group nello YAML + lo Zabbix "di riserva" del bot (se
    configurato in .env) - un problema di rete verso il gestionale non deve
    mai far saltare un audit già pianificato.
    """
    laravel_client_id = client.get("laravel_client_id")

    if laravel_client_id is not None and laravel_settings is not None:
        if laravel_client_id in laravel_settings:
            settings = laravel_settings[laravel_client_id]
            return {
                "zabbix_enabled": bool(settings.get("zabbix_enabled")),
                "osint_enabled": bool(settings.get("osint_enabled")),
                # Laravel ha risposto per questo cliente: la sua lista di
                # destinatari è DEFINITIVA, anche se vuota (invio email
                # disattivato dalla scheda cliente) - niente fallback su
                # clients.yaml in questo caso.
                "recipients": settings.get("recipients") or [],
                "sites": settings.get("sites") or [],
            }

        # Laravel è raggiungibile ma non ha restituito questo cliente: i
        # suoi moduli sono disattivati (l'endpoint espone solo clienti con
        # almeno un modulo attivo) oppure l'id non esiste. In entrambi i
        # casi non dobbiamo scavalcare la fonte di verità col fallback YAML.
        return {
            "zabbix_enabled": False,
            "osint_enabled": False,
            "recipients": [],
            "sites": [],
        }

    # Fallback: nessuna informazione da Laravel per questo cliente (non
    # mappato, o gestionale irraggiungibile) -> comportamento storico,
    # esegui tutto ciò che è configurato in YAML, recipients incluso.
    fallback_sites = []
    if client.get("zabbix_host_group") and fallback_zabbix is not None:
        fallback_sites = [{
            "name": client["name"],
            "zabbix_url": fallback_zabbix.url,
            "zabbix_auth_token": fallback_zabbix.api_token,
            "zabbix_host_group": client["zabbix_host_group"],
        }]

    return {
        "zabbix_enabled": True,
        "osint_enabled": True,
        "recipients": client.get("recipients", []),
        "sites": fallback_sites,
    }


def process_client(client: dict, zabbix_pool: ZabbixClientPool, options: dict,
                    laravel_cfg=None,
                    laravel_settings: dict[int, dict[str, Any]] | None = None,
                    fallback_zabbix: ZabbixConfig | None = None) -> None:
    name = client["name"]
    settings = resolve_client_settings(client, laravel_settings, fallback_zabbix)
    zabbix_enabled = settings["zabbix_enabled"]
    osint_enabled = settings["osint_enabled"]
    recipients = settings["recipients"]
    sites = settings["sites"]

    logger.info(
        "=== Elaborazione cliente: %s (zabbix=%s su %d sedi, osint=%s) ===",
        name, zabbix_enabled, len(sites), osint_enabled,
    )

    modules_run: list[str] = []
    zabbix_sites: list[dict] = []
    active_problems_count = 0

    if zabbix_enabled and sites:
        modules_run.append("zabbix")

        for site in sites:
            site_name = site.get("name") or name
            url = site.get("zabbix_url")
            token = site.get("zabbix_auth_token")
            host_group = site.get("zabbix_host_group")

            if not (url and token and host_group):
                logger.info("Sede '%s' di %s senza parametri Zabbix completi: salto.", site_name, name)
                continue

            zabbix = zabbix_pool.get(url, token)
            if zabbix is None:
                continue  # Errore già loggato da ZabbixClientPool.

            try:
                hosts = zabbix.get_hosts(host_group)
                host_ids = [h["hostid"] for h in hosts]
                problems = zabbix.get_problems(host_ids or None)
            except (ZabbixAPIError, requests.RequestException) as exc:
                # Copre sia errori applicativi Zabbix (permessi, parametri) sia
                # problemi di rete (Zabbix irraggiungibile, timeout, DNS): in
                # entrambi i casi non deve bloccare le altre sedi/clienti, e
                # questa sede semplicemente non compare nel report (mai testo
                # tecnico d'errore visibile al cliente).
                logger.error("Errore Zabbix per %s / sede '%s': %s", name, site_name, exc)
                continue

            evaluations = build_host_evaluations(hosts, problems)
            active_problems_count += sum(len(h["problems"]) for h in evaluations)

            # Cronologia accensioni/spegnimenti/sospensioni: un problema qui
            # (agente non installato su un host, item eventlog assente) non
            # deve mai far saltare il resto del report - la tabella per
            # questa sede resta semplicemente vuota.
            power_events: list[dict] = []
            try:
                # Copre il mese calendaristico corretto (28-31 giorni a
                # seconda del mese, calcolato da resolve_reporting_period,
                # non un numero fisso di giorni) - a meno che
                # power_events_lookback_days non sia impostato esplicitamente
                # in clients.yaml, riservato a chi non usa lo schema mensile
                # "controllo ogni giorno, invio il 1°" (vedi README).
                if "power_events_lookback_days" in options:
                    lookback_days = options["power_events_lookback_days"]
                    since = int(dt.datetime.now().timestamp()) - (lookback_days * 86400)
                else:
                    period_start = resolve_reporting_period()
                    since = int(dt.datetime.combine(period_start, dt.time.min).timestamp())
                raw_events = zabbix.get_power_events(host_ids, since=since)
                host_names = {h["hostid"]: h.get("name", "-") for h in hosts}
                power_events = format_power_events(raw_events, host_names)
            except (ZabbixAPIError, requests.RequestException) as exc:
                logger.error("Errore lettura registro eventi per %s / sede '%s': %s", name, site_name, exc)

            windows_events: list[dict] = []
            if options.get("windows_event_logs_enabled", True):
                try:
                    if "windows_event_logs_lookback_days" in options:
                        windows_lookback_days = max(1, int(options["windows_event_logs_lookback_days"]))
                        windows_since = int(dt.datetime.now().timestamp()) - (windows_lookback_days * 86400)
                    else:
                        period_start = resolve_reporting_period()
                        windows_since = int(dt.datetime.combine(period_start, dt.time.min).timestamp())

                    raw_windows_events = zabbix.get_windows_event_logs(
                        host_ids,
                        since=windows_since,
                        log_names=options.get("windows_event_log_names", ["System", "Application"]),
                        severity_names=options.get(
                            "windows_event_log_severities",
                            ["Warning", "Error", "Critical"],
                        ),
                        limit=max(1, min(int(options.get("windows_event_log_limit", 200)), 1000)),
                    )
                    host_names = {h["hostid"]: h.get("name", "-") for h in hosts}
                    windows_events = format_windows_event_logs(
                        raw_windows_events,
                        host_names,
                        message_max_length=max(
                            80,
                            min(int(options.get("windows_event_message_max_length", 300)), 2000),
                        ),
                    )
                except (ZabbixAPIError, requests.RequestException, TypeError, ValueError) as exc:
                    logger.error(
                        "Errore lettura log Windows per %s / sede '%s': %s",
                        name,
                        site_name,
                        exc,
                    )

            zabbix_sites.append({
                "name": site_name,
                "host_evaluations": evaluations,
                "power_events": power_events,
                "windows_events": windows_events,
            })
    elif zabbix_enabled and not sites:
        logger.info("Modulo Zabbix attivo per %s ma nessuna sede ha un gruppo host configurato: salto.", name)
    else:
        logger.info("Modulo Zabbix non attivo per %s: salto.", name)

    warning_days = options.get("ssl_expiry_warning_days", 30)
    dnsbl_zones = options.get("dnsbl_zones", [])

    ssl_checks = []
    dns_checks = []
    ip_checks = []

    if osint_enabled:
        modules_run.append("osint")
        ssl_checks = [
            check_ssl_certificate(domain, warning_days=warning_days)
            for domain in client.get("domains", [])
        ]
        dns_checks = [check_dns_records(domain) for domain in client.get("domains", [])]
        ip_checks = [
            check_public_ip(ip, dnsbl_zones=dnsbl_zones)
            for ip in client.get("public_ips", [])
        ]
    else:
        logger.info("Modulo OSINT non attivo per %s: salto.", name)

    if not modules_run:
        logger.warning("Nessun modulo attivo per %s: nessun report generato.", name)
        return

    generated_at = dt.datetime.now()

    if not (laravel_cfg and laravel_cfg.enabled and client.get("laravel_client_id")):
        logger.warning(
            "Cliente %s non mappato su Laravel (o integrazione disattivata): dati non caricati.",
            name,
        )
        return

    findings = {
        "client_name": name,
        "osint_enabled": osint_enabled,
        "zabbix_sites": zabbix_sites,
        "ssl_checks": [asdict(c) for c in ssl_checks],
        "dns_checks": [asdict(c) for c in dns_checks],
        "ip_checks": [asdict(c) for c in ip_checks],
    }

    push_report_to_laravel(
        api_url=laravel_cfg.api_url,
        api_token=laravel_cfg.api_token,
        laravel_client_id=client["laravel_client_id"],
        generated_at_iso=generated_at.isoformat(),
        modules_run=modules_run,
        active_problems_count=active_problems_count,
        ssl_warning_count=sum(1 for c in ssl_checks if c.ok and c.warning),
        ssl_error_count=sum(1 for c in ssl_checks if not c.ok),
        spf_missing=any(not d.spf_record for d in dns_checks) if dns_checks else False,
        dmarc_missing=any(not d.dmarc_record for d in dns_checks) if dns_checks else False,
        dnsbl_listed_count=sum(len(i.listed_in) for i in ip_checks),
        findings=findings,
    )
    logger.info(
        "Report di %s caricato sul gestionale come bozza: va rivisto e approvato lì prima dell'invio.",
        name,
    )


def run(config: AppConfig, only_client: str | None, dry_run: bool) -> int:
    clients = config.clients
    if only_client:
        clients = [c for c in clients if c.get("name") == only_client]
        if not clients:
            logger.error("Cliente '%s' non trovato in config", only_client)
            return 1

    if dry_run:
        logger.info("Dry-run: %d clienti configurati, nessuna chiamata effettuata.", len(clients))
        for c in clients:
            logger.info(" - %s (gruppo Zabbix locale: %s, domini: %s)",
                        c.get("name"), c.get("zabbix_host_group"), c.get("domains"))
        return 0

    # Fonte di verità per "cosa ogni cliente ha attivo" E "dove sono le sue
    # sedi": chiesta una sola volta all'inizio del run, non ad ogni cliente.
    laravel_settings: dict[int, dict] | None = None
    if config.laravel.enabled:
        laravel_settings = fetch_client_settings(config.laravel.api_url, config.laravel.api_token)
        if laravel_settings is not None:
            logger.info("Parametri per-cliente ricevuti dal gestionale per %d clienti.", len(laravel_settings))

    # Un client Zabbix per (url, token), non più uno globale: sedi/clienti
    # diversi possono avere server Zabbix diversi (vedi ZabbixClientPool).
    zabbix_pool = ZabbixClientPool()

    exit_code = 0
    for client in clients:
        try:
            process_client(client, zabbix_pool, config.options,
                            config.laravel, laravel_settings, config.zabbix)
        except Exception:
            logger.exception("Errore imprevisto durante l'elaborazione del cliente %s", client.get("name"))
            exit_code = 1

    zabbix_pool.logout_all()

    return exit_code


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Audit IT centralizzato: Zabbix API + OSINT")
    parser.add_argument("--config", default=None, help="Percorso a clients.yaml")
    parser.add_argument("--only-client", default=None, help="Elabora solo il cliente con questo nome esatto")
    parser.add_argument("--dry-run", action="store_true", help="Verifica solo la configurazione, nessuna chiamata di rete")
    args = parser.parse_args(argv)

    try:
        config = load_config(args.config)
    except RuntimeError as exc:
        logger.error(str(exc))
        return 1

    return run(config, args.only_client, dry_run=args.dry_run)


if __name__ == "__main__":
    sys.exit(main())
