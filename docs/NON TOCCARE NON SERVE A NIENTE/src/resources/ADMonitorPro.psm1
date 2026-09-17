#requires -Version 5.1
Set-StrictMode -Version Latest

# =============================================================================
# ADMonitorPro.psm1 — v2.2.1 (Premium + compat PS 5.1)  [FIX MONITORING+]
# - Nessuna logica Proxmox inclusa.
# - Sezioni "Hosts" e "Problems" (nessuna scritta "Zabbix" nel report).
# - Stelle 1..5 assegnate agli HOST in base a CPU/Mem/Disk (via API).
# - Problems con "Criticità" (testo).
# =============================================================================
$script:ModuleVersion = "2.2.1"

# ------------------------------- PREMIUM CSS --------------------------------
$script:DefaultCss = @"
    :root {
        --wf-blue: #0052cc;
        --wf-light-blue: #e6efff;
        --bg: #f4f7fa;
        --text: #1e293b;
        --ok: #10b981;
        --warn: #f59e0b;
        --bad: #ef4444;
    }

    body {
        margin: 0; padding: 0; background-color: var(--bg);
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        color: var(--text);
    }

    .container { max-width: 1050px; margin: 0 auto; padding: 30px 15px; }

    /* HEADER CHIARO WI-FIRE */
    .header {
        background: #ffffff; padding: 30px; border-radius: 20px 20px 0 0;
        border-bottom: 3px solid var(--wf-blue);
        box-shadow: 0 4px 6px rgba(0,0,0,0.02);
    }
    .header h1 { margin: 0; font-size: 26px; color: var(--wf-blue); font-weight: 800; }
    .header p { margin: 5px 0 0 0; font-size: 13px; color: #64748b; }

    /* RIEPILOGO BOX ORIZZONTALI */
    .summary-table { width: 100%; border-spacing: 12px 0; margin: -25px 0 25px 0; }
    .stat-box {
        background: #ffffff; padding: 25px 15px; border-radius: 16px;
        text-align: center; width: 25%;
        box-shadow: 0 10px 20px rgba(0,0,0,0.05);
        border: 1px solid #e2e8f0;
    }
    .stat-label { font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 1px; }
    .stat-value { font-size: 34px; font-weight: 800; margin: 5px 0; color: var(--text); }
   
    /* Indicatori di Stato sui Box */
    .border-ok { border-top: 5px solid var(--ok); }
    .border-warn { border-top: 5px solid var(--warn); }
    .border-bad { border-top: 5px solid var(--bad); }

    /* CARD DETTAGLIO */
    .card {
        background: #ffffff; padding: 25px; margin-bottom: 25px;
        border-radius: 20px; box-shadow: 0 4px 6px rgba(0,0,0,0.02);
        border: 1px solid #e2e8f0;
    }
    .card h3 {
        margin: 0 0 20px 0; font-size: 15px; font-weight: 700; color: var(--wf-blue);
        text-transform: uppercase; letter-spacing: 0.5px;
        display: flex; align-items: center;
    }
    .card h3::before {
        content: ''; display: inline-block; width: 4px; height: 16px;
        background: var(--wf-blue); margin-right: 10px; border-radius: 2px;
    }

    /* TABELLE PULITE */
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th {
        background: var(--wf-light-blue); color: var(--wf-blue); text-align: left;
        padding: 12px 15px; font-weight: 700; border-bottom: 2px solid #d0e0ff;
    }
    td { padding: 12px 15px; border-bottom: 1px solid #f1f5f9; }
    tr:hover td { background-color: #fcfdfe; }

    /* RIGHE COLORATE */
    .row-bad { background-color: #fff5f5 !important; color: #c53030 !important; font-weight: 600; }
    .row-bad td { border-left: 4px solid var(--bad); }
    .row-warn { background-color: #fffaf0 !important; }
    .row-warn td { border-left: 4px solid var(--warn); }

    /* PILLS */
    .pill {
        padding: 4px 12px; border-radius: 8px; font-size: 11px; font-weight: 700;
        display: inline-block; text-transform: uppercase;
    }
    .pill-ok { background: #dcfce7; color: #166534; }
    .pill-warn { background: #fef3c7; color: #92400e; }
    .pill-bad { background: #fee2e2; color: #991b1b; }

    .footer { text-align: center; padding: 30px; font-size: 11px; color: #94a3b8; }
"@

# ------------------------------- HELPERS ------------------------------------
function Get-ADMonitorProVersion { [CmdletBinding()] param() $script:ModuleVersion }

function Write-Log {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][ValidateSet("INFO","WARN","ERROR","DEBUG")][string]$Level,
    [Parameter(Mandatory)][string]$Message,
    [string]$LogPath = $null
  )
  $ts = (Get-Date).ToString("HH:mm:ss")
  $line = "[{0}] [{1}] {2}" -f $ts, $Level, $Message
  Write-Host $line
  if ($LogPath) { try { Add-Content -Path $LogPath -Value $line -Encoding UTF8 } catch {} }
}

function Ensure-Dir {
  [CmdletBinding()]
  param([Parameter(Mandatory)][string]$Path)
  if (-not (Test-Path $Path)) { New-Item -ItemType Directory -Force -Path $Path | Out-Null }
}

function Load-JsonFile {
  [CmdletBinding()]
  param([Parameter(Mandatory)][string]$Path)
  if (-not (Test-Path $Path)) { return $null }
  try { return (Get-Content -Raw -Path $Path -Encoding UTF8 | ConvertFrom-Json) } catch { return $null }
}

function Save-JsonFile {
  [CmdletBinding()]
  param([Parameter(Mandatory)][string]$Path,[Parameter(Mandatory)]$Obj)
  try { ($Obj | ConvertTo-Json -Depth 25) | Set-Content -Path $Path -Encoding UTF8; return $true } catch { return $false }
}

function As-Array {
  [CmdletBinding()]
  param($x)
  if ($null -eq $x) { return @() }
  if ($x -is [System.Collections.IEnumerable] -and -not ($x -is [string])) { return @($x) }
  return @($x)
}

function Html-Encode {
  [CmdletBinding()]
  param([string]$s)
  if ($null -eq $s) { return "" }
  [System.Net.WebUtility]::HtmlEncode($s)
}

function ToDateSafe {
  [CmdletBinding()]
  param([string]$s)
  try { [datetime]::Parse($s) } catch { $null }
}

function ToDateText {
  [CmdletBinding()]
  param($x, [string]$fmt="yyyy-MM-dd HH:mm:ss")
  if ($null -eq $x) { return "" }
  if ($x -is [datetime]) { return $x.ToString($fmt) }
  $d = ToDateSafe ([string]$x)
  if ($d) { return $d.ToString($fmt) }
  [string]$x
}

function Format-Bytes {
  [CmdletBinding()]
  param([double]$bytes)
  if ($bytes -lt 1024) { return ("{0:N0} B" -f $bytes) }
  $kb=1024.0; $mb=$kb*1024; $gb=$mb*1024; $tb=$gb*1024
  if ($bytes -ge $tb) { return ("{0:N2} TB" -f ($bytes/$tb)) }
  if ($bytes -ge $gb) { return ("{0:N2} GB" -f ($bytes/$gb)) }
  if ($bytes -ge $mb) { return ("{0:N2} MB" -f ($bytes/$mb)) }
  ("{0:N2} KB" -f ($bytes/$kb))
}

function Test-TcpPort {
  [CmdletBinding()]
  param([Parameter(Mandatory)][string]$Host, [Parameter(Mandatory)][int]$Port, [int]$TimeoutMs = 700)
  try {
    $client = New-Object System.Net.Sockets.TcpClient
    $iar = $client.BeginConnect($Host, $Port, $null, $null)
    $ok = $iar.AsyncWaitHandle.WaitOne($TimeoutMs, $false)
    if (-not $ok) { $client.Close(); return $false }
    $client.EndConnect($iar) | Out-Null
    $client.Close()
    return $true
  } catch { return $false }
}

# ----------------------- AD: ALL COMPUTERS + ONLINE -------------------------
function Get-AllAdComputers {
  [CmdletBinding()]
  param([int]$Max = 5000)

  $out = @()
  try {
    Import-Module ActiveDirectory -ErrorAction Stop | Out-Null
    $comps = Get-ADComputer -Filter 'Enabled -eq $true' `
      -Properties DNSHostName,Name,OperatingSystem,LastLogonDate `
      -ResultSetSize ([math]::Abs($Max))

    foreach ($c in $comps) {
      $hn = if ($c.DNSHostName) { [string]$c.DNSHostName } else { [string]$c.Name }
      if (-not $hn) { continue }
      $out += [pscustomobject]@{
        Host = $hn
        Name = [string]$c.Name
        OS   = [string]$c.OperatingSystem
        LastLogonDate = $c.LastLogonDate
      }
    }
  } catch {}

  ,@($out)
}

function Get-ComputersOnlineStatus {
  [CmdletBinding()]
  param([AllowEmptyCollection()][object[]]$Computers = @())

  $rows = @()
  foreach ($c in $Computers) {
    $hn = [string]$c.Host
    $online = $false
    try { $online = Test-Connection -ComputerName $hn -Count 1 -Quiet -ErrorAction SilentlyContinue } catch { $online = $false }
    $rows += [pscustomobject]@{
      Host = $hn
      Name = [string]$c.Name
      OS   = [string]$c.OS
      LastLogonDate = $c.LastLogonDate
      Online = [bool]$online
    }
  }
  ,@($rows)
}

# ---------------------- PASSWORD EXPIRY (NO 1601) ---------------------------
function Get-PasswordExpiryReport {
  [CmdletBinding()]
  param([int]$Days = 14)

  $out = @()
  try {
    Import-Module ActiveDirectory -ErrorAction Stop | Out-Null
    $now = Get-Date
    $def = Get-ADDefaultDomainPasswordPolicy
    $maxDefault = $def.MaxPasswordAge

    $users = Get-ADUser -Filter 'Enabled -eq $true' -Properties DisplayName,SamAccountName,PasswordNeverExpires,PasswordLastSet
    foreach ($u in $users) {
      if ($u.PasswordNeverExpires) { continue }
      if (-not $u.PasswordLastSet) { continue }

      $policy = $null
      try { $policy = Get-ADUserResultantPasswordPolicy -Identity $u -ErrorAction Stop } catch { $policy = $null }

      $maxAge = $maxDefault
      if ($policy -and $policy.MaxPasswordAge) { $maxAge = $policy.MaxPasswordAge }
      if ($null -eq $maxAge -or $maxAge.TotalDays -le 0) { continue }

      $exp = $u.PasswordLastSet + $maxAge
      $daysLeft = [math]::Floor(($exp - $now).TotalDays)

      if ($exp -le $now.AddDays([math]::Abs($Days))) {
        $out += [pscustomobject]@{
          SamAccountName = [string]$u.SamAccountName
          DisplayName    = [string]$u.DisplayName
          PasswordLastSet= $u.PasswordLastSet
          Expiry         = $exp
          DaysLeft       = $daysLeft
        }
      }
    }
  } catch {}

  ,@($out | Sort-Object DaysLeft, SamAccountName)
}

# ----------------------- DC DISK + WINDOWS UPDATES --------------------------
function Get-LocalDiskUsage {
  [CmdletBinding()] param()
  $rows = @()
  try {
    $drives = Get-CimInstance -ClassName Win32_LogicalDisk -Filter "DriveType=3"
    foreach ($d in $drives) {
      $size=[double]$d.Size; $free=[double]$d.FreeSpace; $used=$size-$free
      $pct=0; if ($size -gt 0) { $pct=[math]::Round(($used/$size)*100,2) }
      $rows += [pscustomobject]@{
        Drive=$d.DeviceID; Label=$d.VolumeName; SizeBytes=$size; FreeBytes=$free; UsedBytes=$used; UsedPct=$pct
      }
    }
  } catch {}
  ,@($rows)
}

# --------------- METRICHE REMOTE (CPU/RAM/DISCO) PER OGNI PC ----------------
# Zabbix richiede un agente installato e configurato correttamente su ogni PC
# per avere CPU/RAM/disco (vedi ZabbixApiService lato gestionale) - quando
# non lo e' (agente non installato, Hostname non coincide, firewall) quei
# dati restano vuoti per l'intero parco macchine anche se Active Directory
# li conosce tutti. Qui l'agente stesso raccoglie CPU/RAM/disco via WMI/CIM
# direttamente da ogni PC online del dominio, con le credenziali con cui gira
# lui stesso (di solito account di dominio con accesso amministrativo, dato
# che gia' interroga Active Directory) - non serve alcun agente terzo
# installato sui PC, solo che WinRM sia raggiungibile (porta 5985, spesso
# gia' abilitato via GPO nei domini aziendali). Un PC irraggiungibile via
# WinRM (spento, WinRM disabilitato, offline) restituisce solo Reachable=
# $false ed Error valorizzato: non blocca la raccolta degli altri.
function Get-RemoteComputersMetrics {
  [CmdletBinding()]
  param(
    [AllowEmptyCollection()][object[]]$Computers = @(),
    [int]$TimeoutSec = 5
  )

  $rows = @()
  foreach ($c in $Computers) {
    if (-not $c.Online) { continue }
    $target = [string]$c.Host
    $name = [string]$c.Name
    if (-not $target) { $target = $name }

    $row = [pscustomobject]@{
      Host = $target; Name = $name; Reachable = $false; OS = $null; IPAddress = $null
      CpuCores = $null; CpuUsedPercent = $null; ProcessCount = $null; LoggedOnUser = $null
      RamTotalBytes = $null; RamFreeBytes = $null; RamUsedPercent = $null
      DiskTotalBytes = $null; DiskFreeBytes = $null; DiskFreePercent = $null
      LastUpdateId = $null; LastUpdateInstalledOn = $null
      LastBootUpTime = $null
      FirstUnlockToday = $null; LastUnlockToday = $null; UnlockCountToday = $null
      Error = $null
    }

    $session = $null
    try {
      $session = New-CimSession -ComputerName $target -OperationTimeoutSec $TimeoutSec -ErrorAction Stop

      $os = Get-CimInstance -CimSession $session -ClassName Win32_OperatingSystem -ErrorAction Stop
      $cpu = @(Get-CimInstance -CimSession $session -ClassName Win32_Processor -ErrorAction SilentlyContinue)
      $disk = Get-CimInstance -CimSession $session -ClassName Win32_LogicalDisk -Filter "DeviceID='C:'" -ErrorAction SilentlyContinue
      $computerSystem = Get-CimInstance -CimSession $session -ClassName Win32_ComputerSystem -ErrorAction SilentlyContinue
      $processCount = (Get-CimInstance -CimSession $session -ClassName Win32_Process -ErrorAction SilentlyContinue | Measure-Object).Count
      $ip = $null
      try {
        $nic = Get-CimInstance -CimSession $session -ClassName Win32_NetworkAdapterConfiguration -Filter "IPEnabled='True'" -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($nic -and $nic.IPAddress) { $ip = [string]$nic.IPAddress[0] }
      } catch {}

      # Ultimo aggiornamento Windows installato SU QUESTO PC (non solo su
      # quello dove gira l'agente, a differenza di Get-WindowsUpdatesInstalled
      # più sopra in questo file, che vede solo la macchina locale) - via CIM,
      # stessa sessione già aperta per CPU/RAM/disco, nessuna chiamata in più.
      # Solo la DATA: Windows non espone in modo affidabile l'ora esatta di
      # installazione di una patch via WMI, meglio niente che un orario finto.
      $lastUpdateId = $null; $lastUpdateInstalledOn = $null
      try {
        $lastHotfix = Get-CimInstance -CimSession $session -ClassName Win32_QuickFixEngineering -ErrorAction SilentlyContinue |
          Where-Object { $_.InstalledOn } | Sort-Object InstalledOn -Descending | Select-Object -First 1
        if ($lastHotfix) {
          $lastUpdateId = [string]$lastHotfix.HotFixID
          $lastUpdateInstalledOn = if ($lastHotfix.InstalledOn -is [datetime]) { $lastHotfix.InstalledOn.ToString("yyyy-MM-dd") } else { [string]$lastHotfix.InstalledOn }
        }
      } catch {}

      $totalRam = [double]$os.TotalVisibleMemorySize * 1024
      $freeRam = [double]$os.FreePhysicalMemory * 1024
      $usedRamPercent = $null
      if ($totalRam -gt 0) { $usedRamPercent = [math]::Round((($totalRam - $freeRam) / $totalRam) * 100, 1) }

      # [math]::Round($null,1) restituisce 0, non $null: se LoadPercentage
      # non e' popolato su un PC (capita, e' un contatore WMI non sempre
      # disponibile) si otterrebbe silenziosamente "0% di CPU usata" invece
      # di N/D - lo stesso errore gia' corretto lato Zabbix per lo stesso
      # motivo. Va controllato $null PRIMA di arrotondare.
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

      $row.Reachable = $true
      $row.OS = [string]$os.Caption
      $row.IPAddress = $ip
      $row.CpuCores = $cpuCores
      $row.CpuUsedPercent = $cpuUsedPercent
      $row.ProcessCount = $processCount
      # UserName arriva come "DOMINIO\utente" - solo la parte utente serve
      # per abbinarlo alle password in scadenza raccolte da AD (SamAccountName).
      if ($computerSystem -and $computerSystem.UserName) {
        $row.LoggedOnUser = [string]$computerSystem.UserName -replace '^.*\\', ''
      }
      $row.RamTotalBytes = $totalRam
      $row.RamFreeBytes = $freeRam
      $row.RamUsedPercent = $usedRamPercent
      $row.DiskTotalBytes = $diskTotal
      $row.DiskFreeBytes = $diskFree
      $row.DiskFreePercent = $diskFreePercent
      $row.LastUpdateId = $lastUpdateId
      $row.LastUpdateInstalledOn = $lastUpdateInstalledOn
      # Da Win32_OperatingSystem, già interrogato sopra - nessuna chiamata
      # in più.
      if ($os.LastBootUpTime) { $row.LastBootUpTime = $os.LastBootUpTime.ToString("o") }

      # Sblocco schermo (evento 4801) DI QUESTO PC, non del Domain
      # Controller - verificato con dati reali: il registro del DC vede
      # solo autenticazioni di rete brevi e ripetute (LogonType 3/4), MAI
      # un vero accesso interattivo, quindi inutile per capire quando
      # qualcuno è stato davvero seduto qui. Lo sblocco schermo invece è
      # un segnale diretto di presenza, registrato in locale su ogni PC.
      # Solo la giornata della scansione (non un mese intero): leggero,
      # niente OutOfMemoryException, e la scansione pesante ormai gira
      # raramente (una volta al mese/su richiesta), non serve altro.
      try {
        $sinceToday = (Get-Date).Date
        $unlocks = Get-WinEvent -ComputerName $target -FilterHashtable @{ LogName = "Security"; Id = 4801; StartTime = $sinceToday } -MaxEvents 200 -ErrorAction Stop |
          Sort-Object TimeCreated
        if ($unlocks) {
          $row.FirstUnlockToday = $unlocks[0].TimeCreated.ToString("o")
          $row.LastUnlockToday = $unlocks[-1].TimeCreated.ToString("o")
          $row.UnlockCountToday = $unlocks.Count
        }
      } catch {}
    } catch {
      $row.Error = $_.Exception.Message
    } finally {
      if ($session) { Remove-CimSession -CimSession $session -ErrorAction SilentlyContinue }
    }

    $rows += $row
  }

  ,@($rows)
}

function Get-WindowsUpdatesAvailable {
  [CmdletBinding()] param()
  try {
    $session = New-Object -ComObject Microsoft.Update.Session
    $searcher = $session.CreateUpdateSearcher()
    $res = $searcher.Search("IsInstalled=0 and Type='Software'")
    return [pscustomobject]@{ Totale = [int]$res.Updates.Count }
  } catch {
    return [pscustomobject]@{ Totale = 0 }
  }
}

function Get-WindowsUpdatesInstalled {
  [CmdletBinding()] param([int]$Last = 30)
  $items = @()
  try {
    $hf = Get-HotFix | Sort-Object InstalledOn -Descending | Select-Object -First ([math]::Abs($Last))
    foreach ($h in $hf) {
      $installed = ""
      try {
        if ($h.InstalledOn -is [datetime]) { $installed = $h.InstalledOn.ToString("yyyy-MM-dd") }
        else { $installed = [string]$h.InstalledOn }
      } catch { $installed = [string]$h.InstalledOn }
      $items += [pscustomobject]@{ HotFixID=$h.HotFixID; Descrizione=$h.Description; Installato=$installed }
    }
  } catch {}
  ,@($items)
}

# ------------------------ USER ACTIVITY (FIX SORT) --------------------------
function Get-UserActivitySummary24h {
  [CmdletBinding()] param([int]$HoursBack = 24)

  $since = (Get-Date).AddHours(-[math]::Abs($HoursBack))
  $now = Get-Date
  $starts = @{}
  $acc = @{}

  function Is-IgnoredUser([string]$u){
    if (-not $u) { return $true }
    $lu = $u.ToLowerInvariant()
    if ($lu -match '^(dwm-|umfd-)') { return $true }
    if ($lu -match '^(system|local service|network service)$') { return $true }
    if ($lu -match '\\administrator$' -or $lu -eq 'administrator') { return $true }
    return $false
  }

  try {
    # Bug reale (OutOfMemoryException su un Domain Controller vero): senza
    # un tetto, un log di sicurezza con giorni/settimane di eventi 4624
    # (login - ne genera uno per OGNI autenticazione di rete, non solo gli
    # accessi interattivi: centinaia di migliaia in poco tempo) mandava lo
    # script fuori memoria. -MaxEvents mette un limite duro, a prescindere
    # da quanto è larga la finestra richiesta.
    $ev = Get-WinEvent -FilterHashtable @{ LogName="Security"; Id=4624,4634; StartTime=$since } -MaxEvents 20000 -ErrorAction Stop |
      Sort-Object TimeCreated

    foreach ($e in $ev) {
      # [xml]$e.ToXml() (prima usato qui) costruisce e fa il parsing di un
      # intero documento XML per OGNI evento - il vero costo che causava
      # l'OutOfMemoryException, non solo il numero di eventi. Le proprietà
      # posizionali (stesso schema Microsoft per 4624/4634 da Windows
      # Vista/2008 in poi) evitano del tutto il parsing XML.
      if ($e.Id -eq 4624) {
        $user = $e.Properties[5].Value; $domain = $e.Properties[6].Value; $logonId = $e.Properties[7].Value
      } else {
        $user = $e.Properties[1].Value; $domain = $e.Properties[2].Value; $logonId = $e.Properties[3].Value
      }
      if (-not $user) { continue }
      $u = if ($domain) { "$domain\$user" } else { $user }
      if (Is-IgnoredUser $u) { continue }

      $t = $e.TimeCreated
      if ($e.Id -eq 4624) {
        if ($logonId) { $starts[$logonId] = [pscustomobject]@{ User=$u; Start=$t } }
        if (-not $acc.ContainsKey($u)) { $acc[$u] = [pscustomobject]@{ User=$u; Seconds=0; Sessions=0; LastSeen=$t } }
        elseif ($t -gt $acc[$u].LastSeen) { $acc[$u].LastSeen = $t }
      } elseif ($e.Id -eq 4634) {
        if ($logonId -and $starts.ContainsKey($logonId)) {
          $st = $starts[$logonId]
          $dur = ($t - $st.Start).TotalSeconds; if ($dur -lt 0) { $dur = 0 }
          if (-not $acc.ContainsKey($st.User)) { $acc[$st.User] = [pscustomobject]@{ User=$st.User; Seconds=0; Sessions=0; LastSeen=$t } }
          $acc[$st.User].Seconds += [int]$dur
          $acc[$st.User].Sessions += 1
          if ($t -gt $acc[$st.User].LastSeen) { $acc[$st.User].LastSeen = $t }
          $null = $starts.Remove($logonId)
        }
      }
    }

    foreach ($k in @($starts.Keys)) {
      $st = $starts[$k]
      if (-not $acc.ContainsKey($st.User)) { $acc[$st.User] = [pscustomobject]@{ User=$st.User; Seconds=0; Sessions=0; LastSeen=$now } }
      $dur = ($now - $st.Start).TotalSeconds; if ($dur -lt 0) { $dur = 0 }
      $acc[$st.User].Seconds += [int]$dur
      if ($now -gt $acc[$st.User].LastSeen) { $acc[$st.User].LastSeen = $now }
    }
  } catch {}

  $rows = @()
  foreach ($u in $acc.Keys) {
    $sec=[int]$acc[$u].Seconds
    $rows += [pscustomobject]@{
      Utente=$acc[$u].User
      Minuti=[int][math]::Round($sec/60.0,0)
      Sessioni=[int]$acc[$u].Sessions
      UltimaAttivita=$acc[$u].LastSeen
    }
  }

  @(
    $rows | Sort-Object -Property `
      @{Expression='Minuti';Descending=$true}, `
      @{Expression='Utente';Descending=$false}
  )
}

# ----------------------------- MONITORING API --------------------------------
function Test-ZabbixApi {
  [CmdletBinding()]
  param([Parameter(Mandatory)][object]$Config)

  $url = [string]$Config.url
  if (-not $url) { return [pscustomobject]@{ Ok=$false; Version=""; Error="URL mancante" } }

  $timeout = 10
  try { if ($Config.PSObject.Properties.Name -contains "timeout" -and $Config.timeout) { $timeout = [int]$Config.timeout } } catch { $timeout = 10 }

  $sslVerify = $true
  try { if ($Config.PSObject.Properties.Name -contains "ssl_verify") { $sslVerify = [bool]$Config.ssl_verify } } catch { $sslVerify = $true }

  $oldCb = [System.Net.ServicePointManager]::ServerCertificateValidationCallback
  if (-not $sslVerify) { [System.Net.ServicePointManager]::ServerCertificateValidationCallback = { $true } }

  try {
    $body = @{ jsonrpc="2.0"; method="apiinfo.version"; params=@{}; id=1 } | ConvertTo-Json -Depth 5
    $r = Invoke-RestMethod -Method Post -Uri $url -ContentType "application/json" -Body $body -TimeoutSec $timeout
    if ($r.PSObject.Properties.Name -contains "error" -and $r.error) {
      return [pscustomobject]@{ Ok=$false; Version=""; Error=([string]$r.error.data) }
    }
    return [pscustomobject]@{ Ok=$true; Version=[string]$r.result; Error="" }
  } catch {
    return [pscustomobject]@{ Ok=$false; Version=""; Error=$_.Exception.Message }
  } finally {
    if (-not $sslVerify) { [System.Net.ServicePointManager]::ServerCertificateValidationCallback = $oldCb }
  }
}

function Invoke-ZabbixJsonRpc {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][string]$Url,
    [Parameter(Mandatory)][hashtable]$Headers,
    [Parameter(Mandatory)][hashtable]$Payload,
    [int]$TimeoutSec = 10
  )
  $body = ($Payload | ConvertTo-Json -Depth 12)
  Invoke-RestMethod -Method Post -Uri $Url -Headers $Headers -Body $body -TimeoutSec $TimeoutSec
}

function Get-ZabbixSummary {
  [CmdletBinding()]
  param([Parameter(Mandatory)][object]$Config)

  $result = [pscustomobject]@{ Hosts=@(); Problems=@(); Error="" }

  $url   = [string]$Config.url
  $token = [string]$Config.token
  if (-not $url -or -not $token) { $result.Error="Config incompleta (url/token)"; return $result }

  $timeout = 10
  try { if ($Config.PSObject.Properties.Name -contains "timeout" -and $Config.timeout) { $timeout = [int]$Config.timeout } } catch { $timeout=10 }

  $sslVerify = $true
  try { if ($Config.PSObject.Properties.Name -contains "ssl_verify") { $sslVerify = [bool]$Config.ssl_verify } } catch { $sslVerify=$true }

  $oldCb = [System.Net.ServicePointManager]::ServerCertificateValidationCallback
  if (-not $sslVerify) { [System.Net.ServicePointManager]::ServerCertificateValidationCallback = { $true } }

  function ToDouble($x){
    try { return [double]([string]$x -replace ',','.') } catch { return $null }
  }
  function Clamp([double]$v,[double]$min,[double]$max){
    if ($v -lt $min) { return $min }
    if ($v -gt $max) { return $max }
    return $v
  }
  function Stars-FromMetrics([double]$cpu,[double]$memUsed,[double]$diskUsed){
    $vals = @()
    if ($null -ne $cpu)     { $vals += (Clamp $cpu 0 100) }
    if ($null -ne $memUsed) { $vals += (Clamp $memUsed 0 100) }
    if ($null -ne $diskUsed){ $vals += (Clamp $diskUsed 0 100) }
    if ($vals.Count -eq 0) { return 1 }
    $avg = ($vals | Measure-Object -Average).Average
    if ($avg -le 40) { return 5 }
    if ($avg -le 55) { return 4 }
    if ($avg -le 70) { return 3 }
    if ($avg -le 85) { return 2 }
    return 1
  }
  function Pick-Item($items, [string[]]$priorityContains){
    $items = @($items)
    if ($items.Count -eq 0) { return $null }
    foreach ($p in $priorityContains) {
      $x = @($items | Where-Object { $_.key_ -like "*$p*" } | Select-Object -First 1)
      if ($x) { return $x }
    }
    return ($items | Select-Object -First 1)
  }

  try {
    $headers = @{ "Content-Type"="application/json"; "Authorization"="Bearer $token" }

    $hostsReq = @{
      jsonrpc="2.0"; method="host.get";
      params=@{ output=@("hostid","host","name","status"); };
      id=2
    }
    $hostsResp = Invoke-ZabbixJsonRpc -Url $url -Headers $headers -Payload $hostsReq -TimeoutSec $timeout
    if ($hostsResp.PSObject.Properties.Name -contains "error" -and $hostsResp.error) {
      throw ("host.get: " + [string]$hostsResp.error.data)
    }
    $hosts = @($hostsResp.result)

    $problemsReq = @{
      jsonrpc="2.0"; method="problem.get";
      params=@{
        output=@("eventid","name","severity","clock");
        sortfield="eventid";
        sortorder="DESC";
        recent=$true;
      };
      id=3
    }
    $problemsResp = Invoke-ZabbixJsonRpc -Url $url -Headers $headers -Payload $problemsReq -TimeoutSec $timeout
    if ($problemsResp.PSObject.Properties.Name -contains "error" -and $problemsResp.error) {
      throw ("problem.get: " + [string]$problemsResp.error.data)
    }
    $result.Problems = @($problemsResp.result)

    $hostIds = @($hosts | ForEach-Object { $_.hostid } | Where-Object { $_ })
    $cpuItems  = @()
    $memItems  = @()
    $diskItems = @()

    if ($hostIds.Count -gt 0) {
      $cpuReq = @{
        jsonrpc="2.0"; method="item.get";
        params=@{
          hostids=$hostIds;
          output=@("hostid","key_","lastvalue","name");
          search=@{ key_="system.cpu.util" };
          sortfield="name";
          searchByAny=$true;
        };
        id=10
      }
      $cpuResp = Invoke-ZabbixJsonRpc -Url $url -Headers $headers -Payload $cpuReq -TimeoutSec $timeout
      if (-not ($cpuResp.PSObject.Properties.Name -contains "error")) { $cpuItems = @($cpuResp.result) }

      $memReq = @{
        jsonrpc="2.0"; method="item.get";
        params=@{
          hostids=$hostIds;
          output=@("hostid","key_","lastvalue","name");
          search=@{ key_="vm.memory" };
          sortfield="name";
          searchByAny=$true;
        };
        id=11
      }
      $memResp = Invoke-ZabbixJsonRpc -Url $url -Headers $headers -Payload $memReq -TimeoutSec $timeout
      if (-not ($memResp.PSObject.Properties.Name -contains "error")) { $memItems = @($memResp.result) }

      $diskReq = @{
        jsonrpc="2.0"; method="item.get";
        params=@{
          hostids=$hostIds;
          output=@("hostid","key_","lastvalue","name");
          search=@{ key_="vfs.fs.size" };
          sortfield="name";
          searchByAny=$true;
        };
        id=12
      }
      $diskResp = Invoke-ZabbixJsonRpc -Url $url -Headers $headers -Payload $diskReq -TimeoutSec $timeout
      if (-not ($diskResp.PSObject.Properties.Name -contains "error")) { $diskItems = @($diskResp.result) }
    }

    $cpuByHost  = @{}
    $memByHost  = @{}
    $diskByHost = @{}

    foreach ($it in $cpuItems)  { if (-not $cpuByHost.ContainsKey($it.hostid))  { $cpuByHost[$it.hostid]=@()  }; $cpuByHost[$it.hostid]  += $it }
    foreach ($it in $memItems)  { if (-not $memByHost.ContainsKey($it.hostid))  { $memByHost[$it.hostid]=@()  }; $memByHost[$it.hostid]  += $it }
    foreach ($it in $diskItems) { if (-not $diskByHost.ContainsKey($it.hostid)) { $diskByHost[$it.hostid]=@() }; $diskByHost[$it.hostid] += $it }

    $outHosts = @()

    foreach ($h in $hosts) {
      $hid = [string]$h.hostid

      $cpu = $null
      $mem = $null
      $dsk = $null

      $cpuItem = $null
      if ($cpuByHost.ContainsKey($hid)) {
        $cpuItem = Pick-Item $cpuByHost[$hid] @("system.cpu.util", "system.cpu.util[,user]", "system.cpu.util[,system]")
      }
      if ($cpuItem) { $cpu = ToDouble $cpuItem.lastvalue }

      $memItem = $null
      if ($memByHost.ContainsKey($hid)) {
        $memItem = Pick-Item $memByHost[$hid] @("pused", "util", "used", "pavailable")
      }
      if ($memItem) {
        $memVal = ToDouble $memItem.lastvalue
        if ($memItem.key_ -like "*pavailable*") {
          if ($null -ne $memVal) { $mem = (100.0 - (Clamp $memVal 0 100)) }
        } else {
          $mem = $memVal
        }
      }

      $diskItem = $null
      if ($diskByHost.ContainsKey($hid)) {
        $diskItem = Pick-Item $diskByHost[$hid] @("pused", "[/]", "C:", "c:")
      }
      if ($diskItem) { $dsk = ToDouble $diskItem.lastvalue }

      $stars = Stars-FromMetrics $cpu $mem $dsk

      $statusText = "ENABLED"
      try { if ([int]$h.status -ne 0) { $statusText = "DISABLED" } } catch { $statusText = [string]$h.status }

      $outHosts += [pscustomobject]@{
        hostid      = $hid
        host        = [string]$h.host
        name        = [string]$h.name
        status      = [string]$h.status
        statusText  = $statusText
        cpuPct      = $cpu
        memUsedPct  = $mem
        diskUsedPct = $dsk
        stars       = [int]$stars
      }
    }

    $result.Hosts = @($outHosts)
    return $result

  } catch {
    $result.Error = $_.Exception.Message
    return $result
  } finally {
    if (-not $sslVerify) { [System.Net.ServicePointManager]::ServerCertificateValidationCallback = $oldCb }
  }
}

# ------------------------------ HTML/PDF ------------------------------------
function Convert-HtmlToPdf {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][string]$HtmlPath,
    [Parameter(Mandatory)][string]$PdfPath,
    [string]$WkhtmlPath = $null,
    [string]$LogPath = $null
  )
  if (-not (Test-Path $HtmlPath)) { return $false }

  if (-not $WkhtmlPath) {
    $base = Split-Path -Parent $HtmlPath
    $cand = @((Join-Path $base "bin\wkhtmltopdf\wkhtmltopdf.exe"), "C:\ADMonitorPro\bin\wkhtmltopdf\wkhtmltopdf.exe")
    foreach ($c in $cand) { if (Test-Path $c) { $WkhtmlPath = $c; break } }
  }
  if (-not $WkhtmlPath -or -not (Test-Path $WkhtmlPath)) {
    Write-Log -Level WARN -Message "PDF: wkhtmltopdf non trovato. Genero SOLO HTML." -LogPath $LogPath
    return $false
  }

  try {
    $args = @("--quiet","--enable-local-file-access","--page-size","A4",
      "--margin-top","10","--margin-right","10","--margin-bottom","10","--margin-left","10",
      $HtmlPath,$PdfPath)
    Start-Process -FilePath $WkhtmlPath -ArgumentList $args -NoNewWindow -PassThru -Wait | Out-Null
    return (Test-Path $PdfPath)
  } catch {
    Write-Log -Level WARN -Message ("PDF: errore wkhtmltopdf: {0}" -f $_.Exception.Message) -LogPath $LogPath
    return $false
  }
}



function New-ReportHtmlMailPlusModern {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][string]$DatiFolder,
    [Parameter(Mandatory)][string]$OutHtmlPath,
    [string]$Title = "Wi-Fire AD Management Report",
    [string]$Tenant = $env:USERDNSDOMAIN,
    [int]$PwdExpiryDays = 14
  )

  # --- LOGICA DATI (Intoccata) ---
  $computers   = As-Array (Load-JsonFile (Join-Path $DatiFolder "computers_all.json"))
  $pwdExp      = As-Array (Load-JsonFile (Join-Path $DatiFolder "password_expiry.json"))
  $disk        = As-Array (Load-JsonFile (Join-Path $DatiFolder "disk.json"))
  $wuAvail     = Load-JsonFile (Join-Path $DatiFolder "wu_available.json")
  $wuInst      = As-Array (Load-JsonFile (Join-Path $DatiFolder "wu_installed.json"))
  $act         = As-Array (Load-JsonFile (Join-Path $DatiFolder "activity_users_24h.json"))
  $mon         = Load-JsonFile (Join-Path $DatiFolder "zabbix.json")

  $now = Get-Date
  $hostName = $env:COMPUTERNAME

  # Helper Interni
  function Stars-Text([int]$stars){ $f = [math]::Max(0, [math]::Min(5, $stars)); return ("★" * $f) + ("☆" * (5-$f)) }
  function Criticita-FromSeverity([int]$sev){ switch ($sev) { 0{"Info"} 1{"Bassa"} 2{"Media"} 3{"Alta"} 4{"Critica"} 5{"Disastro"} default{"N/D"} } }
  function Get-RowValue($row, [string]$colName){ try { $p = $row.PSObject.Properties[$colName]; if ($p) { return $p.Value } } catch {}; return $null }

  function MakeTable($rows, $cols, $rowClassScript = $null) {
    $rows = As-Array $rows
    $th = ($cols | ForEach-Object { "<th>$_</th>" }) -join ""
    $tb = ""
    foreach ($r in $rows) {
      $cls = ""; if ($rowClassScript) { try { $cls = & $rowClassScript $r } catch {} }
      $td = ""; foreach ($c in $cols) {
        $v = Get-RowValue $r ([string]$c); if ($v -is [datetime]) { $v = $v.ToString("yyyy-MM-dd HH:mm") }
        if ($null -eq $v) { $v = "" }; $td += "<td>$v</td>"
      }
      $tb += "<tr class='$cls'>$td</tr>"
    }
    "<table><thead><tr>$th</tr></thead><tbody>$tb</tbody></table>"
  }

  # CALCOLI KPI E ASSEGNAZIONE CLASSI BOX
  $pwdCount = @($pwdExp).Count
  $wuTot = 0; if ($wuAvail -and ($wuAvail.PSObject.Properties.Name -contains "Totale")) { $wuTot = [int]$wuAvail.Totale }
  $mHosts = @(); $mProblems = @(); $mErr = ""
  if ($mon) { try { $mHosts = As-Array $mon.Hosts; $mProblems = As-Array $mon.Problems; $mErr = [string]$mon.Error } catch {} }
  $mHostCount = @($mHosts).Count
  $mProbCount = @($mProblems).Count

  # Correzione logica variabili classi per i box
  $clsBoxPwd = if($pwdCount -gt 0){ "border-warn" } else { "border-ok" }
  $clsBoxWu  = if($wuTot -gt 0){ "border-warn" } else { "border-ok" }
  $clsBoxPrb = if($mProbCount -gt 0){ if($mProblems | Where-Object {$_.severity -ge 4}){ "border-bad" } else { "border-warn" } } else { "border-ok" }

  # --- GENERAZIONE TABELLE (Sintassi corretta $()) ---
  $pwdTable = MakeTable $(foreach ($x in $pwdExp) { [pscustomobject]@{ Utente=$x.SamAccountName; Nome=$x.DisplayName; Scadenza=(ToDateText $x.Expiry "yyyy-MM-dd"); Giorni=$x.DaysLeft } }) @("Utente","Nome","Scadenza","Giorni") { param($r) if($r.Giorni -le 3){"row-bad"} elseif($r.Giorni -le 7){"row-warn"} }
  $diskTable = MakeTable $(foreach ($d in $disk) { [pscustomobject]@{ Disco=$d.Drive; Label=$d.Label; Libero=(Format-Bytes $d.FreeBytes); Uso=("{0:N2}%" -f $d.UsedPct) } }) @("Disco","Label","Libero","Uso") { param($r) if([double]($r.Uso -replace '%','') -ge 90){"row-bad"} }
  $actTable = MakeTable $(@($act | Select-Object -First 20 | ForEach-Object { [pscustomobject]@{ Utente=$_.Utente; Minuti=$_.Minuti; Sessioni=$_.Sessioni; Ultima=(ToDateText $_.UltimaAttivita "HH:mm") } })) @("Utente","Minuti","Sessioni","Ultima")
 
  $hRows = foreach ($h in ($mHosts | Sort-Object stars -Descending | Select-Object -First 50)) {
    $starsN = 1; try { $starsN = [int]$h.stars } catch {}; $pCls = if($starsN -le 2){"bad"} elseif($starsN -eq 3){"warn"} else {"ok"}
    [pscustomobject]@{ Stato="<span class='pill pill-$pCls'>$starsN stelle</span>"; Host=$h.host; Nome=$h.name; CPU=("$($h.cpuPct)%"); RAM=("$($h.memUsedPct)%"); _stars=$starsN }
  }
  $hostsTable = MakeTable $hRows @("Stato","Host","Nome","CPU","RAM") { param($r) if($r._stars -le 2){"row-bad"} }

  $pRows = foreach ($p in ($mProblems | Select-Object -First 50)) {
    $sev = 0; try { $sev = [int]$p.severity } catch {}; $pCls = if($sev -ge 4){"bad"} elseif($sev -ge 3){"warn"} else {"ok"}
    [pscustomobject]@{ Severita="<span class='pill pill-$pCls'>$(Criticita-FromSeverity $sev)</span>"; Ora=([DateTimeOffset]::FromUnixTimeSeconds([int64]$p.clock).LocalDateTime).ToString("HH:mm"); Problema=$p.name; _sev=$sev }
  }
  $probTable = MakeTable $pRows @("Severita","Ora","Problema") { param($r) if($r._sev -ge 4){"row-bad"} }

  # --- HTML OUTPUT ---
  $html = @"
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"/><style>$script:DefaultCss</style></head>
<body>
    <div class="container">
        <div class="header">
            <h1>$Title</h1>
            <p>Tenant: <b>$Tenant</b> • Source: <b>$hostName</b> • v$script:ModuleVersion • $($now.ToString("dd/MM/yyyy HH:mm"))</p>
        </div>

        <table class="summary-table">
            <tr>
                <td class="stat-box $clsBoxPwd">
                    <div class="stat-label">Password</div>
                    <div class="stat-value">$pwdCount</div>
                    <div style="font-size:10px; color:#94a3b8">Scadenze imminenti</div>
                </td>
                <td class="stat-box $clsBoxWu">
                    <div class="stat-label">Aggiornamenti</div>
                    <div class="stat-value">$wuTot</div>
                    <div style="font-size:10px; color:#94a3b8">Pendenti su DC</div>
                </td>
                <td class="stat-box border-ok">
                    <div class="stat-label">Infrastruttura</div>
                    <div class="stat-value">$mHostCount</div>
                    <div style="font-size:10px; color:#94a3b8">Host monitorati</div>
                </td>
                <td class="stat-box $clsBoxPrb">
                    <div class="stat-label">Problemi</div>
                    <div class="stat-value">$mProbCount</div>
                    <div style="font-size:10px; color:#94a3b8">Alert attivi ora</div>
                </td>
            </tr>
        </table>

        <div class="card">
            <h3>🚨 Incidenti e Segnalazioni</h3>
            $probTable
        </div>

        <div class="card">
            <h3>🖥️ Monitoraggio Salute Host</h3>
            $hostsTable
        </div>

        <div class="card">
            <h3>💽 Risorse e Dischi (DC)</h3>
            $diskTable
        </div>

        <div class="card">
            <h3>🔐 Log Sicurezza Password</h3>
            $pwdTable
        </div>

        <div class="card">
            <h3>👥 Analisi Traffico Utenti (24h)</h3>
            $actTable
        </div>

        <div class="footer">
            <b>Wi-Fire Premium Management Suite</b><br>
            Generato automaticamente dal sistema di monitoraggio il $($now.ToString("dd-MM-yyyy"))
        </div>
    </div>
</body>
</html>
"@

  $html | Set-Content -Path $OutHtmlPath -Encoding UTF8
  return $true
}

function New-ReportHtmlTecnicoPlusModern {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][string]$DatiFolder,
    [Parameter(Mandatory)][string]$OutHtmlPath,
    [string]$Title = "ADMonitorPro – Report Tecnico",
    [string]$Tenant = $env:USERDNSDOMAIN,
    [int]$PwdExpiryDays = 14,
    [int]$ActivityHoursBack = 24
  )

  $computers = As-Array (Load-JsonFile (Join-Path $DatiFolder "computers_all.json"))
  $pwdExp    = As-Array (Load-JsonFile (Join-Path $DatiFolder "password_expiry.json"))
  $disk      = As-Array (Load-JsonFile (Join-Path $DatiFolder "disk.json"))
  $wuAvail   = Load-JsonFile (Join-Path $DatiFolder "wu_available.json")
  $wuInst    = As-Array (Load-JsonFile (Join-Path $DatiFolder "wu_installed.json"))
  $act       = As-Array (Load-JsonFile (Join-Path $DatiFolder "activity_users_24h.json"))
  $mon       = Load-JsonFile (Join-Path $DatiFolder "zabbix.json")
  $meta      = Load-JsonFile (Join-Path $DatiFolder "meta.json")

  $now = Get-Date
  $hostName = $env:COMPUTERNAME

  function Criticita-FromSeverity([int]$sev){
    switch ($sev) { 0{"Info"} 1{"Bassa"} 2{"Media"} 3{"Alta"} 4{"Critica"} 5{"Disastro"} default{"N/D"} }
  }
  function Get-RowValue($row, [string]$colName){
    try { $p = $row.PSObject.Properties[$colName]; if ($p) { return $p.Value } } catch {}
    return $null
  }

  function MakeTable($rows, $cols, $rowClassScript = $null) {
    $rows = As-Array $rows
    $th = ($cols | ForEach-Object { "<th>$_</th>" }) -join ""
    $tb = ""
    foreach ($r in $rows) {
      $cls = ""; if ($rowClassScript) { try { $cls = & $rowClassScript $r } catch {} }
      $td = ""
      foreach ($c in $cols) {
        $v = Get-RowValue $r ([string]$c)
        if ($v -is [datetime]) { $v = $v.ToString("yyyy-MM-dd HH:mm") }
        if ($null -eq $v) { $v = "" }
        $td += "<td>$v</td>"
      }
      $tb += "<tr class='$cls'>$td</tr>"
    }
    "<table><thead><tr>$th</tr></thead><tbody>$tb</tbody></table>"
  }

  # KPI
  $tot = @($computers).Count
  $on  = (@($computers | Where-Object { $_.Online -eq $true })).Count
  $off = $tot - $on

  $pwdCount = @($pwdExp).Count
  $wuTot = 0
  if ($wuAvail -and ($wuAvail.PSObject.Properties.Name -contains "Totale")) { $wuTot = [int]$wuAvail.Totale }

  $mHosts=@(); $mProblems=@(); $mErr=""
  if ($mon) { try { $mHosts = As-Array $mon.Hosts; $mProblems = As-Array $mon.Problems; $mErr = [string]$mon.Error } catch {} }
  $mHostCount = @($mHosts).Count
  $mProbCount = @($mProblems).Count

  $clsBoxPwd = if($pwdCount -gt 0){ "border-warn" } else { "border-ok" }
  $clsBoxWu  = if($wuTot -gt 0){ "border-warn" } else { "border-ok" }
  $clsBoxPc  = if($off -gt 0){ "border-warn" } else { "border-ok" }
  $clsBoxPrb = if($mProbCount -gt 0){ if($mProblems | Where-Object {$_.severity -ge 4}){ "border-bad" } else { "border-warn" } } else { "border-ok" }

  # Tabelle (TECNICO: più estese)
  $offlineList = @($computers | Where-Object { $_.Online -ne $true } | Sort-Object Host)
  $offlineTable = MakeTable $(
    foreach ($c in $offlineList) {
      [pscustomobject]@{
        Host=$c.Host
        Nome=$c.Name
        OS=$c.OS
        LastLogon=(ToDateText $c.LastLogonDate "yyyy-MM-dd")
      }
    }
  ) @("Host","Nome","OS","LastLogon")

  $onlineTable = MakeTable $(
    foreach ($c in (@($computers | Where-Object { $_.Online -eq $true } | Sort-Object Host))) {
      [pscustomobject]@{
        Host=$c.Host
        Nome=$c.Name
        OS=$c.OS
        LastLogon=(ToDateText $c.LastLogonDate "yyyy-MM-dd")
      }
    }
  ) @("Host","Nome","OS","LastLogon")

  $pwdTable = MakeTable $(
    foreach ($x in $pwdExp) {
      [pscustomobject]@{
        Utente=$x.SamAccountName
        Nome=$x.DisplayName
        PasswordLastSet=(ToDateText $x.PasswordLastSet "yyyy-MM-dd")
        Scadenza=(ToDateText $x.Expiry "yyyy-MM-dd")
        Giorni=$x.DaysLeft
      }
    }
  ) @("Utente","Nome","PasswordLastSet","Scadenza","Giorni") { param($r) if($r.Giorni -le 3){"row-bad"} elseif($r.Giorni -le 7){"row-warn"} }

  $diskTable = MakeTable $(
    foreach ($d in $disk) {
      [pscustomobject]@{
        Disco=$d.Drive
        Label=$d.Label
        Size=(Format-Bytes $d.SizeBytes)
        Free=(Format-Bytes $d.FreeBytes)
        Used=(Format-Bytes $d.UsedBytes)
        UsedPct=("{0:N2}%" -f $d.UsedPct)
      }
    }
  ) @("Disco","Label","Size","Free","Used","UsedPct") { param($r) if([double]($r.UsedPct -replace '%','') -ge 90){"row-bad"} elseif([double]($r.UsedPct -replace '%','') -ge 80){"row-warn"} }

  $wuInstTable = MakeTable $(
    foreach ($h in ($wuInst | Select-Object -First 50)) {
      [pscustomobject]@{ HotFixID=$h.HotFixID; Descrizione=$h.Descrizione; Installato=$h.Installato }
    }
  ) @("HotFixID","Descrizione","Installato")

  $actTable = MakeTable $(
    foreach ($a in ($act | Select-Object -First 50)) {
      [pscustomobject]@{
        Utente=$a.Utente
        Minuti=$a.Minuti
        Sessioni=$a.Sessioni
        Ultima=(ToDateText $a.UltimaAttivita "yyyy-MM-dd HH:mm")
      }
    }
  ) @("Utente","Minuti","Sessioni","Ultima")

  $hostsTable = ""
  if ($mHostCount -gt 0) {
    $hRows = foreach ($h in ($mHosts | Sort-Object stars -Descending)) {
      $starsN = 1; try { $starsN = [int]$h.stars } catch {}
      $pCls = if($starsN -le 2){"bad"} elseif($starsN -eq 3){"warn"} else {"ok"}
      [pscustomobject]@{
        Stato="<span class='pill pill-$pCls'>$starsN stelle</span>"
        Host=$h.host
        Nome=$h.name
        CPU=("$($h.cpuPct)%")
        RAM=("$($h.memUsedPct)%")
        Disk=("$($h.diskUsedPct)%")
        _stars=$starsN
      }
    }
    $hostsTable = MakeTable $hRows @("Stato","Host","Nome","CPU","RAM","Disk") { param($r) if($r._stars -le 2){"row-bad"} elseif($r._stars -eq 3){"row-warn"} }
  } elseif ($mErr) {
    $hostsTable = "<p class='pill pill-warn'>Monitoring non disponibile: $mErr</p>"
  } else {
    $hostsTable = "<p class='pill pill-warn'>Monitoring non disponibile.</p>"
  }

  $probTable = ""
  if ($mProbCount -gt 0) {
    $pRows = foreach ($p in ($mProblems | Select-Object -First 200)) {
      $sev = 0; try { $sev = [int]$p.severity } catch {}
      $pCls = if($sev -ge 4){"bad"} elseif($sev -ge 3){"warn"} else {"ok"}
      $ora = ""
      try { $ora = ([DateTimeOffset]::FromUnixTimeSeconds([int64]$p.clock).LocalDateTime).ToString("yyyy-MM-dd HH:mm") } catch { $ora = "" }
      [pscustomobject]@{
        Severita="<span class='pill pill-$pCls'>$(Criticita-FromSeverity $sev)</span>"
        Ora=$ora
        Problema=$p.name
        _sev=$sev
      }
    }
    $probTable = MakeTable $pRows @("Severita","Ora","Problema") { param($r) if($r._sev -ge 4){"row-bad"} elseif($r._sev -ge 3){"row-warn"} }
  } else {
    $probTable = "<p class='pill pill-ok'>Nessun alert attivo.</p>"
  }

  # INFO RUN
  $runInfo = [pscustomobject]@{
    Host = $meta.Host
    Domain = $meta.Domain
    Started = $meta.Started
    ModuleVer = $meta.ModuleVer
    RunStamp = $meta.RunStamp
    Mode = $meta.Mode
  }
  $runTable = MakeTable @($runInfo) @("Host","Domain","Started","ModuleVer","RunStamp","Mode")

  $html = @"
