param(
    [string]$MachineId = "",
    [string]$ClientId = "",
    [string]$OutputPath = "",
    [int]$PwdExpiryDays = 14,
    # Zero = dal primo giorno del mese corrente ad ora (comportamento di
    # sempre). Se il tecnico sceglie un periodo specifico con "manda ora i
    # dati" (Machine::requestFullCheck($from, $to)), arrivano PeriodFrom/
    # PeriodTo invece e hanno la precedenza su questo.
    [int]$ActivityHoursBack = 0,
    [string]$PeriodFrom = "",
    [string]$PeriodTo = ""
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"
$WarningPreference = "SilentlyContinue"
$bundlePath = Split-Path -Parent $PSCommandPath
$modulePath = Join-Path $bundlePath "ADMonitorPro.psm1"
if (-not (Test-Path $modulePath)) { throw "Modulo ADMonitorPro non trovato: $modulePath" }

Import-Module $modulePath -Force -WarningAction SilentlyContinue
$activityCollectorPath = Join-Path $bundlePath "windows_activity.ps1"
if (-not (Test-Path $activityCollectorPath)) { throw "Raccoglitore attivita Windows non trovato: $activityCollectorPath" }
. $activityCollectorPath
$stamp = Get-Date -Format "yyyyMMdd_HHmmss"
$stateRoot = $env:ProgramData
if (-not $stateRoot) { $stateRoot = Join-Path $env:TEMP "WifireAgent" }
$reportRoot = Join-Path $stateRoot "WifireAgent\reports\$stamp"
$dataPath = Join-Path $reportRoot "data"
Ensure-Dir $dataPath

$all = Get-AllAdComputers -Max 5000
$allStatus = Get-ComputersOnlineStatus -Computers $all
Save-JsonFile (Join-Path $dataPath "computers_all.json") $allStatus | Out-Null
$passwordExpiry = Get-PasswordExpiryReport -Days $PwdExpiryDays
$disk = Get-LocalDiskUsage
$activityStart = (Get-Date -Day 1).Date
if ($ActivityHoursBack -gt 0) { $activityStart = (Get-Date).AddHours(-$ActivityHoursBack) }
$activityEnd = Get-Date
if ($PeriodFrom -and $PeriodTo) {
    $activityStart = [datetime]::Parse($PeriodFrom).Date
    # Fine giornata del giorno "a", non mezzanotte: altrimenti l'ultimo
    # giorno scelto risulterebbe escluso dall'intervallo.
    $activityEnd = [datetime]::Parse($PeriodTo).Date.AddDays(1).AddSeconds(-1)
}
$activity = Get-WifireWindowsActivity -StartTime $activityStart -EndTime $activityEnd
$periodFromLabel = ""
$periodToLabel = ""
if ($PeriodFrom -and $PeriodTo) {
    $periodFromLabel = $activityStart.ToString("yyyy-MM-dd")
    $periodToLabel = $activityEnd.ToString("yyyy-MM-dd")
}
$updatesAvailable = Get-WindowsUpdatesAvailable
$updatesInstalled = Get-WindowsUpdatesInstalled -Last 30
# CPU/RAM/disco di OGNI PC del dominio raccolti direttamente da noi via
# WMI/CIM (non da Zabbix): quando l'agente Zabbix non e' configurato
# correttamente su un PC (caso reale riscontrato: tutti i PC di un
# cliente risultavano "non disponibili" su Zabbix) questi restano gli
# unici dati reali disponibili per quel PC nel report. Solo per i PC
# online, per non far durare il giro ore su un dominio con centinaia di
# macchine spente.
$remoteMetrics = Get-RemoteComputersMetrics -Computers $allStatus
Save-JsonFile (Join-Path $dataPath "password_expiry.json") $passwordExpiry | Out-Null
Save-JsonFile (Join-Path $dataPath "disk.json") $disk | Out-Null
Save-JsonFile (Join-Path $dataPath "windows_activity.json") $activity | Out-Null
Save-JsonFile (Join-Path $dataPath "wu_available.json") $updatesAvailable | Out-Null
Save-JsonFile (Join-Path $dataPath "wu_installed.json") $updatesInstalled | Out-Null
Save-JsonFile (Join-Path $dataPath "remote_metrics.json") $remoteMetrics | Out-Null
Save-JsonFile (Join-Path $dataPath "zabbix.json") ([pscustomobject]@{ Hosts=@(); Problems=@(); Error="Zabbix gestito dal backend" }) | Out-Null

# Ogni PC, quando Microsoft Safety Scanner trova una minaccia, copia il suo
# log in questa cartella condivisa (script di avvio via GPO - vedi
# run-safety-scanner.ps1). Li leggiamo qui una volta sola: appena inclusi
# nel payload li spostiamo in "processed", altrimenti lo stesso file
# verrebbe segnalato di nuovo a ogni ciclo per sempre, anche a minaccia
# ormai rimossa da tempo.
function Get-SafetyScannerAlerts {
    $alertsPath = "\\$env:USERDNSDOMAIN\SYSVOL\$env:USERDNSDOMAIN\scripts\safety-scanner-alerts"
    $result = @()
    if (-not (Test-Path $alertsPath)) { return $result }
    $processedPath = Join-Path $alertsPath "processed"
    if (-not (Test-Path $processedPath)) { New-Item -ItemType Directory -Path $processedPath -Force | Out-Null }
    $files = Get-ChildItem -Path $alertsPath -Filter "*.log" -File -ErrorAction SilentlyContinue
    foreach ($file in $files) {
        $hostname = ($file.BaseName -split '-')[0]
        $result += [pscustomobject]@{
            hostname = $hostname
            detected_at = $file.LastWriteTimeUtc.ToString("o")
            log_file = $file.Name
        }
        Move-Item -LiteralPath $file.FullName -Destination (Join-Path $processedPath $file.Name) -Force -ErrorAction SilentlyContinue
    }
    return $result
}
$securityScanAlerts = @(Get-SafetyScannerAlerts)
Save-JsonFile (Join-Path $dataPath "security_scan_alerts.json") $securityScanAlerts | Out-Null

# A differenza degli alert sopra (solo quando trova una minaccia),
# run-safety-scanner.ps1 scrive QUI un file per ogni PC a OGNI esecuzione,
# minaccia trovata o no - così la scheda cliente può mostrare lo stato di
# tutti i PC, non solo di quelli con un problema. Ogni file si sovrascrive
# da solo (nome = hostname), quindi qui leggiamo solo l'ultimo stato noto,
# senza bisogno di spostare/ripulire nulla.
function Get-SafetyScannerStatus {
    $statusPath = "\\$env:USERDNSDOMAIN\SYSVOL\$env:USERDNSDOMAIN\scripts\safety-scanner-status"
    $result = @()
    if (-not (Test-Path $statusPath)) { return $result }
    $files = Get-ChildItem -Path $statusPath -Filter "*.json" -File -ErrorAction SilentlyContinue
    foreach ($file in $files) {
        try {
            $result += (Get-Content -Raw -Path $file.FullName -Encoding UTF8 | ConvertFrom-Json)
        } catch {}
    }
    return $result
}
$securityScanStatus = @(Get-SafetyScannerStatus)
Save-JsonFile (Join-Path $dataPath "security_scan_status.json") $securityScanStatus | Out-Null

# Gli oggetti restituiti da Active Directory possono contenere proprieta ETS,
# tipi AD e valori lazy che ConvertTo-Json non riesce sempre a convertire.
# ADMonitorPro li ha gia normalizzati correttamente nei file JSON sopra:
# rileggere quei file garantisce che il payload finale contenga soltanto tipi
# JSON standard (stringhe, numeri, booleani, array e oggetti semplici).
function Read-NormalizedJsonArray([string]$Path) {
    if (-not (Test-Path $Path)) { return @() }
    $raw = Get-Content -Raw -Path $Path -Encoding UTF8
    if ([string]::IsNullOrWhiteSpace($raw)) { return @() }
    return @($raw | ConvertFrom-Json)
}

$computersNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "computers_all.json"))
$passwordExpiryNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "password_expiry.json"))
$diskNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "disk.json"))
$activityNormalized = Read-NormalizedJsonArray (Join-Path $dataPath "windows_activity.json")
$updatesAvailableNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "wu_available.json"))
$updatesInstalledNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "wu_installed.json"))
$remoteMetricsNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "remote_metrics.json"))
$securityScanAlertsNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "security_scan_alerts.json"))
$securityScanStatusNormalized = @(Read-NormalizedJsonArray (Join-Path $dataPath "security_scan_status.json"))

