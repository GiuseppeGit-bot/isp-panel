[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$ApiUrl,
    [Parameter(Mandatory)][string]$ApiToken,
    [string]$ExePath = "$PSScriptRoot\dist\WifireAgent.exe",
    [int]$PollIntervalSeconds = 60,
    [switch]$AllowUnsigned
)

$ErrorActionPreference = "Stop"
if (-not (Test-Path $ExePath)) { throw "EXE non trovato: $ExePath" }
if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw "Eseguire PowerShell come amministratore."
}

$signature = Get-AuthenticodeSignature -FilePath $ExePath
if (-not $AllowUnsigned -and $signature.Status -ne "Valid") {
    throw "Firma dell'eseguibile non valida ($($signature.Status)). Usa -AllowUnsigned soltanto per collaudi interni."
}

[Environment]::SetEnvironmentVariable("AGENT_API_URL", $ApiUrl, "Machine")
[Environment]::SetEnvironmentVariable("AGENT_API_TOKEN", $ApiToken, "Machine")
[Environment]::SetEnvironmentVariable("AGENT_POLL_INTERVAL_SECONDS", [string]$PollIntervalSeconds, "Machine")
# Stesso hostname che l'agente userà per registrarsi (default già
# socket.gethostname() lato Python, qui fissato esplicitamente): stampato
# subito sotto per essere sicuri di associare il token alla macchina giusta
# nella scheda "Agenti" del cliente sul gestionale.
[Environment]::SetEnvironmentVariable("AGENT_HOSTNAME", $env:COMPUTERNAME, "Machine")
Write-Host "Nome di questo PC (hostname): $env:COMPUTERNAME"

$installDir = Join-Path $env:ProgramFiles "WifireAgent"
$installedExe = Join-Path $installDir "WifireAgent.exe"
New-Item -ItemType Directory -Path $installDir -Force | Out-Null
Copy-Item -LiteralPath $ExePath -Destination $installedExe -Force

$taskName = "Wifire ADMonitor Agent"
$action = New-ScheduledTaskAction -Execute $installedExe -Argument "--service"
$trigger = New-ScheduledTaskTrigger -AtStartup
$principal = New-ScheduledTaskPrincipal -UserId "SYSTEM" -LogonType ServiceAccount -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -RestartCount 10 -RestartInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null
Start-ScheduledTask -TaskName $taskName
Write-Host "Agente installato e avviato: $taskName"
Write-Host "Eseguibile: $installedExe"
