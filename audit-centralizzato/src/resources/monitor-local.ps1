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
        LastBootUpTime = $null
        # Fase 2 "Estensione bot per dati hardware/rete" (15/09/2026,
        # richiesto esplicitamente): campi aggiunti, nessuno rinominato/
        # rimosso - un gestionale non ancora aggiornato ignora semplicemente
        # queste chiavi in piu' nel JSON, stesso principio gia' seguito per
        # ogni campo opzionale precedente (vedi commento Compatibilita' sotto).
        NetworkAdapterName = $null; NetworkAdapterMac = $null; NetworkSpeedBps = $null; NetworkSpeedLabel = $null
        CpuModel = $null; CpuPhysicalCores = $null; CpuLogicalProcessors = $null
        CpuMaxClockMhz = $null; CpuCurrentClockMhz = $null
        DiskModel = $null; DiskMediaType = $null; DiskBusType = $null; DiskIsSsd = $null; DiskTypeLabel = $null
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
        if ($os.LastBootUpTime) { $row.LastBootUpTime = $os.LastBootUpTime.ToUniversalTime().ToString("o") }

        # Ognuno dei tre blocchi seguenti (rete/CPU/disco, Fase 2
        # "Estensione bot per dati hardware/rete", 15/09/2026, richiesto
        # esplicitamente) e' avvolto nel proprio try/catch: un singolo dato
        # non leggibile (cmdlet assente, permesso negato, hardware
        # particolare) non deve mai far fallire l'intera raccolta, che
        # resta comunque valida con gli altri campi gia' presenti da prima.
        try { Set-WifireNetworkAdapterMetrics -Row $row } catch { Write-Warning "Raccolta scheda di rete fallita: $($_.Exception.Message)" }
        try { Set-WifireCpuMetrics -Row $row -CpuInstances $cpu } catch { Write-Warning "Raccolta dettaglio CPU fallita: $($_.Exception.Message)" }
        try { Set-WifireDiskTypeMetrics -Row $row } catch { Write-Warning "Raccolta tipo disco fallita: $($_.Exception.Message)" }
    } catch {
        $row.Reachable = $false
        $row.Error = $_.Exception.Message
    }
    return $row
}

function Set-WifireNetworkAdapterMetrics {
    param([Parameter(Mandatory)][pscustomobject]$Row)

    # Scheda fisica, attiva, esclusa quelle virtuali/di servizio - stesso
    # criterio richiesto esplicitamente (15/09/2026): niente Loopback/
    # Bluetooth/TAP/VPN/VirtualBox/VMware/Hyper-V, per non scambiare una
    # scheda virtuale a 10 Gbps per quella fisica realmente in uso.
    $excludePattern = 'Loopback|Bluetooth|TAP|VPN|VirtualBox|VMware|Hyper-V|Virtual'
    $best = $null

    if (Get-Command Get-NetAdapter -ErrorAction SilentlyContinue) {
        $best = Get-NetAdapter -Physical -ErrorAction SilentlyContinue |
            Where-Object { $_.Status -eq 'Up' -and $_.Name -notmatch $excludePattern -and $_.InterfaceDescription -notmatch $excludePattern } |
            Sort-Object -Property LinkSpeed -Descending |
            Select-Object -First 1
        if ($best) {
            $Row.NetworkAdapterName = [string]$best.Name
            $Row.NetworkAdapterMac = [string]$best.MacAddress
            # LinkSpeed e' gia' un UInt64 in bit/secondo nell'oggetto
            # MSFT_NetAdapter restituito da questo cmdlet (il testo "1
            # Gbps" e' solo la sua rappresentazione a schermo di default).
            $Row.NetworkSpeedBps = [int64]$best.LinkSpeed
        }
    }

    # Fallback CIM (Get-NetAdapter richiede il modulo NetAdapter, non
    # sempre presente su Windows piu' datati/Server Core minimale) -
    # Win32_NetworkAdapter.Speed e' anch'esso gia' in bit/secondo.
    if (-not $best) {
        $nic = Get-CimInstance -ClassName Win32_NetworkAdapter -ErrorAction SilentlyContinue |
            Where-Object { $_.NetEnabled -eq $true -and $_.PhysicalAdapter -eq $true -and $_.Name -notmatch $excludePattern } |
            Sort-Object -Property Speed -Descending |
            Select-Object -First 1
        if ($nic) {
            $Row.NetworkAdapterName = [string]$nic.Name
            $Row.NetworkAdapterMac = [string]$nic.MACAddress
            if ($nic.Speed) { $Row.NetworkSpeedBps = [int64]$nic.Speed }
        }
    }

    if ($Row.NetworkSpeedBps) {
        $bps = [double]$Row.NetworkSpeedBps
        $Row.NetworkSpeedLabel = if ($bps -ge 10000000000) { "10 Gbps" }
            elseif ($bps -ge 2500000000) { "2.5 Gbps" }
            elseif ($bps -ge 1000000000) { "1 Gbps" }
            elseif ($bps -ge 100000000) { "100 Mbps" }
            else { "{0} Mbps" -f [math]::Round($bps / 1000000) }
    }
}

