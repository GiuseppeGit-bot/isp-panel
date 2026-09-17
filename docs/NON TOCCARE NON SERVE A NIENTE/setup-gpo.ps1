<#
.SYNOPSIS
    Crea da solo il GPO che distribuisce ed esegue WifireAgentInstaller.exe
    su ogni PC di un OU/gruppo - senza dover cliccare a mano in Group Policy
    Management come fatto manualmente il 7-8 settembre 2026.

.DESCRIPTION
    Fase 4/5 del piano "WiFire Agent unificato": indirizzo del proxy/
    gestionale + token in ingresso, il resto (creazione GPO, distribuzione
    del file, esecuzione silenziosa con --script-name monitor-local.ps1)
    e' automatico.

    Usa SOLO meccanismi semplici e ben documentati (New-GPO/New-GPLink del
    modulo GroupPolicy ufficiale, e uno script di avvio classico via
    scripts.ini) invece delle Preferenze GPO (Files/Scheduled Tasks), il
    cui formato XML interno e' molto piu' fragile da generare a mano senza
    poterlo testare prima su un vero Domain Controller.

    ATTENZIONE: testare SEMPRE prima su un solo PC/OU di prova (con
    -TargetOU puntato a un'unita' organizzativa che contiene solo quel PC),
    verificando con `gpupdate /force` + controllo del task/agente, prima di
    collegare il GPO a tutto il dominio - stesso approccio prudente usato
    per ogni pezzo costruito oggi.

.PARAMETER InstallerPath
    Percorso locale di WifireAgentInstaller.exe (quello compilato da
    build-agent.ps1) da distribuire.

.PARAMETER ApiUrl
    Indirizzo del proxy/gestionale Wi-Fire (lo stesso che va nella
    finestra dell'installer).

.PARAMETER EnrollmentToken
    Token DI ISCRIZIONE del cliente (scheda cliente nel gestionale, non il
    token di una singola macchina): uguale per tutti i PC, ogni PC lo usa
    una sola volta per auto-registrarsi e ricevere il proprio vero token
    di macchina (AgentEnrollmentController) - questo evita che tutti i PC
    finiscano a condividere lo stesso Machine nel gestionale, che era il
    problema del vecchio approccio "un solo token per tutti". ATTENZIONE:
    con questo script il token finisce comunque in un file di testo in
    SYSVOL, leggibile da chiunque abbia accesso in lettura al dominio
    (normale per SYSVOL) - il token di iscrizione permette solo
    l'auto-registrazione, non l'accesso ai dati, quindi il rischio è
    limitato, ma resta comunque un segreto da rigenerare se sospetti un
    uso improprio (pulsante "Rigenera" nella scheda cliente).

.PARAMETER GpoName
    Nome del nuovo GPO (default: "WiFire Agent - Installazione").

.PARAMETER TargetOU
    DistinguishedName dell'unita' organizzativa a cui collegare il GPO
    (es. "OU=PC Test,DC=devivo,DC=lan"). Se omesso, NON collega il GPO a
    nulla - lo crea solo, cosi' puoi collegarlo tu stesso quando sei
    pronto a testarlo (piu' sicuro del default "tutto il dominio subito").

.EXAMPLE
    .\setup-gpo.ps1 -InstallerPath .\dist\WifireAgentInstaller.exe `
        -ApiUrl "http://10.88.88.23:8080" -EnrollmentToken "il-token-di-iscrizione" `
        -TargetOU "OU=PC Test,DC=devivo,DC=lan"
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory)][string]$InstallerPath,
    [Parameter(Mandatory)][string]$ApiUrl,
    [Parameter(Mandatory)][string]$EnrollmentToken,
    [string]$GpoName = "WiFire Agent - Installazione",
    [string]$TargetOU = ""
)

$ErrorActionPreference = "Stop"

Import-Module GroupPolicy -ErrorAction Stop

if (-not (Test-Path -LiteralPath $InstallerPath)) {
    throw "Installer non trovato: $InstallerPath"
}

