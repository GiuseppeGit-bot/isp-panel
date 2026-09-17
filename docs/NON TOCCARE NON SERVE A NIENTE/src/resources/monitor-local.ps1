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

function Get-WifireCpuRawSample {
    # Win32_PerfRawData_PerfOS_Processor (_Total): stesso identico
    # meccanismo usato da tool di monitoraggio "seri" per calcolare l'uso
    # CPU medio su un periodo qualsiasi con una sola query istantanea,
    # invece di dover restare bloccati a campionare in tempo reale.
    # PercentProcessorTime qui e' un contatore "inverso"
    # (PERF_100NSEC_TIMER_INV): nonostante il nome, il valore grezzo
    # accumula tempo di INATTIVITA', non di uso - la formula in
    # Get-WifireCpuPercentFromRawSamples lo trasforma nel vero "% di uso"
    # tra due istanti. Classe WMI di base, disponibile su ogni Windows
    # supportato, nessun modulo aggiuntivo richiesto (a differenza di
    # Get-PhysicalDisk per il tipo di disco).
    try {
        $raw = Get-CimInstance -ClassName Win32_PerfRawData_PerfOS_Processor -Filter "Name='_Total'" -ErrorAction Stop
        if (-not $raw) { return $null }

        return [pscustomobject]@{
            Value = [uint64]$raw.PercentProcessorTime
            Timestamp = [uint64]$raw.Timestamp_Sys100NS
        }
    } catch {
        return $null
    }
}