<!DOCTYPE html>
<html>
<head><meta charset="utf-8"/><style>$script:DefaultCss</style></head>
<body>
  <div class="container">
    <div class="header">
      <h1>$Title</h1>
      <p>Tenant: <b>$Tenant</b> • Source: <b>$hostName</b> • v$script:ModuleVersion • $($now.ToString("dd/MM/yyyy HH:mm"))</p>
    </div>

    <table class="summary-table">
      <tr>
        <td class="stat-box $clsBoxPc">
          <div class="stat-label">Computer AD</div>
          <div class="stat-value">$tot</div>
          <div style="font-size:10px; color:#94a3b8">Online: $on • Offline: $off</div>
        </td>
        <td class="stat-box $clsBoxPwd">
          <div class="stat-label">Password</div>
          <div class="stat-value">$pwdCount</div>
          <div style="font-size:10px; color:#94a3b8">Scadenze entro $PwdExpiryDays gg</div>
        </td>
        <td class="stat-box $clsBoxWu">
          <div class="stat-label">Aggiornamenti</div>
          <div class="stat-value">$wuTot</div>
          <div style="font-size:10px; color:#94a3b8">Pendenti su DC</div>
        </td>
        <td class="stat-box $clsBoxPrb">
          <div class="stat-label">Problemi</div>
          <div class="stat-value">$mProbCount</div>
          <div style="font-size:10px; color:#94a3b8">Alert attivi ora</div>
        </td>
      </tr>
    </table>

    <div class="card">
      <h3>🧾 Dettagli Esecuzione</h3>
      $runTable
    </div>

    <div class="card">
      <h3>🚨 Incidenti e Segnalazioni (monitoraggio)</h3>
      $probTable
    </div>

    <div class="card">
      <h3>🖥️ Salute Host (monitoraggio)</h3>
      $hostsTable
    </div>

    <div class="card">
      <h3>🟢 Computer Online (lista completa)</h3>
      $onlineTable
    </div>

    <div class="card">
      <h3>🟠 Computer Offline (lista completa)</h3>
      $offlineTable
    </div>

    <div class="card">
      <h3>💽 Risorse e Dischi (DC)</h3>
      $diskTable
    </div>

    <div class="card">
      <h3>🔐 Password in Scadenza (dettaglio)</h3>
      $pwdTable
    </div>

    <div class="card">
      <h3>🧩 Attività Utenti (ultime $ActivityHoursBack ore)</h3>
      $actTable
    </div>

    <div class="card">
      <h3>🧰 Hotfix installati (ultimi 50)</h3>
      $wuInstTable
    </div>

    <div class="footer">
      <b>Wi-Fire Premium Management Suite</b><br>
      Generato automaticamente il $($now.ToString("dd-MM-yyyy"))
    </div>
  </div>
