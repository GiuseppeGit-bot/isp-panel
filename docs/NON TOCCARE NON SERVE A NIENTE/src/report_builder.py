"""Normalizza i dati Zabbix prima di inviarli al gestionale."""
from __future__ import annotations

import datetime as dt

SEVERITY_LABELS = {
    "0": "non classificato", "1": "informazione", "2": "avviso",
    "3": "medio", "4": "alto", "5": "disastro",
}

# Soglia di severità (scala Zabbix 0-5) sopra la quale un PC è "Critico"
# invece che solo "Da controllare". Qualunque problema attivo, anche di
# severità bassa, porta comunque il PC fuori da "OK".
CRITICAL_SEVERITY_THRESHOLD = 4

MESI_ITALIANI = {
    1: "gennaio", 2: "febbraio", 3: "marzo", 4: "aprile", 5: "maggio", 6: "giugno",
    7: "luglio", 8: "agosto", 9: "settembre", 10: "ottobre", 11: "novembre", 12: "dicembre",
}


def resolve_reporting_period(today: dt.date | None = None) -> dt.date:
    """Il primo giorno del mese CALENDARISTICO che il report deve coprire
    (28/29/30/31 giorni a seconda del mese - nessun numero fisso di giorni
    da configurare a mano).

    Pensato per lo schema "controllo ogni giorno, invio solo il giorno 1
    del mese" (vedi README, sezione Automazione): se oggi è il giorno 1,
    il report deve chiudere/coprire il mese appena finito (quello
    dell'invio email); qualunque altro giorno (le esecuzioni --no-email
    di "accumulo" durante il mese) copre il mese in corso fino ad ora.

    Assume che il giorno di invio nel cron sia effettivamente il 1° del
    mese: se lo si sposta ad un altro giorno, va aggiornata anche questa
    funzione, altrimenti verrebbe scambiato per un'esecuzione di semplice
    accumulo invece che per la chiusura del mese precedente.
    """
    today = today or dt.date.today()
    first_of_this_month = today.replace(day=1)

    if today.day == 1:
        last_day_prev_month = first_of_this_month - dt.timedelta(days=1)
        return last_day_prev_month.replace(day=1)

    return first_of_this_month


# Event ID del registro eventi di Windows (log "System") che identificano
# in modo affidabile accensioni/spegnimenti/sospensioni - origine ufficiale
# Microsoft: "EventLog" per avvio/arresto, "Microsoft-Windows-Kernel-Power"
# per sospensione/ripristino/arresto anomalo. Qualunque altro evento nel log
# System (ce ne sono centinaia di tipi diversi) viene ignorato: qui vogliamo
# solo la cronologia di accensione, non un log tecnico completo.
POWER_EVENT_LABELS = {
    "6005": "Accensione",
    "6006": "Spegnimento (pulito)",
    "6008": "Spegnimento anomalo (mancanza corrente o blocco)",
    "42": "Sospensione",
    "1": "Ripristino da sospensione",
    "41": "Riavvio anomalo (senza spegnimento pulito)",
    "1074": "Spegnimento/riavvio richiesto dall'utente",
}

WINDOWS_EVENT_SEVERITY_LABELS = {
    1: "Informazione",
    2: "Avviso",
    4: "Errore",
    7: "Audit non riuscito",
    8: "Audit riuscito",
    9: "Critico",
    10: "Dettaglio",
}

WINDOWS_EVENT_SEVERITY_STYLES = {
    2: "warning",
    4: "error",
    7: "error",
    9: "critical",
}


def format_zabbix_problems(problems: list[dict]) -> list[dict]:
    formatted = []
    for p in problems:
        hosts = p.get("hosts") or [{}]
        host_name = hosts[0].get("name", "-")
        host_id = hosts[0].get("hostid")
        clock = p.get("clock")
        since = dt.datetime.fromtimestamp(int(clock)).strftime("%Y-%m-%d %H:%M") if clock else "-"
        severity = str(p.get("severity", "0"))
        formatted.append({
            "event_id": p.get("eventid"),
            "host_id": host_id,
            "host_name": host_name,
            "name": p.get("name", "-"),
            "severity": severity,
            "severity_label": SEVERITY_LABELS.get(severity, "sconosciuto"),
            "since": since,
        })
    return formatted


