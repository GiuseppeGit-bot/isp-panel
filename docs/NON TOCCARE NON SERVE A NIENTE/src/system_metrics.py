#!/usr/bin/env python3
"""
Sistema di raccolta dati cross-platform per agente Wifire.
Su Linux: metriche di sistema Python puro
Su Windows: PowerShell ADMonitorPro (via subprocess)
"""
from __future__ import annotations

import json
import platform
import psutil
import socket
from dataclasses import dataclass
from datetime import datetime, timezone
from typing import Any


@dataclass
class SystemMetrics:
    """Metriche di sistema raccolte su Linux/Windows senza dipendenze."""

    hostname: str
    platform_system: str
    platform_release: str
    cpu_count: int
    cpu_percent: float
    memory_percent: float
    disk_usage: dict[str, Any]
    timestamp: str

    def to_dict(self) -> dict[str, Any]:
        return {
            "hostname": self.hostname,
            "platform": self.platform_system,
            "platform_release": self.platform_release,
            "cpu_count": self.cpu_count,
            "cpu_percent": self.cpu_percent,
            "memory_percent": self.memory_percent,
            "disk_usage": self.disk_usage,
            "timestamp": self.timestamp,
        }


def collect_system_metrics() -> SystemMetrics:
    """Raccoglie metriche di sistema disponibili su qualsiasi piattaforma."""
    disk_usage = {}
    if platform.system() == "Windows":
        for drive in "CDEFGHIJKLMNOPQRSTUVWXYZ":
            try:
                usage = psutil.disk_usage(f"{drive}:/")
                disk_usage[drive] = {
                    "total": usage.total,
                    "used": usage.used,
                    "free": usage.free,
                    "percent": usage.percent,
                }
            except OSError:
                pass
    else:
        try:
            usage = psutil.disk_usage("/")
            disk_usage["/"] = {
                "total": usage.total,
                "used": usage.used,
                "free": usage.free,
                "percent": usage.percent,
            }
        except OSError:
            pass

    return SystemMetrics(
        hostname=socket.gethostname(),
        platform_system=platform.system(),
        platform_release=platform.release(),
        cpu_count=psutil.cpu_count(),
        cpu_percent=psutil.cpu_percent(interval=1),
        memory_percent=psutil.virtual_memory().percent,
        disk_usage=disk_usage,
        timestamp=datetime.now(timezone.utc).isoformat(),
    )


if __name__ == "__main__":
    metrics = collect_system_metrics()
    print(json.dumps(metrics.to_dict(), indent=2))
