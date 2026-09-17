Set-StrictMode -Version Latest

function Get-WifireEventData {
    param([Parameter(Mandatory)]$Event)

    $values = @{}
    try {
        $xml = [xml]$Event.ToXml()
        foreach ($node in @($xml.Event.EventData.Data)) {
            $name = [string]$node.Name
            if ($name) { $values[$name] = [string]$node.'#text' }
        }
    } catch {}

    return $values
}

function Test-WifireHumanAccount {
    param([string]$UserName)

    if ([string]::IsNullOrWhiteSpace($UserName)) { return $false }
    $value = $UserName.ToLowerInvariant()

    return -not (
        $value.EndsWith('$') -or
        $value -match '^(dwm-|umfd-)' -or
        $value -match '^(system|local service|network service|anonymous logon)$'
    )
}

function Get-WifireAccountName {
    param([hashtable]$Data)

    $user = [string]$Data['TargetUserName']
    if (-not (Test-WifireHumanAccount $user)) { return $null }
    $domain = [string]$Data['TargetDomainName']
    if ([string]::IsNullOrWhiteSpace($domain) -or $domain -eq '-') { return $user }

    return "$domain\$user"
}

function Get-WifireComputerName {
    param([Parameter(Mandatory)]$Event)

    $name = [string]$Event.MachineName
    if ([string]::IsNullOrWhiteSpace($name)) { return 'SCONOSCIUTO' }

    return $name.Split('.')[0].ToUpperInvariant()
}

function Add-WifireClosedSession {
    param(
        # AllowEmptyCollection: senza, PowerShell rifiuta un parametro
        # Mandatory tipizzato come collezione se e' vuoto (Count=0) - anche
        # se e' un oggetto ArrayList valido, non $null. Bug reale scoperto
        # il 9 settembre 2026: la primissima chiusura di sessione di ogni
        # esecuzione riceve sempre $sessions ancora vuoto (nulla aggiunto
        # prima), quindi falliva sempre alla prima sessione da chiudere -
        # mai notato prima perche' nessuna esecuzione precedente aveva mai
        # trovato una sessione reale da chiudere.
        [Parameter(Mandatory)][AllowEmptyCollection()][System.Collections.ArrayList]$Sessions,
        [Parameter(Mandatory)]$State,
        [Parameter(Mandatory)][datetime]$End,
        [Parameter(Mandatory)][string]$EndReason,
        [bool]$Complete = $true
    )

    if ($End -lt $State.Start) { return }
    $minutes = [int][math]::Round(($End - $State.Start).TotalMinutes, 0)
    if ($minutes -lt 0) { $minutes = 0 }
    [void]$Sessions.Add([pscustomobject][ordered]@{
        User = $State.User
        Computer = $State.Computer
        IPAddress = $State.IPAddress
        Start = $State.Start.ToUniversalTime().ToString('o')
        End = $End.ToUniversalTime().ToString('o')
        Minutes = $minutes
        StartReason = $State.StartReason
        EndReason = $EndReason
        Complete = $Complete
    })
}

