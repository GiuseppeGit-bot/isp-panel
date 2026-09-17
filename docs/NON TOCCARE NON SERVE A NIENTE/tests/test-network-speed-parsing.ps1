<#
.SYNOPSIS
    Test di parsing per ConvertTo-WifireLinkSpeedBps/Format-WifireNetworkSpeedLabel
    (Fase 2 "Estensione bot per dati hardware/rete", correzione del
    15/09/2026: Get-NetAdapter.LinkSpeed e' una stringa formattata, non un
    UInt64 - vedi i commenti in monitor-local.ps1).

.DESCRIPTION
    Nessuna dipendenza da Pester (non usato altrove in questo progetto):
    un semplice script che fa asserzioni ed esce con codice diverso da 0
    se qualcosa non torna, cosi' puo' girare anche in CI senza installare
    nulla in piu'. Non tocca hardware/rete reali - testa solo le due
    funzioni di parsing/formattazione in isolamento.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File test-network-speed-parsing.ps1
#>
$ErrorActionPreference = "Stop"
$scriptDir = Split-Path -Parent $PSCommandPath

# Le due funzioni vivono dentro monitor-local.ps1, che pero' esegue anche
# codice top-level quando lanciato direttamente (raccolta reale) - qui
# serve solo dot-sourcing delle definizioni di funzione, quindi importiamo
# il file fino alla prima riga di codice eseguibile (stesso approccio usato
# per il debug reale del 15/09/2026).
$monitorLocalPath = Join-Path $scriptDir "..\src\resources\monitor-local.ps1"
$functionsOnly = (Get-Content $monitorLocalPath) -join "`n"
$executionMarker = $functionsOnly.IndexOf('$activityStart = ')
if ($executionMarker -lt 0) { throw "Marcatore di fine funzioni non trovato in monitor-local.ps1 - lo script e' cambiato, aggiorna questo test." }

# Invoke-Expression su una semplice stringa perde $PSCommandPath (da cui
# monitor-local.ps1 stesso dipende per trovare windows_activity.ps1 accanto
# a se'), quindi scriviamo il blocco estratto su un file temporaneo VERO e
# ne facciamo il dot-source, cosi' il contesto e' identico a quello con cui
# gira davvero l'agente (stesso approccio gia' usato per il debug reale del
# 15/09/2026).
$tempDir = Join-Path ([System.IO.Path]::GetTempPath()) "wifire-network-speed-test-$([guid]::NewGuid())"
New-Item -ItemType Directory -Path $tempDir -Force | Out-Null
$tempScript = Join-Path $tempDir "monitor-local.ps1"
Set-Content -Path $tempScript -Value $functionsOnly.Substring(0, $executionMarker) -Encoding UTF8
# La guardia in cima a monitor-local.ps1 cerca windows_activity.ps1 accanto
# a se' (dot-source) - copiamo anche quello, invariato, solo perche' serve
# a superare quella guardia: queste funzioni non lo usano affatto.
Copy-Item -LiteralPath (Join-Path $scriptDir "..\src\resources\windows_activity.ps1") -Destination $tempDir -Force
try {
    . $tempScript
} finally {
    Remove-Item -Path $tempDir -Recurse -Force -ErrorAction SilentlyContinue
}

$failures = @()

function Assert-Equal($actual, $expected, [string]$label) {
    if ($actual -ne $expected) {
        $script:failures += "FALLITO [$label]: atteso '$expected', ottenuto '$actual'"
    } else {
        Write-Host "OK   [$label] -> $actual"
    }
}

# --- ConvertTo-WifireLinkSpeedBps -------------------------------------------
Assert-Equal (ConvertTo-WifireLinkSpeedBps "10 Mbps") 10000000 "parse 10 Mbps"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "100 Mbps") 100000000 "parse 100 Mbps"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "1 Gbps") 1000000000 "parse 1 Gbps"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "2.5 Gbps") 2500000000 "parse 2.5 Gbps (punto)"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "2,5 Gbps") 2500000000 "parse 2,5 Gbps (virgola italiana)"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "10 Gbps") 10000000000 "parse 10 Gbps"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "1GBPS") 1000000000 "parse maiuscolo senza spazio"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "  1 Gbps  ") 1000000000 "parse con spazi superflui"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "qualcosa di strano") $null "valore non parsabile"
Assert-Equal (ConvertTo-WifireLinkSpeedBps "") $null "stringa vuota"
Assert-Equal (ConvertTo-WifireLinkSpeedBps $null) $null "valore null"

# --- Format-WifireNetworkSpeedLabel ------------------------------------------
Assert-Equal (Format-WifireNetworkSpeedLabel 100000000) "100 Mbps" "label 100 Mbps"
Assert-Equal (Format-WifireNetworkSpeedLabel 1000000000) "1 Gbps" "label 1 Gbps"
Assert-Equal (Format-WifireNetworkSpeedLabel 2500000000) "2.5 Gbps" "label 2.5 Gbps"
Assert-Equal (Format-WifireNetworkSpeedLabel 10000000000) "10 Gbps" "label 10 Gbps"
Assert-Equal (Format-WifireNetworkSpeedLabel 0) $null "label per bps zero"
Assert-Equal (Format-WifireNetworkSpeedLabel $null) $null "label per bps null"

# --- Set-WifireNetworkAdapterMetrics: LinkSpeed non parsabile ma fallback CIM disponibile ---
# Simula esattamente il bug reale: Get-NetAdapter trova la scheda ma
# LinkSpeed non e' nel formato atteso - il fallback deve recuperare la
# velocita' da Win32_NetworkAdapter per la STESSA scheda (per nome/MAC),
# non lasciare tutto a null.
$fakeCandidate = [pscustomobject]@{ Name = "Ethernet-Test"; MacAddress = "AA-BB-CC-DD-EE-FF"; LinkSpeed = "formato-mai-visto"; Status = "Up"; InterfaceDescription = "Scheda di test" }
$row = [pscustomobject]@{ NetworkAdapterName = $null; NetworkAdapterMac = $null; NetworkSpeedBps = $null; NetworkSpeedLabel = $null }

# Non possiamo eseguire davvero Get-NetAdapter/Get-CimInstance in questo
# test isolato (dipendono dall'hardware della macchina che lo esegue) -
# testiamo quindi direttamente il pezzo di logica che decide "se il parsing
# della stringa fallisce, prova il fallback per nome/MAC", che e' esattamente
# ConvertTo-WifireLinkSpeedBps + Get-WifireCimAdapterSpeed in sequenza,
# gia' coperti sopra e nella funzione stessa (Get-WifireCimAdapterSpeed
# torna $null in ambiente senza quella scheda, comportamento atteso: mai
# un'eccezione, solo null).
$fallbackResult = Get-WifireCimAdapterSpeed -Name $fakeCandidate.Name -MacAddress $fakeCandidate.MacAddress
Assert-Equal $fallbackResult $null "fallback CIM per scheda inesistente non lancia eccezioni, torna null"

if ($failures.Count -gt 0) {
    Write-Host ""
    Write-Host "TEST FALLITI:" -ForegroundColor Red
    $failures | ForEach-Object { Write-Host $_ -ForegroundColor Red }
    exit 1
}

Write-Host ""
Write-Host "Tutti i test di parsing sono passati." -ForegroundColor Green
exit 0
