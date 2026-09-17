#!/bin/bash
set -e

# Build script per Linux
# Costruisce WifireAgent per Linux usando PyInstaller

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

echo "=== Wifire Agent Build Linux ==="

# Verifica Python 3.11+
PYTHON_VER=$(python3 --version | awk '{print $2}' | cut -d. -f1,2)
REQUIRED_VER="3.11"
if [ "$(printf '%s\n' "$REQUIRED_VER" "$PYTHON_VER" | sort -V | head -n1)" != "$REQUIRED_VER" ]; then
    echo "ERROR: Python 3.11+ required, found $PYTHON_VER"
    exit 1
fi

# Verifica venv
if [ ! -d "venv" ]; then
    echo "Creating virtual environment..."
    python3 -m venv venv
fi

source venv/bin/activate

echo "Installing dependencies..."
pip install --upgrade pip setuptools wheel
pip install -r requirements.txt

echo "Installing PyInstaller..."
pip install --upgrade pyinstaller

echo "Building WifireAgent..."
rm -rf dist build *.spec

pyinstaller \
    --noconfirm \
    --clean \
    --onefile \
    --name WifireAgent \
    --paths "./src" \
    --add-data "src/resources:resources" \
    --distpath "./dist" \
    --workpath "./build" \
    --specpath "." \
    "src/agent_runtime.py"

if [ -f "dist/WifireAgent" ]; then
    chmod +x dist/WifireAgent
    (cd dist && sha256sum WifireAgent > WifireAgent.sha256)
    SIZE=$(stat -f%z dist/WifireAgent 2>/dev/null || stat -c%s dist/WifireAgent 2>/dev/null)
    echo ""
    echo "✓ EXE created: dist/WifireAgent ($SIZE bytes)"
    echo "✓ Type: ELF 64-bit executable"
    echo "✓ Checksum: dist/WifireAgent.sha256"
else
    echo "ERROR: Build failed"
    exit 1
fi

deactivate
echo ""
echo "Build complete. Use install-agent-linux.sh to install."
