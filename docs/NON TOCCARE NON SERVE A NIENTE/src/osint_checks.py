"""Controlli OSINT/perimetrali passivi, eseguiti direttamente dalla VM Debian.

Nessuno di questi controlli installa o richiede nulla sui sistemi dei clienti:
- SSL/TLS: connessione TCP/TLS in sola lettura per leggere il certificato esposto.
- DNS/MX/SPF/DKIM/DMARC: query DNS pubbliche standard.
- IP pubblici: reverse DNS + interrogazione di blocklist DNSBL pubbliche.

Nota etica/legale: esegui questi controlli solo su domini/IP di cui il cliente
è proprietario e per cui hai un mandato di monitoraggio (contratto/NDA in essere).
"""
from __future__ import annotations

import datetime as dt
import socket
import ssl
from dataclasses import dataclass, field

import dns.resolver
import dns.reversename


# ---------------------------------------------------------------------------
# SSL/TLS
# ---------------------------------------------------------------------------

@dataclass
class SslCheckResult:
    domain: str
    ok: bool
    issuer: str | None = None
    subject: str | None = None
    not_before: str | None = None
    not_after: str | None = None
    days_to_expiry: int | None = None
    warning: bool = False
    error: str | None = None


def check_ssl_certificate(domain: str, port: int = 443, timeout: int = 10,
                           warning_days: int = 30) -> SslCheckResult:
    """Recupera e valida il certificato TLS esposto da domain:port."""
    ctx = ssl.create_default_context()
    try:
        with socket.create_connection((domain, port), timeout=timeout) as sock:
            with ctx.wrap_socket(sock, server_hostname=domain) as ssock:
                cert = ssock.getpeercert()

        not_after = dt.datetime.strptime(cert["notAfter"], "%b %d %H:%M:%S %Y %Z")
        not_before = dt.datetime.strptime(cert["notBefore"], "%b %d %H:%M:%S %Y %Z")
        days_left = (not_after - dt.datetime.utcnow()).days

        issuer = ", ".join(f"{k}={v}" for tup in cert.get("issuer", []) for k, v in tup)
        subject = ", ".join(f"{k}={v}" for tup in cert.get("subject", []) for k, v in tup)

        return SslCheckResult(
            domain=domain, ok=True, issuer=issuer, subject=subject,
            not_before=not_before.isoformat(), not_after=not_after.isoformat(),
            days_to_expiry=days_left, warning=days_left <= warning_days,
        )
    except (ssl.SSLError, socket.error, socket.timeout, ValueError) as exc:
        return SslCheckResult(domain=domain, ok=False, error=str(exc))


# ---------------------------------------------------------------------------
# DNS / email security records
# ---------------------------------------------------------------------------

@dataclass
class DnsCheckResult:
    domain: str
    a_records: list[str] = field(default_factory=list)
    mx_records: list[str] = field(default_factory=list)
    spf_record: str | None = None
    dmarc_record: str | None = None
    dkim_selectors_found: list[str] = field(default_factory=list)
    errors: list[str] = field(default_factory=list)


DEFAULT_DKIM_SELECTORS = ["default", "selector1", "selector2", "google", "k1", "mail"]


def _resolve(resolver: dns.resolver.Resolver, name: str, rdtype: str):
    try:
        return list(resolver.resolve(name, rdtype))
    except (dns.resolver.NXDOMAIN, dns.resolver.NoAnswer,
            dns.resolver.NoNameservers, dns.exception.Timeout):
        return []


def check_dns_records(domain: str, dkim_selectors: list[str] | None = None,
                       timeout: int = 5) -> DnsCheckResult:
    resolver = dns.resolver.Resolver()
    resolver.timeout = timeout
    resolver.lifetime = timeout
    result = DnsCheckResult(domain=domain)

    try:
        result.a_records = [r.to_text() for r in _resolve(resolver, domain, "A")]
        result.mx_records = sorted(
            f"{r.preference} {r.exchange.to_text()}" for r in _resolve(resolver, domain, "MX")
        )

        txt_records = [r.to_text().strip('"') for r in _resolve(resolver, domain, "TXT")]
        spf = next((t for t in txt_records if t.lower().startswith("v=spf1")), None)
        result.spf_record = spf

        dmarc_txt = _resolve(resolver, f"_dmarc.{domain}", "TXT")
        dmarc = next(
            (r.to_text().strip('"') for r in dmarc_txt if "v=dmarc1" in r.to_text().lower()),
            None,
        )
        result.dmarc_record = dmarc

        for selector in dkim_selectors or DEFAULT_DKIM_SELECTORS:
            recs = _resolve(resolver, f"{selector}._domainkey.{domain}", "TXT")
            if recs:
                result.dkim_selectors_found.append(selector)

    except Exception as exc:  # difensivo: un dominio malformato non deve rompere il report
        result.errors.append(str(exc))

    return result


# ---------------------------------------------------------------------------
# IP pubblici: reverse DNS + DNSBL
# ---------------------------------------------------------------------------

@dataclass
class IpCheckResult:
    ip: str
    reverse_dns: str | None = None
    listed_in: list[str] = field(default_factory=list)
    errors: list[str] = field(default_factory=list)


def check_public_ip(ip: str, dnsbl_zones: list[str] | None = None,
                     timeout: int = 5) -> IpCheckResult:
    resolver = dns.resolver.Resolver()
    resolver.timeout = timeout
    resolver.lifetime = timeout
    result = IpCheckResult(ip=ip)

    try:
        rev_name = dns.reversename.from_address(ip)
        ptr = _resolve(resolver, rev_name.to_text(), "PTR")
        result.reverse_dns = ptr[0].to_text() if ptr else None
    except Exception as exc:
        result.errors.append(f"reverse DNS: {exc}")

    reversed_octets = ".".join(reversed(ip.split(".")))
    for zone in dnsbl_zones or []:
        query = f"{reversed_octets}.{zone}"
        try:
            if _resolve(resolver, query, "A"):
                result.listed_in.append(zone)
        except Exception as exc:
            result.errors.append(f"{zone}: {exc}")

    return result