function Get-WifireCpuPercentFromRawSamples {
    param(
        [Parameter(Mandatory)]$Previous,
        [Parameter(Mandatory)]$Current
    )

    # Formula standard per un contatore PERF_100NSEC_TIMER_INV: il delta
    # del valore grezzo e' tempo INATTIVO accumulato nell'intervallo, non
    # tempo di uso - 1 meno la frazione di tempo inattivo sul tempo totale
    # trascorso da' la vera percentuale di uso CPU sull'INTERO intervallo
    # osservato (minuti/ore/giorni), non solo in un istante campionato a
    # caso al suo interno.
    $deltaValue = [double]$Current.Value - [double]$Previous.Value
    $deltaTime = [double]$Current.Timestamp - [double]$Previous.Timestamp
    if ($deltaTime -le 0) {
        # Timestamp uguale o all'indietro (orologio di sistema cambiato,
        # campione corrotto): nessun intervallo valido su cui calcolare
        # una percentuale, meglio "nessun dato" che un numero inventato.
        return $null
    }

    $idleFraction = $deltaValue / $deltaTime
    $percent = (1 - $idleFraction) * 100
    if ($percent -lt 0) { $percent = 0 }
    if ($percent -gt 100) { $percent = 100 }

    return [math]::Round($percent, 1)
}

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
        # 'delta_since_last_run' (il metodo corretto, vedi sotto),
        # 'sampled' (5 campioni reali, solo se non c'e' ancora un campione
        # precedente valido) o 'instant_fallback' (il vecchio scatto da 1
        # secondo, solo se anche Get-Counter fallisce) - esposto cosi' un
        # valore sospetto e' verificabile invece di doverci credere sulla
        # fiducia.
        CpuMeasurementMethod = $null
        DiskModel = $null; DiskMediaType = $null; DiskBusType = $null; DiskIsSsd = $null; DiskTypeLabel = $null
        # Timeout di ibernazione CONFIGURATO sul PC (richiesto
        # esplicitamente, 16/09/2026: "un modo per capire che quella e'
        # un'ibernazione dettata da noi" - non piu' solo una deduzione
        # statistica sulla regolarita' degli spegnimenti, un dato VERO
        # letto dalla configurazione di alimentazione di Windows). $null
        # se l'ibernazione e' disattivata o non leggibile.
        HibernateTimeoutMinutes = $null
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
        #
        # BUG REALE (15/09/2026, segnalato dall'utente dopo aver visto medie
        # mensili di CPU sospettosamente basse, es. 0,7%, poi confermato
        # ancora troppo basse anche dopo il primo tentativo di fix):
        # Win32_Processor.LoadPercentage e' uno scatto ISTANTANEO di 1
        # secondo - per un PC tipicamente idle, la stragrande maggioranza di
        # questi scatti cattura il processore a riposo. Il primo tentativo
        # (Get-Counter su 5 campioni da 1 secondo) migliorava la precisione
        # del singolo scatto ma NON risolveva il problema di fondo: 5
        # secondi di osservazione reale ogni poche ORE tra un ciclo e
        # l'altro sono comunque una frazione minuscola del periodo che
        # dovrebbero rappresentare (5s su, es., 3 ore = 0,046% del tempo) -
        # statisticamente ancora facile da distorcere verso il basso.
        #
        # Fix vero: Win32_PerfRawData_PerfOS_Processor espone lo stesso
        # contatore grezzo usato dai tool di monitoraggio professionali
        # (Zabbix incluso) per calcolare l'uso CPU medio esatto su un
        # periodo QUALSIASI con una singola lettura istantanea (nessun
        # blocco di 5 secondi) - confrontando il valore di ADESSO con quello
        # salvato all'esecuzione precedente, si ottiene la percentuale
        # d'uso VERA sull'intero intervallo trascorso, non solo su una
        # manciata di secondi campionati a caso dentro quell'intervallo.
        # Fallback in cascata se il delta non e' disponibile (primo avvio
        # dell'agente, o PC riavviato nel frattempo - i contatori grezzi
        # ripartono da zero ad ogni riavvio): prima il campionamento a 5
        # secondi, poi lo scatto istantaneo, mai un'eccezione che blocca
        # l'intera raccolta per questo solo dato.
        $cpuUsedPercent = $null
        $cpuMeasurementMethod = $null
        $cpuCores = $null
        if ($cpu.Count -gt 0) {
            $cpuStatePath = "C:\ProgramData\WifireTools\last-cpu-sample.json"
            $currentSample = Get-WifireCpuRawSample
            $previousSample = $null
            $previousBootUpTime = $null
            if (Test-Path $cpuStatePath) {
                try {
                    $stored = Get-Content $cpuStatePath -Raw | ConvertFrom-Json
                    $previousSample = [pscustomobject]@{ Value = [uint64]$stored.Value; Timestamp = [uint64]$stored.Timestamp }
                    if ($stored.LastBootUpTime) { $previousBootUpTime = [datetime]::Parse($stored.LastBootUpTime) }
                } catch {
                    # Stato corrotto/illeggibile (edit manuale, versione
                    # precedente incompatibile): ripartire da zero con questo
                    # solo dato, mai bloccare l'intera raccolta per questo.
                    $previousSample = $null
                }
            }

            # I contatori grezzi ripartono da zero ad ogni riavvio - un
            # confronto con un campione precedente al riavvio produrrebbe un
            # delta negativo o comunque privo di senso, non solo impreciso.
            $rebootedSinceLastSample = $previousBootUpTime -and $os.LastBootUpTime -and ($os.LastBootUpTime -gt $previousBootUpTime)

            if ($currentSample -and $previousSample -and -not $rebootedSinceLastSample) {
                $deltaPercent = Get-WifireCpuPercentFromRawSamples -Previous $previousSample -Current $currentSample
                if ($null -ne $deltaPercent) {
                    $cpuUsedPercent = $deltaPercent
                    $cpuMeasurementMethod = 'delta_since_last_run'
                }
            }

            if ($null -eq $cpuUsedPercent) {
                $avgLoad = $null
                try {
                    $counterSamples = (Get-Counter -Counter '\Processor(_Total)\% Processor Time' -SampleInterval 1 -MaxSamples 5 -ErrorAction Stop).CounterSamples
                    $avgLoad = ($counterSamples | Measure-Object -Property CookedValue -Average).Average
                    $cpuMeasurementMethod = 'sampled'
                } catch {
                    # Contatori prestazioni disabilitati/corrotti su alcuni PC
                    # (raro, ma capita - stesso principio di fallback gia' usato
                    # per la velocita' di rete, Get-WifireCimAdapterSpeed): uno
                    # scatto istantaneo resta comunque meglio di nessun dato.
                    $avgLoad = ($cpu | Measure-Object -Property LoadPercentage -Average).Average
                    $cpuMeasurementMethod = 'instant_fallback'
                }
                if ($null -ne $avgLoad) { $cpuUsedPercent = [math]::Round($avgLoad, 1) }
            }

            if ($currentSample) {
                try {
                    $stateDir = Split-Path -Path $cpuStatePath -Parent
                    if (-not (Test-Path $stateDir)) { New-Item -ItemType Directory -Path $stateDir -Force | Out-Null }
                    [pscustomobject]@{
                        Value = $currentSample.Value
                        Timestamp = $currentSample.Timestamp
                        LastBootUpTime = $os.LastBootUpTime.ToUniversalTime().ToString("o")
                    } | ConvertTo-Json | Set-Content -Path $cpuStatePath -Encoding UTF8
                } catch {}
            }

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
        $row.CpuMeasurementMethod = $cpuMeasurementMethod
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
        try { Set-WifireHibernateTimeout -Row $row } catch { Write-Warning "Raccolta timeout ibernazione fallita: $($_.Exception.Message)" }
    } catch {
        $row.Reachable = $false
        $row.Error = $_.Exception.Message
    }
    return $row
}

