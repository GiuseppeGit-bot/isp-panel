[CmdletBinding()]
param(
    [string]$Python = ".\venv\Scripts\python.exe",
    [string]$OutputDir = ".\dist",
    [string]$CertificateThumbprint = "",
    [string]$ADMonitorSource = "C:\Users\Giusy\Desktop\ADMonitorPro\ADMonitorPro.psm1"
)

$ErrorActionPreference = "Stop"
$root = $PSScriptRoot
$pythonPath = Join-Path $root $Python
$resolvedOutputDir = Join-Path $root $OutputDir
if (-not (Test-Path $pythonPath)) { throw "Python venv non trovato: $pythonPath" }

& $pythonPath -m pip install --upgrade pyinstaller
if ($LASTEXITCODE -ne 0) { throw "Installazione PyInstaller fallita." }

Remove-Item $resolvedOutputDir -Recurse -Force -ErrorAction SilentlyContinue
$resourceStage = Join-Path $root "build-resources"
Remove-Item $resourceStage -Recurse -Force -ErrorAction SilentlyContinue
New-Item -ItemType Directory -Path $resourceStage -Force | Out-Null
Copy-Item (Join-Path $root "src\resources\*") $resourceStage -Recurse -Force
if (-not (Test-Path -LiteralPath $ADMonitorSource)) { throw "Motore ADMonitorPro non trovato: $ADMonitorSource" }
Copy-Item -LiteralPath $ADMonitorSource -Destination (Join-Path $resourceStage "ADMonitorPro.psm1") -Force

# Microsoft Safety Scanner integrato nell'agente (Fase 2, "WiFire Agent
# unificato" - prima era distribuito a parte via GPO): scaricato fresco ad
# ogni build, MAI committato nel repository - Microsoft lo aggiorna
# spesso (nuove firme virus incorporate nel binario stesso), un file
# vecchio committato diventerebbe obsoleto in fretta e pesa ~35MB.
$msertUrl = "https://go.microsoft.com/fwlink/?LinkId=212732"
$msertDest = Join-Path $resourceStage "msert.exe"
Write-Host "Scarico Microsoft Safety Scanner (fresco ad ogni build)..."
Invoke-WebRequest -Uri $msertUrl -OutFile $msertDest -UseBasicParsing
if (-not (Test-Path $msertDest) -or (Get-Item $msertDest).Length -lt 1MB) {
    throw "Download di msert.exe fallito o file troppo piccolo - controlla la connessione internet."
}
$resourceSpec = "$resourceStage;resources"
& $pythonPath -m PyInstaller --noconfirm --clean --onefile --noconsole --name WifireAgent --paths (Join-Path $root "src") --add-data $resourceSpec --distpath $resolvedOutputDir --workpath (Join-Path $root "build") --specpath $root (Join-Path $root "src\agent_runtime.py")
if ($LASTEXITCODE -ne 0) { throw "Build EXE fallita." }

$builtExe = Join-Path $resolvedOutputDir "WifireAgent.exe"

function Sign-Exe([string]$path) {
    if (-not $CertificateThumbprint) { return }
    $certificate = Get-Item "Cert:\CurrentUser\My\$CertificateThumbprint" -ErrorAction SilentlyContinue
    if (-not $certificate) {
        $certificate = Get-Item "Cert:\LocalMachine\My\$CertificateThumbprint" -ErrorAction SilentlyContinue
    }
    if (-not $certificate) { throw "Certificato di firma non trovato: $CertificateThumbprint" }

    $signature = Set-AuthenticodeSignature -FilePath $path -Certificate $certificate -TimestampServer "http://timestamp.digicert.com"
    if ($signature.Status -ne "Valid") { throw "Firma Authenticode fallita ($path): $($signature.StatusMessage)" }
}

Sign-Exe $builtExe
Write-Host ("Agente creato: {0}" -f $builtExe)

# Un solo eseguibile da distribuire al cliente: l'installer con
# interfaccia grafica (installer_gui.py) con WifireAgent.exe incorporato
# dentro di sé (--add-data) - chi installa mette SOLO
# WifireAgentInstaller.exe sul PC, lo lancia, compila due campi. Nessun
# secondo file, nessuno script PowerShell da lanciare a parte.
$installerDataSpec = "$builtExe;."
& $pythonPath -m PyInstaller --noconfirm --clean --onefile --noconsole --uac-admin --name WifireAgentInstaller --paths (Join-Path $root "src") --add-data $installerDataSpec --distpath $resolvedOutputDir --workpath (Join-Path $root "build") --specpath $root (Join-Path $root "src\installer_gui.py")
if ($LASTEXITCODE -ne 0) { throw "Build dell'installer fallita." }

$builtInstaller = Join-Path $resolvedOutputDir "WifireAgentInstaller.exe"
Sign-Exe $builtInstaller
Write-Host ("Installer creato: {0}" -f $builtInstaller)
Write-Host "Distribuisci al cliente SOLO questo file: nessun altro file/script serve."
Remove-Item -LiteralPath $builtExe -Force
Remove-Item $resourceStage -Recurse -Force -ErrorAction SilentlyContinue