</body>
</html>
"@

  $html | Set-Content -Path $OutHtmlPath -Encoding UTF8
  return $true
}

function Send-ReportEmail {
  [CmdletBinding()]
  param(
    [Parameter(Mandatory)][object]$SmtpCfg,

    [Parameter(Mandatory)]$To,          # string o array
    [Parameter()]$Cc = @(),             # string o array

    [Parameter(Mandatory)][string]$Subject,
    [Parameter(Mandatory)][string]$BodyHtml,
    [string]$AttachPath = $null
  )

  try {
    $msg = New-Object System.Net.Mail.MailMessage
    $msg.From = [string]$SmtpCfg.from

    foreach ($t in (As-Array $To)) {
      $s = ([string]$t).Trim()
      if ($s) { $msg.To.Add($s) | Out-Null }
    }
    foreach ($c in (As-Array $Cc)) {
      $s = ([string]$c).Trim()
      if ($s) { $msg.CC.Add($s) | Out-Null }
    }

    if ($msg.To.Count -eq 0) { throw "Nessun destinatario TO valido." }

    $msg.Subject = [string]$Subject
    $msg.IsBodyHtml = $true
    $msg.Body = [string]$BodyHtml

    if ($AttachPath -and (Test-Path $AttachPath)) {
      $msg.Attachments.Add((New-Object System.Net.Mail.Attachment($AttachPath))) | Out-Null
    }

    $client = New-Object System.Net.Mail.SmtpClient([string]$SmtpCfg.host, [int]$SmtpCfg.port)
    $client.EnableSsl = [bool]$SmtpCfg.ssl

    if ($SmtpCfg.user -and $SmtpCfg.password) {
      $client.Credentials = New-Object System.Net.NetworkCredential([string]$SmtpCfg.user, [string]$SmtpCfg.password)
    }

    $client.Send($msg)
    $msg.Dispose()
    return $true
  } catch {
    try { if ($msg) { $msg.Dispose() } } catch {}
    return $false
  }
}


Export-ModuleMember -Function `
  Get-ADMonitorProVersion, `
  Write-Log, Ensure-Dir, Load-JsonFile, Save-JsonFile, As-Array, Html-Encode, ToDateSafe, ToDateText, Format-Bytes, `
  Test-TcpPort, `
  Get-AllAdComputers, Get-ComputersOnlineStatus, `
  Get-PasswordExpiryReport, Get-LocalDiskUsage, Get-RemoteComputersMetrics, `
  Get-WindowsUpdatesAvailable, Get-WindowsUpdatesInstalled, `
  Get-UserActivitySummary24h, `
  Test-ZabbixApi, Get-ZabbixSummary, `
  Convert-HtmlToPdf, New-ReportHtmlMailPlusModern, New-ReportHtmlTecnicoPlusModern, Send-ReportEmail