function Get-WifireWindowsActivity {
    [CmdletBinding()]
    param(
        [datetime]$StartTime = (Get-Date -Day 1).Date,
        # Default = ora: comportamento invariato per chi non passa un
        # intervallo esplicito. Un valore nel passato (periodo scelto dal
        # tecnico con "manda ora i dati") limita la ricerca eventi fino a
        # quella data, invece di includere sempre tutto fino ad adesso.
        [datetime]$EndTime = (Get-Date),
        [int]$MaxEvents = 50000,
        [int]$MaximumDetails = 2000,
        # 'ForwardedEvents' (default): comportamento di sempre, per il DC
        # collettore centrale che riceve gli eventi di tutti i PC via
        # Windows Event Forwarding. 'Security': per l'agente locale
        # per-PC (monitor-local.ps1) che legge il PROPRIO registro eventi,
        # senza bisogno di un dominio/WEF configurato - stessi ID evento,
        # stesso formato di risultato, cambia solo la fonte.
        [string]$LogName = 'ForwardedEvents'
    )

    $now = $EndTime
    $result = [ordered]@{
        source = $LogName
        status = 'available'
        message = $null
        period_from = $StartTime.ToUniversalTime().ToString('o')
        period_to = $now.ToUniversalTime().ToString('o')
        events_read = 0
        max_events_reached = $false
        failed_logons = 0
        totals = @()
        daily_totals = @()
        sessions = @()
        events = @()
    }

    try {
        $log = Get-WinEvent -ListLog $LogName -ErrorAction Stop
        if ($LogName -eq 'ForwardedEvents' -and -not $log.IsEnabled) {
            $result.status = 'not_configured'
            $result.message = 'Il registro ForwardedEvents non e abilitato.'
            return [pscustomobject]$result
        }
    } catch {
        $result.status = 'not_configured'
        $result.message = if ($LogName -eq 'ForwardedEvents') {
            'Windows Event Forwarding non e configurato su questo server.'
        } else {
            "Impossibile leggere il registro eventi locale '$LogName'."
        }
        return [pscustomobject]$result
    }

    # BUG REALE trovato il 15/09/2026 (dati di produzione reali: "Ore
    # accensione"/"Spegnimenti anomali"/"Eventi Windows" sempre "Dato non
    # disponibile" su OGNI PC, non solo quelli con poco storico): 1
    # (ripresa da sospensione), 42 (sospensione) e 6005/6006/6008 (avvio/
    # spegnimento regolare/anomalo) non vengono mai scritti nel registro
    # Security - stanno nel registro System. Una singola query con un solo
    # LogName='Security' (pipeline nuova, monitor-local.ps1) non li trova
    # MAI, su nessun PC. La modalita' legacy (LogName='ForwardedEvents')
    # non ha invece questo problema: quel registro riceve gia' entrambe le
    # sorgenti insieme via Windows Event Forwarding, quindi resta una sola
    # interrogazione, invariata.
    # 1001 (richiesto esplicitamente, 16/09/2026: "Eventi Windows deve
    # avere anche schermo blu crash") - il vero "schermo blu" (BSOD),
    # scritto dal componente BugCheck nel registro System quando Windows
    # si riavvia dopo un crash del kernel. Diverso sia da 6008 (spegnimento
    # anomalo generico, qualunque causa - resta SOLO lì, vedi
    # DeviceUptimeAnalyzer) sia dal riavvio inatteso inferito: qui
    # abbiamo la CERTEZZA della causa (un vero crash del sistema), non
    # un'inferenza.
    $securityIds = 4624, 4625, 4634, 4647, 4778, 4779, 4800, 4801
    $systemIds = 1, 42, 1001, 6005, 6006, 6008
    $wantedIds = $securityIds + $systemIds
    $queries = if ($LogName -eq 'ForwardedEvents') {
        @(@{ LogName = $LogName; Id = $wantedIds })
    } else {
        @(
            @{ LogName = $LogName; Id = $securityIds }
            @{ LogName = 'System'; Id = $systemIds }
        )
    }

    $rawEvents = @()
    foreach ($query in $queries) {
        try {
            $rawEvents += @(Get-WinEvent -FilterHashtable ($query + @{ StartTime = $StartTime; EndTime = $EndTime }) -MaxEvents $MaxEvents -ErrorAction Stop)
        } catch {
            # Windows PowerShell 5.1 non espone sempre il tipo .NET
            # NoMatchingEventsFoundException. Il FullyQualifiedErrorId del
            # cmdlet e invece stabile e non dipende dalla lingua del sistema
            # operativo. Nessun evento in UNO dei due registri (es. nessuno
            # spegnimento anomalo questo mese) non deve azzerare anche
            # l'altro - ogni query fallisce per conto suo.
            if ([string]$_.FullyQualifiedErrorId -notmatch '^NoMatchingEventsFound') {
                $result.status = 'error'
                $result.message = $_.Exception.Message
                return [pscustomobject]$result
            }
        }
    }
    $rawEvents = @($rawEvents | Sort-Object TimeCreated)

    $result.events_read = $rawEvents.Count
    $result.max_events_reached = $rawEvents.Count -ge $MaxEvents
    if ($rawEvents.Count -eq 0) {
        $result.status = 'no_events'
        $result.message = 'Nessun evento ricevuto nel periodo. Verificare sottoscrizione WEF e GPO.'
        return [pscustomobject]$result
    }

    $active = @{}
    $sessions = New-Object System.Collections.ArrayList
    $details = New-Object System.Collections.ArrayList

    foreach ($event in $rawEvents) {
        $data = Get-WifireEventData -Event $event
        $computer = Get-WifireComputerName -Event $event
        $user = Get-WifireAccountName -Data $data
        $logonId = [string]$data['TargetLogonId']
        $sessionKey = if ($logonId) { "$computer|$logonId" } elseif ($user) { "$computer|$user" } else { $null }
        $time = [datetime]$event.TimeCreated
        $type = $null
        $label = $null
        $isStart = $false
        $isStop = $false

        switch ([int]$event.Id) {
            4624 {
                $logonType = 0
                [void][int]::TryParse([string]$data['LogonType'], [ref]$logonType)
                if ($logonType -notin 2,7,10,11,12,13 -or -not $user) { continue }
                $type = if ($logonType -in 7,13) { 'unlock' } elseif ($logonType -in 10,12) { 'rdp_login' } else { 'login' }
                $label = if ($type -eq 'unlock') { 'Sblocco' } elseif ($type -eq 'rdp_login') { 'Accesso RDP' } else { 'Accesso' }
                $isStart = $true
            }
            4625 {
                $logonType = 0
                [void][int]::TryParse([string]$data['LogonType'], [ref]$logonType)
                if ($logonType -notin 2,7,10,11,12,13 -or -not $user) { continue }
                $result.failed_logons++
                $type = 'login_failed'; $label = 'Accesso fallito'
            }
            4801 { if (-not $user) { continue }; $type = 'unlock'; $label = 'Sblocco'; $isStart = $true }
            4778 { if (-not $user) { continue }; $type = 'rdp_reconnect'; $label = 'Riconnessione RDP'; $isStart = $true }
            4800 { $type = 'lock'; $label = 'Blocco'; $isStop = $true }
            4647 { $type = 'logout'; $label = 'Disconnessione richiesta'; $isStop = $true }
            4634 { $type = 'session_end'; $label = 'Fine sessione'; $isStop = $true }
            4779 { $type = 'rdp_disconnect'; $label = 'Disconnessione RDP'; $isStop = $true }
            42 { $type = 'sleep'; $label = 'Sospensione'; $isStop = $true }
            1 {
                if ($event.ProviderName -notmatch 'Power-Troubleshooter') { continue }
                $type = 'resume'; $label = 'Ripresa da sospensione'
            }
            6005 { $type = 'boot'; $label = 'Avvio Windows' }
            6006 { $type = 'shutdown'; $label = 'Spegnimento regolare'; $isStop = $true }
            6008 { $type = 'unexpected_shutdown'; $label = 'Spegnimento anomalo'; $isStop = $true }
            1001 {
                # ProviderName check come per l'Event ID 1 sopra - il
                # componente BugCheck e' l'unico che scrive un vero crash
                # del kernel (schermo blu) con questo ID; altri provider
                # riusano lo stesso numero per tutt'altro (es. Windows
                # Error Reporting su un crash applicativo, non di sistema).
                if ($event.ProviderName -notmatch 'BugCheck') { continue }
                $type = 'bsod_crash'; $label = 'Blocco di sistema (schermo blu)'
            }
        }

        if (-not $type) { continue }
        if ($isStart -and $sessionKey) {
            $shouldStartSession = $true
            if ($active.ContainsKey($sessionKey)) {
                $existingSession = $active[$sessionKey]
                $secondsSinceStart = ($time - ([datetime]$existingSession.Start)).TotalSeconds

                # Windows può produrre sia 4624 (tipo 7) sia 4801 per lo stesso
                # sblocco. Sono lo stesso inizio, non due sessioni distinte.
                if ($existingSession.User -eq $user -and $secondsSinceStart -ge 0 -and $secondsSinceStart -le 60) {
                    $shouldStartSession = $false
                } else {
                    Add-WifireClosedSession -Sessions $sessions -State $existingSession -End $time -EndReason 'nuovo_evento_inizio' -Complete $false
                }
            }

            if ($shouldStartSession) {
                $active[$sessionKey] = [pscustomobject]@{
                    User = $user
                    Computer = $computer
                    IPAddress = [string]$data['IpAddress']
                    Start = $time
                    StartReason = $type
                }
            }
        }

        if ($isStop) {
            $keysToClose = @()
            if ($sessionKey -and $active.ContainsKey($sessionKey)) {
                $keysToClose = @($sessionKey)
            } elseif ($user) {
                $keysToClose = @($active.Keys | Where-Object { $active[$_].Computer -eq $computer -and $active[$_].User -eq $user })
            } else {
                $keysToClose = @($active.Keys | Where-Object { $active[$_].Computer -eq $computer })
            }
            foreach ($key in $keysToClose) {
                Add-WifireClosedSession -Sessions $sessions -State $active[$key] -End $time -EndReason $type
                $active.Remove($key)
            }
        }

        if ($details.Count -lt $MaximumDetails) {
            [void]$details.Add([pscustomobject][ordered]@{
                Time = $time.ToUniversalTime().ToString('o')
                Computer = $computer
                User = $user
                IPAddress = [string]$data['IpAddress']
                Type = $type
                Label = $label
                EventId = [int]$event.Id
            })
        }
    }

    foreach ($key in @($active.Keys)) {
        Add-WifireClosedSession -Sessions $sessions -State $active[$key] -End $now -EndReason 'raccolta_in_corso' -Complete $false
    }

    $daily = @{}
    foreach ($session in $sessions) {
        $cursor = ([datetime]$session.Start).ToLocalTime()
        $end = ([datetime]$session.End).ToLocalTime()
        while ($cursor -lt $end) {
            $boundary = $cursor.Date.AddDays(1)
            $segmentEnd = if ($end -lt $boundary) { $end } else { $boundary }
            $key = "$($session.User)|$($session.Computer)|$($cursor.ToString('yyyy-MM-dd'))"
            if (-not $daily.ContainsKey($key)) {
                $daily[$key] = [ordered]@{
                    User = $session.User; Computer = $session.Computer; Date = $cursor.ToString('yyyy-MM-dd')
                    Minutes = 0; Sessions = 0; IncompleteSessions = 0
                }
            }
            $daily[$key].Minutes += [int][math]::Round(($segmentEnd - $cursor).TotalMinutes, 0)
            $daily[$key].Sessions++
            if (-not $session.Complete) { $daily[$key].IncompleteSessions++ }
            $cursor = $segmentEnd
        }
    }

    $totals = @{}
    foreach ($row in $daily.Values) {
        $key = "$($row.User)|$($row.Computer)"
        if (-not $totals.ContainsKey($key)) {
            $totals[$key] = [ordered]@{
                User = $row.User; Computer = $row.Computer; Minutes = 0; Sessions = 0
                DaysWithActivity = 0; IncompleteSessions = 0
            }
        }
        $totals[$key].Minutes += $row.Minutes
        $totals[$key].Sessions += $row.Sessions
        $totals[$key].DaysWithActivity++
        $totals[$key].IncompleteSessions += $row.IncompleteSessions
    }

    $result.daily_totals = @($daily.Values | Sort-Object Date,User,Computer | ForEach-Object {
        [pscustomobject][ordered]@{
            User=$_.User; Computer=$_.Computer; Date=$_.Date; Minutes=$_.Minutes
            Hours=[math]::Round($_.Minutes / 60.0, 2); Sessions=$_.Sessions; IncompleteSessions=$_.IncompleteSessions
        }
    })
    $result.totals = @($totals.Values | Sort-Object @{Expression='Minutes';Descending=$true},User,Computer | ForEach-Object {
        [pscustomobject][ordered]@{
            User=$_.User; Computer=$_.Computer; Minutes=$_.Minutes; Hours=[math]::Round($_.Minutes / 60.0, 2)
            Sessions=$_.Sessions; DaysWithActivity=$_.DaysWithActivity
            DailyAverageHours=if ($_.DaysWithActivity -gt 0) { [math]::Round(($_.Minutes / 60.0) / $_.DaysWithActivity, 2) } else { 0 }
            IncompleteSessions=$_.IncompleteSessions
        }
    })
    $result.sessions = @($sessions | Sort-Object Start -Descending)
    $result.events = @($details | Sort-Object Time -Descending)

    return [pscustomobject]$result
}
