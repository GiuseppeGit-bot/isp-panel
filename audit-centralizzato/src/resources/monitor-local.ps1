param(
    [string]$MachineId = "",
    [string]$ClientId = "",
    [string]$OutputPath = "",
    [int]$PwdExpiryDays = 14,
    [int]$ActivityHoursBack = 0,
    [string]$PeriodFrom = "",
    [string]$PeriodTo = "",
    # Ogni quante ore fare la scansione di sicurezza - configurabile per
    # cliente (Customer::security_scan_interval_hours), 24 = comportamento
    # di prima ("una volta al giorno").
    [int]$SecurityScanIntervalHours = 24
)

# Versione "come Zabbix": raccoglie SOLO questa macchina, nessuna
# chiamata di rete verso altri PC (a differenza di monitor.ps1, che
# scansiona tutto Active Directory via WMI/WinRM - il modello che ha
# causato i problemi di connettivita' del 7-8 settembre 2026 con la sede
# De Vivo). Nessun dominio richiesto: funziona anche su un PC standalone.
Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"
$WarningPreference = "SilentlyContinue"
$bundlePath = Split-Path -Parent $PSCommandPath
$activityCollectorPath = Join-Path $bundlePath "windows_activity.ps1"
if (-not (Test-Path $activityCollectorPath)) { throw "Raccoglitore attivita Windows non trovato: $activityCollectorPath" }
. $activityCollectorPath

function Get-WifireLocalMetrics {
    # Stessa forma di riga di Get-RemoteComputersMetrics (ADMonitorPro.psm1)
    # cosi' il codice lato gestionale che gia' consuma "remote_metrics" non
    # cambia - ma letta con chiamate CIM locali (NESSUN -ComputerName/
    # -CimSession), quindi mai in rete.
    $row = [pscustomobject]@{
        Host = $env:COMPUTERNAME; Name = $env:COMPUTERNAME; Reachable = $true; OS = $null; IPAddress = $null
        CpuCores = $null; CpuUsedPercent = $null; ProcessCount = $null; LoggedOnUser = $null
        RamTotalBytes = $null; RamFreeBytes = $null; RamUsedPercent = $null
        DiskTotalBytes = $null; DiskFreeBytes = $null; DiskFreePercent = $null
        Error = $null
    }
    try {
        $os = Get-CimInstance -ClassName Win32_OperatingSystem -ErrorAction Stop
        $cpu = @(Get-CimInstance -ClassName Win32_Processor -ErrorAction SilentlyContinue)
        $disk = Get-CimInstance -ClassName Win32_LogicalDisk -Filter "DeviceID='C:'" -ErrorAction SilentlyContinue
        $computerSystem = Get-CimInstance -ClassName Win32_ComputerSystem -ErrorAction SilentlyContinue
        $processCount = (Get-CimInstance -ClassName Win32_Process -ErrorAction SilentlyContinue | Measure-Object).Count
        $ip = $null
        try {
            $nic = Get-CimInstance -ClassName Win32_NetworkAdapterConfiguration -Filter "IPEnabled='True'" -ErrorAction SilentlyContinue | Select-Object -First 1
            if ($nic -and $nic.IPAddress) { $ip = [string]$nic.IPAddress[0] }
        } catch {}

        $totalRam = [double]$os.TotalVisibleMemorySize * 1024
        $freeRam = [double]$os.FreePhysicalMemory * 1024
        $usedRamPercent = $null
        if ($totalRam -gt 0) { $usedRamPercent = [math]::Round((($totalRam - $freeRam) / $totalRam) * 100, 1) }

        # [math]::Round($null,1) restituisce 0, non $null - va controllato
        # PRIMA di arrotondare (stesso motivo gia' documentato in
        # Get-RemoteComputersMetrics per LoadPercentage non sempre disponibile).
        $cpuUsedPercent = $null
        $cpuCores = $null
        if ($cpu.Count -gt 0) {
            $avgLoad = ($cpu | Measure-Object -Property LoadPercentage -Average).Average
            if ($null -ne $avgLoad) { $cpuUsedPercent = [math]::Round($avgLoad, 1) }
            $coresSum = ($cpu | Measure-Object -Property NumberOfLogicalProcessors -Sum).Sum
            if ($coresSum) { $cpuCores = $coresSum }
        }

        $diskTotal = $null; $diskFree = $null; $diskFreePercent = $null
        if ($disk) {
            $diskTotal = [double]$disk.Size
            $diskFree = [double]$disk.FreeSpace
            if ($diskTotal -gt 0) { $diskFreePercent = [math]::Round(($diskFree / $diskTotal) * 100, 1) }
        }

        $row.OS = [string]$os.Caption
        $row.IPAddress = $ip
        $row.CpuCores = $cpuCores
        $row.CpuUsedPercent = $cpuUsedPercent
        $row.ProcessCount = $processCount
        if ($computerSystem -and $computerSystem.UserName) {
            $row.LoggedOnUser = [string]$computerSystem.UserName -replace '^.*\\', ''
        }
        $row.RamTotalBytes = $totalRam
        $row.RamFreeBytes = $freeRam
        $row.RamUsedPercent = $usedRamPercent
        $row.DiskTotalBytes = $diskTotal
        $row.DiskFreeBytes = $diskFree
        $row.DiskFreePercent = $diskFreePercent
    } catch {
        $row.Reachable = $false
        $row.Error = $_.Exception.Message
    }
    return $row
}