function ConvertTo-WifireLinkSpeedBps {
    param([string]$LinkSpeed)

    # BUG REALE trovato il 15/09/2026 con esecuzione vera su Windows (non
    # solo lettura del codice): Get-NetAdapter.LinkSpeed NON e' un UInt64
    # in bit/secondo come sembrava dalla documentazione - e' gia' una
    # STRINGA formattata ("1 Gbps", "100 Mbps"), verificato con
    # `(Get-NetAdapter)[0].LinkSpeed.GetType()` -> System.String. Il cast
    # diretto [int64]$LinkSpeed falliva quindi SEMPRE sulla stragrande
    # maggioranza dei PC reali (quelli con il modulo NetAdapter, cioe'
    # praticamente tutti da Windows 8/2012 in poi), lasciando
    # NetworkSpeedBps/Label sempre null nonostante la scheda fosse trovata
    # correttamente. Questa funzione fa il parsing vero della stringa.
    if ([string]::IsNullOrWhiteSpace($LinkSpeed)) { return $null }

    # Virgola decimale italiana ("2,5 Gbps") normalizzata al punto prima
    # del match, cosi' accettiamo entrambi i formati - richiesto
    # esplicitamente, il valore numerico di Get-NetAdapter/CIM e' comunque
    # sempre in inglese ma un valore scritto a mano/da un altro sistema
    # potrebbe non esserlo.
    $normalized = $LinkSpeed.Trim() -replace ',', '.'
    if ($normalized -notmatch '(?i)^\s*([0-9]+(?:\.[0-9]+)?)\s*(gbps|mbps|kbps|bps)\s*$') {
        return $null
    }

    $value = [double]$Matches[1]
    $multiplier = switch ($Matches[2].ToLowerInvariant()) {
        'gbps' { 1000000000 }
        'mbps' { 1000000 }
        'kbps' { 1000 }
        'bps' { 1 }
    }

    return [int64][math]::Round($value * $multiplier)
}

function Format-WifireNetworkSpeedLabel {
    param([int64]$Bps)

    if (-not $Bps -or $Bps -le 0) { return $null }

    # BUG REALE trovato il 15/09/2026 con esecuzione vera su un Windows in
    # italiano (it-IT): l'operatore -f usa la cultura corrente per
    # formattare i numeri - "{0:0.#}" -f 2.5 produceva "2,5" (virgola),
    # non "2.5" (punto) come richiesto esplicitamente negli esempi. La
    # busta JSON del payload e' sempre in formato invariante (lo stesso
    # $bps e' gia' un numero, non testo scritto a mano), quindi la label
    # deve esserlo anch'essa - forzare CultureInfo invariante qui, non
    # affidarsi alla cultura del sistema operativo del PC del cliente.
    $invariant = [System.Globalization.CultureInfo]::InvariantCulture
    $gbps = $Bps / 1000000000
    if ($gbps -ge 1) {
        $rounded = [math]::Round($gbps, 1)
        $text = if ($rounded -eq [math]::Floor($rounded)) {
            [string]::Format($invariant, "{0:0}", $rounded)
        } else {
            [string]::Format($invariant, "{0:0.#}", $rounded)
        }
        return "$text Gbps"
    }

    return "{0} Mbps" -f [math]::Round($Bps / 1000000)
}