function Set-WifireCpuMetrics {
    param([Parameter(Mandatory)][pscustomobject]$Row, [array]$CpuInstances)

    if (-not $CpuInstances -or $CpuInstances.Count -eq 0) { return }

    # Il modello/frequenza vengono dal primo package fisico (praticamente
    # sempre uno solo su una workstation) - core/thread invece sommati su
    # tutti i package, stesso principio gia' usato sopra per CpuCores.
    $first = $CpuInstances[0]
    $Row.CpuModel = if ($first.Name) { ([string]$first.Name).Trim() } else { $null }
    $Row.CpuMaxClockMhz = if ($first.MaxClockSpeed) { [int]$first.MaxClockSpeed } else { $null }
    $Row.CpuCurrentClockMhz = if ($first.CurrentClockSpeed) { [int]$first.CurrentClockSpeed } else { $null }

    $physical = ($CpuInstances | Measure-Object -Property NumberOfCores -Sum).Sum
    $logical = ($CpuInstances | Measure-Object -Property NumberOfLogicalProcessors -Sum).Sum
    if ($physical) { $Row.CpuPhysicalCores = [int]$physical }
    if ($logical) { $Row.CpuLogicalProcessors = [int]$logical }
}

function Set-WifireDiskTypeMetrics {
    param([Parameter(Mandatory)][pscustomobject]$Row)

    # Get-PhysicalDisk (modulo Storage, Windows 8/2012 in poi) e' la fonte
    # piu' affidabile per MediaType (SSD/HDD/Unspecified) - presa sul
    # disco con la lettera di sistema quando possibile, altrimenti il
    # primo disco fisico trovato (workstation con un solo disco, il caso
    # piu' comune - evita di dover risolvere la partizione esatta di C:
    # per un dato "prudente", non critico).
    $disk = $null
    if (Get-Command Get-PhysicalDisk -ErrorAction SilentlyContinue) {
        $disk = Get-PhysicalDisk -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($disk) {
            $Row.DiskModel = if ($disk.FriendlyName) { [string]$disk.FriendlyName } else { $null }
            $Row.DiskMediaType = if ($disk.MediaType) { [string]$disk.MediaType } else { $null }
            $Row.DiskBusType = if ($disk.BusType) { [string]$disk.BusType } else { $null }
        }
    }

    # Fallback: namespace CIM diretto (stesso MSFT_PhysicalDisk, utile
    # quando il cmdlet del modulo Storage non e' importato ma il
    # namespace esiste comunque) prima di arrendersi a Win32_DiskDrive,
    # che su molti sistemi non distingue affatto SSD da HDD.
    if (-not $disk) {
        try {
            $disk = Get-CimInstance -Namespace 'root\Microsoft\Windows\Storage' -ClassName MSFT_PhysicalDisk -ErrorAction Stop | Select-Object -First 1
            if ($disk) {
                $Row.DiskModel = if ($disk.FriendlyName) { [string]$disk.FriendlyName } else { $null }
                $Row.DiskMediaType = if ($disk.MediaType -eq 3) { 'HDD' } elseif ($disk.MediaType -eq 4) { 'SSD' } else { $null }
                $Row.DiskBusType = $null
            }
        } catch {}
    }

    if (-not $disk) {
        $legacyDisk = Get-CimInstance -ClassName Win32_DiskDrive -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($legacyDisk) {
            $Row.DiskModel = if ($legacyDisk.Model) { [string]$legacyDisk.Model } else { $null }
            # Win32_DiskDrive non espone SSD/HDD in modo affidabile su
            # molti sistemi - solo il modello, MAI un tipo indovinato.
        }
    }

    $mediaType = [string]$Row.DiskMediaType
    $model = [string]$Row.DiskModel
    $Row.DiskIsSsd = switch -Regex ($mediaType) {
        'SSD' { $true; break }
        'HDD' { $false; break }
        default { if ($model -match 'NVMe') { $true } else { $null } }
    }
    $Row.DiskTypeLabel = if ($model -match 'NVMe') { 'NVMe' }
        elseif ($mediaType -match 'SSD') { 'SSD' }
        elseif ($mediaType -match 'HDD') { 'HDD' }
        else { 'Sconosciuto' }
    # "Sconosciuto" resta distinguibile da "Dato non disponibile" lato
    # Laravel: qui vuol dire "disco letto, ma il tipo non e' determinabile
    # con certezza da questo hardware", non "nessun dato raccolto".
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
