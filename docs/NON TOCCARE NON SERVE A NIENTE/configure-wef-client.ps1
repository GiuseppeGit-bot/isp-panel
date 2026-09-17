[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$CollectorFqdn,
    [ValidateRange(60,86400)][int]$RefreshSeconds = 60,
    [ValidateRange(0,86400)][int]$LockAfterSeconds = 600,
    [ValidateRange(0,1440)][int]$HibernateAfterMinutes = 30,
    # Separato dall'ibernazione (richiesto esplicitamente, 10/09/2026: utenti
    # De Vivo segnalavano PC in sospensione dopo 2 minuti) - powercfg tratta
    # standby e hibernate come due timer indipendenti, lo script gestiva
    # solo il secondo. 0 = sospensione mai, coerente col default
    # dell'ibernazione qui sopra.
    [ValidateRange(0,1440)][int]$StandbyAfterMinutes = 0
)

$ErrorActionPreference = 'Stop'
if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Eseguire come amministratore o come script di avvio Computer tramite GPO.'
}

Set-Service -Name WinRM -StartupType Automatic
Start-Service -Name WinRM

$subscriptionKey = 'HKLM:\SOFTWARE\Policies\Microsoft\Windows\EventLog\EventForwarding\SubscriptionManager'
New-Item -Path $subscriptionKey -Force | Out-Null
$collectorUrl = "Server=http://$CollectorFqdn`:5985/wsman/SubscriptionManager/WEC,Refresh=$RefreshSeconds"
New-ItemProperty -Path $subscriptionKey -Name '1' -Value $collectorUrl -PropertyType String -Force | Out-Null

# GUID invarianti: funzionano anche se Windows è in italiano.
auditpol.exe /set /subcategory:'{0CCE9215-69AE-11D9-BED3-505054503030}' /success:enable /failure:enable | Out-Null
auditpol.exe /set /subcategory:'{0CCE9216-69AE-11D9-BED3-505054503030}' /success:enable /failure:disable | Out-Null
auditpol.exe /set /subcategory:'{0CCE921C-69AE-11D9-BED3-505054503030}' /success:enable /failure:enable | Out-Null

# Il forwarder gira come NETWORK SERVICE. Aggiungiamo il suo SID in lettura
# senza sostituire le ACL già presenti sul registro Security.
$securityConfiguration = wevtutil.exe get-log Security
$channelAccessLine = $securityConfiguration | Where-Object { $_ -match '^channelAccess:' } | Select-Object -First 1
if ($channelAccessLine) {
    $channelAccess = ($channelAccessLine -replace '^channelAccess:\s*', '').Trim()
    if ($channelAccess -notmatch ';;;NS\)') {
        wevtutil.exe set-log Security "/ca:$channelAccess(A;;0x1;;;NS)"
    }
}

$systemPolicy = 'HKLM:\SOFTWARE\Microsoft\Windows\CurrentVersion\Policies\System'
if ($LockAfterSeconds -gt 0) {
    New-ItemProperty -Path $systemPolicy -Name InactivityTimeoutSecs -Value $LockAfterSeconds -PropertyType DWord -Force | Out-Null
}

if ($HibernateAfterMinutes -gt 0) {
    powercfg.exe /hibernate on
    powercfg.exe /change hibernate-timeout-ac $HibernateAfterMinutes
    powercfg.exe /change hibernate-timeout-dc $HibernateAfterMinutes
}

# powercfg /change standby-timeout-* imposta il timer di SOSPENSIONE, un
# timer diverso e indipendente da hibernate-timeout-* sopra - un PC può
# avere l'ibernazione disattivata (0) e continuare comunque ad andare in
# sospensione dopo pochi minuti se questo valore non viene toccato,
# restando quello locale/di fabbrica della macchina.
powercfg.exe /change standby-timeout-ac $StandbyAfterMinutes
powercfg.exe /change standby-timeout-dc $StandbyAfterMinutes

Restart-Service -Name WinRM
Write-Host "PC configurato: eventi verso $CollectorFqdn, blocco dopo $LockAfterSeconds secondi, ibernazione dopo $HibernateAfterMinutes minuti, sospensione dopo $StandbyAfterMinutes minuti."