function Get-WifireLocalSecurityScanStatus {
    param([int]$IntervalHours = 24)

    # Integra qui la logica gia' in run-safety-scanner.ps1 (Fase 1 del
    # piano "WiFire Agent unificato"): lancia msert.exe se presente, scrive
    # l'esito nel payload di QUESTO script invece che su un file a parte
    # in SYSVOL - niente piu' dipendenza da un dominio/SYSVOL, l'agente
    # deve poter girare anche su un PC standalone.
    $msertPath = "C:\ProgramData\WifireTools\msert.exe"
    if (-not (Test-Path $msertPath)) { return $null }

    # Marcatore con l'ORARIO esatto dell'ultima esecuzione, non solo la
    # data: IntervalHours e' configurabile per cliente (Customer::
    # security_scan_interval_hours) e puo' essere un valore qualunque
    # (es. 12), non solo "una volta al giorno" come nella versione
    # precedente basata sulla sola data.
    $lastStatusPath = "C:\ProgramData\WifireTools\last-scan-status.json"
    if (Test-Path $lastStatusPath) {
        try {
            $lastStatus = Get-Content $lastStatusPath -Raw | ConvertFrom-Json
            $lastRunAt = [datetime]::Parse($lastStatus.last_run_at).ToUniversalTime()
            if (((Get-Date).ToUniversalTime() - $lastRunAt).TotalHours -lt $IntervalHours) {
                return $lastStatus
            }
        } catch {}
    }

    $proc = Start-Process $msertPath -ArgumentList "/Q" -Wait -PassThru
    $exitCode = $proc.ExitCode
    $result = "threat"
    if ($exitCode -eq 0) { $result = "clean" }

    $status = [pscustomobject]@{
        hostname = $env:COMPUTERNAME
        last_run_at = (Get-Date).ToUniversalTime().ToString("o")
        result = $result
        exit_code = $exitCode
    }
    $status | ConvertTo-Json | Set-Content -Path $lastStatusPath -Encoding UTF8
    return $status
}

$activityStart = (Get-Date -Day 1).Date
if ($ActivityHoursBack -gt 0) { $activityStart = (Get-Date).AddHours(-$ActivityHoursBack) }
$activityEnd = Get-Date
if ($PeriodFrom -and $PeriodTo) {
    $activityStart = [datetime]::Parse($PeriodFrom).Date
    $activityEnd = [datetime]::Parse($PeriodTo).Date.AddDays(1).AddSeconds(-1)
}
$periodFromLabel = ""
$periodToLabel = ""
if ($PeriodFrom -and $PeriodTo) {
    $periodFromLabel = $activityStart.ToString("yyyy-MM-dd")
    $periodToLabel = $activityEnd.ToString("yyyy-MM-dd")
}

# -LogName 'Security': il PROPRIO registro eventi, non 'ForwardedEvents'
# (quello e' per il DC collettore centrale, qui non serve un dominio).
$activity = Get-WifireWindowsActivity -StartTime $activityStart -EndTime $activityEnd -LogName 'Security'
$localMetrics = Get-WifireLocalMetrics
# Solo su dominio ha senso il suffisso DNS - su un PC standalone (senza
# dominio) $env:USERDNSDOMAIN e' vuoto, niente punto finale in quel caso.
$localHostLabel = $env:COMPUTERNAME
if ($env:USERDNSDOMAIN) { $localHostLabel = "$($env:COMPUTERNAME).$($env:USERDNSDOMAIN)" }
$securityScanStatus = Get-WifireLocalSecurityScanStatus -IntervalHours $SecurityScanIntervalHours
$securityScanStatusArray = @()
if ($null -ne $securityScanStatus) { $securityScanStatusArray = @($securityScanStatus) }

$payload = [ordered]@{
    machine_id = $MachineId
    client_id = $ClientId
    status = "ok"
    timestamp = (Get-Date).ToUniversalTime().ToString("o")
    hostname = $env:COMPUTERNAME
    platform = "windows"
    activity_hours_back = $ActivityHoursBack
    period_from = $periodFromLabel
    period_to = $periodToLabel
    data = [ordered]@{
        # Un solo PC (se stesso): stessa forma di monitor.ps1 (che ne ha
        # tanti), cosi' il codice lato gestionale non cambia.
        computers_all = @([pscustomobject]@{
            Count = 1
            value = @([pscustomobject]@{
                OS = $localMetrics.OS
                Host = $localHostLabel
                Name = $env:COMPUTERNAME
                Online = $true
                LastLogonDate = $null
            })
        })
        remote_metrics = @([pscustomobject]@{ Count = 1; value = @($localMetrics) })
        user_activity = $activity
        security_scan_status = $securityScanStatusArray
        security_scan_alerts = @()
        windows_updates_available = @()
        windows_updates_installed = @()
        password_expiry = @()
        zabbix_hosts = @()
        zabbix_problems = @()
    }
    counts = [ordered]@{
        computers = 1
        remote_metrics = 1
        security_scan_status = $securityScanStatusArray.Count
    }
}

$json = $payload | ConvertTo-Json -Depth 12 -Compress
if (-not [string]::IsNullOrWhiteSpace($OutputPath)) {
    $directory = Split-Path -Path $OutputPath -Parent
    if ($directory -and -not (Test-Path $directory)) { New-Item -ItemType Directory -Path $directory -Force | Out-Null }
    $json | Set-Content -Path $OutputPath -Encoding UTF8
}
Write-Output $json