# I file intermedi servono soltanto a normalizzare gli oggetti PowerShell.
# Il report definitivo nasce nel gestionale: non lasciamo una copia HTML/PDF
# né cartelle di raccolta duplicate sul Domain Controller.
Remove-Item -LiteralPath $reportRoot -Recurse -Force -ErrorAction SilentlyContinue

$payload = [ordered]@{
    machine_id = $MachineId
    client_id = $ClientId
    status = "ok"
    timestamp = (Get-Date).ToUniversalTime().ToString("o")
    hostname = $env:COMPUTERNAME
    platform = "windows"
    module_version = Get-ADMonitorProVersion
    # Zero significa mese corrente; un valore positivo serve solo per una
    # raccolta diagnostica con finestra esplicita. period_from/period_to
    # sono valorizzati solo quando il tecnico ha scelto un intervallo
    # specifico con "manda ora i dati", altrimenti restano vuoti.
    activity_hours_back = $ActivityHoursBack
    period_from = $periodFromLabel
    period_to = $periodToLabel
    data = [ordered]@{
        computers_all = $computersNormalized
        password_expiry = $passwordExpiryNormalized
        disk = $diskNormalized
        user_activity = $activityNormalized
        windows_updates_available = $updatesAvailableNormalized
        windows_updates_installed = $updatesInstalledNormalized
        remote_metrics = $remoteMetricsNormalized
        security_scan_alerts = $securityScanAlertsNormalized
        security_scan_status = $securityScanStatusNormalized
    }
    counts = [ordered]@{
        computers = $computersNormalized.Count
        password_expiry = $passwordExpiryNormalized.Count
        updates_available = $updatesAvailableNormalized.Count
        remote_metrics = $remoteMetricsNormalized.Count
        security_scan_alerts = $securityScanAlertsNormalized.Count
        security_scan_status = $securityScanStatusNormalized.Count
    }
}
# $payload puo' contenere, dentro "data", oggetti che ConvertTo-Json non
# riesce a serializzare (proprieta' ETS/COM non completamente normalizzate
# da qualche funzione di ADMonitorPro): un solo campo del genere fa fallire
# TUTTO il report con un errore generico ("Cannot convert value to type
# System.String"), senza dire quale sezione sia la colpevole. Proviamo prima
# tutto insieme (caso normale, veloce); solo se fallisce isoliamo sezione
# per sezione, cosi' il report parte comunque con le sezioni sane e
# un messaggio preciso al posto di quella rotta.
try {
    $json = $payload | ConvertTo-Json -Depth 12 -Compress
} catch {
    $failure = $_.Exception.Message
    $safeData = [ordered]@{}
    foreach ($key in $payload.data.Keys) {
        try {
            $null = $payload.data[$key] | ConvertTo-Json -Depth 12 -Compress
            $safeData[$key] = $payload.data[$key]
        } catch {
            $safeData[$key] = "SERIALIZATION_ERROR: $($_.Exception.Message)"
        }
    }
    $payload.data = $safeData
    $payload.status = "error"
    $payload["serialization_error"] = $failure
    try {
        $json = $payload | ConvertTo-Json -Depth 12 -Compress
    } catch {
        # Rete di sicurezza finale: anche isolando le sezioni problematiche
        # la nuova serializzazione puo' fallire di nuovo (es. dataset AD
        # davvero enorme). Meglio un JSON minimo ma valido - che Python sa
        # gestire (status "error") - che uno script che termina senza
        # scrivere nulla su stdout, lasciando solo un exit code a spiegare
        # cosa e' successo.
        $payload = [ordered]@{
            machine_id = $MachineId
            client_id = $ClientId
            status = "error"
            timestamp = (Get-Date).ToUniversalTime().ToString("o")
            hostname = $env:COMPUTERNAME
            platform = "windows"
            data = [ordered]@{ zabbix_hosts = @(); zabbix_problems = @() }
            serialization_error = $failure
            serialization_error_retry = $_.Exception.Message
        }
        $json = $payload | ConvertTo-Json -Depth 6 -Compress
    }
}
if (-not [string]::IsNullOrWhiteSpace($OutputPath)) {
    $directory = Split-Path -Path $OutputPath -Parent
    if ($directory) { Ensure-Dir $directory }
    $json | Set-Content -Path $OutputPath -Encoding UTF8
}
Write-Output $json
