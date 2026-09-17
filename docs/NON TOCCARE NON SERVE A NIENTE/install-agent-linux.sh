#!/bin/bash
set -e

# Installazione agente Wifire per Linux
# Richiede privilegi root (sudo)

if [ "$EUID" -ne 0 ]; then
    echo "ERROR: Questo script richiede privilegi root (sudo)"
    exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Argomenti
API_URL="${1:-}"
API_TOKEN="${2:-}"
MACHINE_ID="${3:-}"
POLL_INTERVAL="${4:-300}"

if [ -z "$API_URL" ] || [ -z "$API_TOKEN" ]; then
    echo "Usage: sudo $0 <API_URL> <API_TOKEN> [MACHINE_ID] [POLL_INTERVAL]"
    echo ""
    echo "Example:"
    echo "  sudo $0 'https://gestionale.local/api' 'token-macchina' 'PC-SALES-01' 300"
    exit 1
fi

MACHINE_ID="${MACHINE_ID:-$(hostname)}"

echo "=== Wifire Agent Installation (Linux) ==="
echo "API URL: $API_URL"
echo "Machine ID: $MACHINE_ID"
echo "Poll Interval: ${POLL_INTERVAL}s"
echo ""

# Verifica EXE
if [ ! -f "$SCRIPT_DIR/dist/WifireAgent" ]; then
    echo "ERROR: dist/WifireAgent not found. Run build-agent-linux.sh first."
    exit 1
fi
if [ ! -f "$SCRIPT_DIR/dist/WifireAgent.sha256" ]; then
    echo "ERROR: dist/WifireAgent.sha256 not found. Refusing an unverified binary."
    exit 1
fi
(cd "$SCRIPT_DIR/dist" && sha256sum -c WifireAgent.sha256)

# Crea utente e gruppo
if ! id "wifire-agent" &>/dev/null; then
    echo "Creating wifire-agent user..."
    useradd -r -s /bin/false -d /var/lib/wifire-agent -m wifire-agent
fi

# Crea directory
echo "Setting up directories..."
mkdir -p /opt/wifire-agent
mkdir -p /var/lib/wifire-agent
mkdir -p /etc/wifire-agent

# Installa EXE
cp "$SCRIPT_DIR/dist/WifireAgent" /opt/wifire-agent/
chmod 755 /opt/wifire-agent/WifireAgent
chown -R wifire-agent:wifire-agent /opt/wifire-agent
chown -R wifire-agent:wifire-agent /var/lib/wifire-agent

# Crea file di configurazione
cat > /etc/wifire-agent/agent.conf <<EOF
# Configurazione Wifire Agent
AGENT_API_URL=$API_URL
AGENT_API_TOKEN=$API_TOKEN
AGENT_MACHINE_ID=$MACHINE_ID
AGENT_POLL_INTERVAL_SECONDS=$POLL_INTERVAL
EOF
chmod 600 /etc/wifire-agent/agent.conf
chown wifire-agent:wifire-agent /etc/wifire-agent/agent.conf

# Installa systemd service
echo "Installing systemd service..."
cp "$SCRIPT_DIR/wifire-agent.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable wifire-agent.service

# Avvia il servizio
echo "Starting service..."
systemctl start wifire-agent.service

# Verifica stato
sleep 2
if systemctl is-active --quiet wifire-agent.service; then
    echo ""
    echo "✓ Agent installed and started successfully"
    echo ""
    echo "Status: systemctl status wifire-agent"
    echo "Logs:   journalctl -u wifire-agent -f"
else
    echo ""
    echo "ERROR: Service failed to start. Check logs:"
    journalctl -u wifire-agent -n 20
    exit 1
fi
