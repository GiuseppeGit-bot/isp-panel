[CmdletBinding()]
param(
    [string]$TaskName = "Wifire ADMonitor Agent"
)

$ErrorActionPreference = "Stop"
if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw "Eseguire PowerShell come amministratore."
}

Stop-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false -ErrorAction SilentlyContinue
foreach ($name in @("AGENT_API_URL", "AGENT_API_TOKEN", "AGENT_POLL_INTERVAL_SECONDS")) {
    [Environment]::SetEnvironmentVariable($name, $null, "Machine")
}
$installDir = Join-Path $env:ProgramFiles "WifireAgent"
if (Test-Path $installDir) {
    Remove-Item -LiteralPath $installDir -Recurse -Force
}
Write-Host "Agente rimosso: $TaskName"
