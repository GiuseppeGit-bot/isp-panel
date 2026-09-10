#!/bin/bash
set -e

# Disinstallazione agente Wifire per Linux
# Richiede privilegi root (sudo)

if [ "$EUID" -ne 0 ]; then
    echo "ERROR: Questo script richiede privilegi root (sudo)"
    exit 1
fi

echo "=== Wifire Agent Uninstallation (Linux) ==="

# Arresta il servizio
echo "Stopping service..."
systemctl stop wifire-agent.service 2>/dev/null || true
systemctl disable wifire-agent.service 2>/dev/null || true

# Rimuove file di configurazione
echo "Removing configuration..."
rm -f /etc/systemd/system/wifire-agent.service
rm -rf /etc/wifire-agent

# Rimuove directory di installazione
echo "Removing installation..."
rm -rf /opt/wifire-agent
rm -rf /var/lib/wifire-agent

# Rimuove utente
if id "wifire-agent" &>/dev/null; then
    echo "Removing user..."
    userdel -r wifire-agent 2>/dev/null || true
fi

# Ricarica systemd
systemctl daemon-reload

echo "✓ Agent uninstalled successfully"