function Get-WifireCimAdapterSpeed {
    param([string]$Name, [string]$MacAddress)

    # Stessa scheda gia' individuata da Get-NetAdapter, riletta dal CIM
    # legacy (Win32_NetworkAdapter.Speed) - verificato con esecuzione reale
    # che qui il valore E' genuinamente numerico (UInt64), a differenza di
    # Get-NetAdapter.LinkSpeed. Il fallback deve poter scattare per QUESTA
    # scheda precisa, non solo ripartire da zero su un'altra.
    try {
        $nic = Get-CimInstance -ClassName Win32_NetworkAdapter -ErrorAction Stop |
            Where-Object { ($Name -and $_.Name -eq $Name) -or ($MacAddress -and $_.MACAddress -eq $MacAddress) } |
            Select-Object -First 1
        if ($nic -and $nic.Speed) { return [int64]$nic.Speed }
    } catch {}

    return $null
}

function Set-WifireNetworkAdapterMetrics {
    param([Parameter(Mandatory)][pscustomobject]$Row)

    # Scheda fisica, attiva, esclusa quelle virtuali/di servizio - stesso
    # criterio richiesto esplicitamente (15/09/2026): niente Loopback/
    # Bluetooth/TAP/VPN/VirtualBox/VMware/Hyper-V, e niente Wi-Fi/WLAN,
    # per non scambiare una scheda virtuale o wireless per la LAN cablata.
    $excludePattern = 'Loopback|Bluetooth|TAP|VPN|VirtualBox|VMware|Hyper-V|Virtual|Wi-?Fi|Wireless|WLAN|802\.11'
    # $chosen: la scheda scelta come "quella giusta" (nome/MAC), valida
    # anche se non riusciamo a scoprirne la velocita' numerica - un nome
    # scheda noto resta comunque un dato utile da solo. $chosenBps: la sua
    # velocita' numerica, se e quando la troviamo (per scegliere TRA PIU'
    # schede candidate, mai ordinando sulla stringa formattata - bug
    # secondario dello stesso 15/09/2026: "1 Gbps" > "10 Gbps" in ordine
    # alfabetico, sbagliato).
    $chosen = $null
    $chosenBps = $null

    if (Get-Command Get-NetAdapter -ErrorAction SilentlyContinue) {
        $candidates = @(Get-NetAdapter -Physical -ErrorAction SilentlyContinue | Where-Object {
            $_.Status -eq 'Up' -and $_.Name -notmatch $excludePattern -and $_.InterfaceDescription -notmatch $excludePattern
        })
        foreach ($candidate in $candidates) {
            $bps = ConvertTo-WifireLinkSpeedBps -LinkSpeed ([string]$candidate.LinkSpeed)
            if (-not $bps) {
                # Il fallback CIM scatta anche qui - non solo quando
                # Get-NetAdapter non trova nessuna scheda, ma anche quando
                # la trova ma la sua LinkSpeed non e' nel formato atteso
                # (richiesto esplicitamente, 15/09/2026).
                $bps = Get-WifireCimAdapterSpeed -Name $candidate.Name -MacAddress $candidate.MacAddress
            }
            if ($null -eq $chosen -or ($bps -and (-not $chosenBps -or $bps -gt $chosenBps))) {
                $chosen = $candidate
                $chosenBps = $bps
            }
        }
    }

    # Ultima risorsa: nessuna scheda scelta finora (Get-NetAdapter assente
    # o nessun candidato) OPPURE una scheda e' stata scelta ma la sua
    # velocita' resta sconosciuta - in entrambi i casi proviamo l'elenco
    # CIM generico (Win32_NetworkAdapter, verificato genuinamente numerico)
    # come ultima fonte, invece di arrenderci con un dato parziale evitabile.
    if (-not $chosen -or -not $chosenBps) {
        $nic = Get-CimInstance -ClassName Win32_NetworkAdapter -ErrorAction SilentlyContinue |
            Where-Object { $_.NetEnabled -eq $true -and $_.PhysicalAdapter -eq $true -and $_.Name -notmatch $excludePattern } |
            Sort-Object -Property Speed -Descending |
            Select-Object -First 1
        if ($nic) {
            if (-not $chosen) {
                $chosen = [pscustomobject]@{ Name = $nic.Name; MacAddress = $nic.MACAddress }
            }
            if (-not $chosenBps -and $nic.Speed) { $chosenBps = [int64]$nic.Speed }
        }
    }

    if ($chosen) {
        $Row.NetworkAdapterName = [string]$chosen.Name
        $Row.NetworkAdapterMac = [string]$chosen.MacAddress
    }
    if ($chosenBps) {
        $Row.NetworkSpeedBps = [int64]$chosenBps
        $Row.NetworkSpeedLabel = Format-WifireNetworkSpeedLabel -Bps $chosenBps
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

function Set-WifireHibernateTimeout {
    param([Parameter(Mandatory)][pscustomobject]$Row)

    # Timeout di ibernazione CONFIGURATO sul piano di alimentazione attivo
    # (richiesto esplicitamente, 16/09/2026: "un modo per capire che quella
    # e' un'ibernazione dettata da noi" - vedi configure-wef-client.ps1,
    # -HibernateAfterMinutes). 'powercfg /q' sul sottogruppo SUB_SLEEP
    # elenca anche il timeout di ibernazione (GUID alias HIBERNATEIDLE,
    # valore in SECONDI) per lo schema ATTIVO - stessa fonte che
    # 'powercfg /change hibernate-timeout-*' scrive, quindi e' il dato
    # VERO configurato sul PC, non un'inferenza sui log.
    $output = powercfg.exe /q SCHEME_CURRENT SUB_SLEEP 2>$null
    if (-not $output) { return }

    # Le ETICHETTE di powercfg sono tradotte (verificato per davvero su
    # Windows in italiano: "Alias GUID" invece di "GUID Alias", ordine
    # delle parole diverso) - solo l'alias tecnico HIBERNATEIDLE stesso
    # non si traduce mai, e' quello l'unico ancoraggio affidabile.
    #
    # NON si puo' distinguere "valore vero 0 (ibernazione disattivata)"
    # da "riga di metadati Minima=0x00000000" guardando solo il valore
    # (verificato per davvero: sono lo stesso identico numero) - serve la
    # POSIZIONE. Massima impostazione possibile e' sempre 0xffffffff,
    # praticamente unico (un vero timeout di 4 miliardi di secondi non
    # esiste) - da li' si contano esattamente due righe esadecimali dopo
    # (Incremento, poi l'indice CA attuale VERO, quale che sia il suo
    # valore, incluso 0).
    $hibernateLineIndex = ($output | Select-String -Pattern 'HIBERNATEIDLE' -SimpleMatch).LineNumber | Select-Object -First 1
    if (-not $hibernateLineIndex) { return }

    $afterHibernate = $output | Select-Object -Skip $hibernateLineIndex
    $maxLineIndex = ($afterHibernate | Select-String -Pattern '0xffffffff' -SimpleMatch).LineNumber | Select-Object -First 1
    if (-not $maxLineIndex) { return }

    $hexValues = $afterHibernate | Select-Object -Skip $maxLineIndex | ForEach-Object {
        if ($_ -match '0x([0-9A-Fa-f]+)\s*$') { [Convert]::ToInt64($Matches[1], 16) }
    } | Where-Object { $null -ne $_ }
    # Prima riga esadecimale dopo Massima = Incremento (scartata), seconda
    # = l'indice CA attuale vero.
    if (@($hexValues).Count -lt 2) { return }

    $seconds = @($hexValues)[1]
    # 0 = ibernazione disattivata su questo schema - resta $null, non 0
    # (0 minuti suggerirebbe erroneamente "iberna istantaneamente").
    if ($seconds -gt 0) {
        $Row.HibernateTimeoutMinutes = [math]::Round($seconds / 60, 1)
    }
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