def format_power_events(events: list[dict], host_names: dict[str, str]) -> list[dict]:
    """Filtra la cronologia grezza del registro eventi di Windows (System
    log, raccolta dall'agente Zabbix) tenendo solo accensioni, spegnimenti e
    sospensioni - tutto il resto (centinaia di altri tipi di evento nel log
    System) viene scartato qui, non arriva mai al cliente.
    """
    formatted = []
    for e in events:
        event_id = str(e.get("logeventid", ""))
        label = POWER_EVENT_LABELS.get(event_id)
        if label is None:
            continue

        clock = e.get("clock")
        when = dt.datetime.fromtimestamp(int(clock)).strftime("%Y-%m-%d %H:%M") if clock else "-"
        formatted.append({
            "host_name": host_names.get(e.get("hostid"), "-"),
            "event_id": event_id,
            "event_label": label,
            # "critico" solo per gli spegnimenti anomali: un'accensione o
            # sospensione normale non deve saltare all'occhio come problema.
            "is_anomalous": event_id in ("6008", "41"),
            "when": when,
            "clock": int(clock) if clock else 0,
        })

    formatted.sort(key=lambda ev: ev["clock"], reverse=True)
    return formatted


def format_windows_event_logs(
    events: list[dict],
    host_names: dict[str, str],
    message_max_length: int = 300,
) -> list[dict]:
    """Normalizza gli eventi Windows per il report, limita i messaggi e
    rimuove eventuali duplicati prodotti da item Zabbix sovrapposti.
    """
    formatted = []
    seen = set()

    for event in events:
        try:
            severity = int(event.get("severity", 0))
        except (TypeError, ValueError):
            severity = 0

        timestamp = event.get("timestamp") or event.get("clock")
        when = dt.datetime.fromtimestamp(int(timestamp)).strftime("%Y-%m-%d %H:%M") if timestamp else "-"
        raw_message = " ".join(str(event.get("value", "")).split())
        message = raw_message
        if len(message) > message_max_length:
            message = message[: max(0, message_max_length - 1)].rstrip() + "…"

        deduplication_key = (
            event.get("hostid"),
            event.get("log_name"),
            str(event.get("logeventid", "")),
            str(timestamp or ""),
            event.get("source"),
            raw_message,
        )
        if deduplication_key in seen:
            continue
        seen.add(deduplication_key)

        formatted.append({
            "host_name": host_names.get(event.get("hostid"), "-"),
            "log_name": event.get("log_name", "-"),
            "event_id": str(event.get("logeventid", "-")),
            "severity": severity,
            "severity_label": WINDOWS_EVENT_SEVERITY_LABELS.get(severity, "Non classificato"),
            "severity_style": WINDOWS_EVENT_SEVERITY_STYLES.get(severity, "info"),
            "source": event.get("source") or "-",
            "message": message or "-",
            "when": when,
            "clock": int(timestamp) if timestamp else 0,
        })

    formatted.sort(key=lambda event: event["clock"], reverse=True)
    return formatted


def build_host_evaluations(hosts: list[dict], problems: list[dict]) -> list[dict]:
    """Per ogni PC (host Zabbix) DI UNA SEDE, raggruppa i suoi problemi
    attivi e assegna una valutazione complessiva: OK (nessun problema), Da
    controllare (problemi di severità bassa/media), Critico (almeno un
    problema di severità alta/disastro). Chiamata una volta per ogni sede
    del cliente (gruppo host Zabbix diverso - vedi main.py), non più una
    volta sola per l'intero cliente.
    """
    formatted_problems = format_zabbix_problems(problems)
    problems_by_host: dict[str, list[dict]] = {}
    for p in formatted_problems:
        problems_by_host.setdefault(p["host_id"], []).append(p)

    evaluations = []
    for h in hosts:
        host_id = h.get("hostid")
        host_problems = sorted(
            problems_by_host.get(host_id, []),
            key=lambda p: int(p["severity"]),
            reverse=True,
        )
        worst_severity = int(host_problems[0]["severity"]) if host_problems else None

        if worst_severity is None:
            status, status_label = "ok", "OK"
        elif worst_severity >= CRITICAL_SEVERITY_THRESHOLD:
            status, status_label = "critical", "Critico"
        else:
            status, status_label = "warning", "Da controllare"

        ips = [iface.get("ip") for iface in h.get("interfaces", []) if iface.get("ip")]
        evaluations.append({
            "host_id": host_id,
            "name": h.get("name", "-"),
            "ip_list": ", ".join(ips) if ips else "-",
            "status": status,
            "status_label": status_label,
            "problems": host_problems,
        })

    # I PC con problemi più gravi in cima, così saltano subito all'occhio.
    severity_rank = {"critical": 0, "warning": 1, "ok": 2}
    evaluations.sort(key=lambda e: severity_rank[e["status"]])
    return evaluations