$domain = $env:USERDNSDOMAIN
if (-not $domain) { throw "Questo PC non risulta collegato a un dominio (USERDNSDOMAIN vuoto)." }

$scriptsRoot = "\\$domain\SYSVOL\$domain\scripts"
if (-not (Test-Path $scriptsRoot)) { New-Item -ItemType Directory -Path $scriptsRoot -Force | Out-Null }

Write-Host "1/5: copio l'installer in SYSVOL..."
$installerDest = Join-Path $scriptsRoot "WifireAgentInstaller.exe"
Copy-Item -LiteralPath $InstallerPath -Destination $installerDest -Force

Write-Host "2/5: creo il GPO '$GpoName'..."
$existing = Get-GPO -Name $GpoName -ErrorAction SilentlyContinue
$gpo = if ($existing) { $existing } else { New-GPO -Name $GpoName }

Write-Host "3/5: scrivo lo script di avvio..."
# Token/URL incorporati direttamente nello script generato - piu' semplice
# e affidabile che passarli come argomenti dello script di avvio (spazi/
# caratteri speciali nel token altrimenti vanno gestiti con attenzione).
# Il marcatore locale evita di ricopiare/rilanciare l'installer (245MB, con
# msert.exe incluso) ad ogni singolo riavvio una volta che e' gia' installato -
# gli aggiornamenti futuri passano dalla sostituzione diretta del file
# (Fase 4, "auto-aggiornabile"), non da questo script.
$startupScriptContent = @"
`$marker = "C:\ProgramData\WifireAgent\config.json"
if (Test-Path `$marker) { return }

`$dest = "`$env:TEMP\WifireAgentInstaller.exe"
Copy-Item "$installerDest" `$dest -Force
& `$dest --silent --api-url "$ApiUrl" --enrollment-token "$EnrollmentToken" --script-name monitor-local.ps1
"@

$scriptName = "wifire-agent-install.ps1"
$startupScriptSysvolPath = Join-Path $scriptsRoot $scriptName
[System.IO.File]::WriteAllText($startupScriptSysvolPath, $startupScriptContent, [System.Text.Encoding]::ASCII)

Write-Host "4/5: registro lo script come Startup nel GPO..."
$gpoPath = "\\$domain\SYSVOL\$domain\Policies\{$($gpo.Id)}\Machine\Scripts\Startup"
New-Item -ItemType Directory -Path $gpoPath -Force | Out-Null
Copy-Item -LiteralPath $startupScriptSysvolPath -Destination (Join-Path $gpoPath $scriptName) -Force

$scriptsIniPath = "\\$domain\SYSVOL\$domain\Policies\{$($gpo.Id)}\Machine\Scripts\scripts.ini"
$scriptsIniContent = @"
[Startup]
0CmdLine=$scriptName
0Parameters=
"@
[System.IO.File]::WriteAllText($scriptsIniPath, $scriptsIniContent, [System.Text.Encoding]::Unicode)

if ($TargetOU) {
    Write-Host "5/5: collego il GPO a '$TargetOU'..."
    New-GPLink -Guid $gpo.Id -Target $TargetOU -ErrorAction Stop | Out-Null
    Write-Host "Fatto. Il GPO e' collegato e attivo - forza un test con 'gpupdate /force' su un PC di quell'unita' organizzativa."
} else {
    Write-Host "5/5: GPO creato ma NON collegato a nessuna unita' organizzativa (nessun -TargetOU specificato)."
    Write-Host "Collegalo tu quando sei pronto a testarlo, es.:"
    Write-Host "  New-GPLink -Guid $($gpo.Id) -Target ""OU=PC Test,DC=$($domain -replace '\.', ',DC=')"""
}

Write-Host ""
Write-Host "GPO: $GpoName (Id: $($gpo.Id))"
Write-Host "Installer in SYSVOL: $installerDest"
Write-Host "Script di avvio: $scriptName"
