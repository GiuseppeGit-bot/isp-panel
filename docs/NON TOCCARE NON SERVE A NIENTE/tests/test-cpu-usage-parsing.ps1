<#
.SYNOPSIS
    Test per Get-WifireCpuPercentFromRawSamples (fix del 15/09/2026: media
    CPU mensile calcolata su un vero delta di contatore grezzo Windows
    invece che su una manciata di campioni istantanei - vedi i commenti in
    monitor-local.ps1).

.DESCRIPTION
    Stesso approccio di test-network-speed-parsing.ps1: nessuna dipendenza
    da Pester, solo asserzioni con exit code diverso da 0 in caso di
    fallimento. Testa solo la formula pura (delta valore/delta tempo), mai
    hardware/contatori prestazioni reali.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File test-cpu-usage-parsing.ps1
#>
$ErrorActionPreference = "Stop"
$scriptDir = Split-Path -Parent $PSCommandPath

# Stesso approccio di test-network-speed-parsing.ps1: dot-sourcing delle
# sole definizioni di funzione di monitor-local.ps1 (fino al marcatore di
# inizio codice eseguibile), non un'esecuzione reale della raccolta dati.
$monitorLocalPath = Join-Path $scriptDir "..\src\resources\monitor-local.ps1"
$functionsOnly = (Get-Content $monitorLocalPath) -join "`n"
$executionMarker = $functionsOnly.IndexOf('$activityStart = ')
if ($executionMarker -lt 0) { throw "Marcatore di fine funzioni non trovato in monitor-local.ps1 - lo script e' cambiato, aggiorna questo test." }

$tempDir = Join-Path ([System.IO.Path]::GetTempPath()) "wifire-cpu-usage-test-$([guid]::NewGuid())"
New-Item -ItemType Directory -Path $tempDir -Force | Out-Null
$tempScript = Join-Path $tempDir "monitor-local.ps1"
Set-Content -Path $tempScript -Value $functionsOnly.Substring(0, $executionMarker) -Encoding UTF8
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

# --- Get-WifireCpuPercentFromRawSamples --------------------------------------
# Timestamp_Sys100NS e' in unita' di 100 nanosecondi: 1 secondo = 10.000.000.
$oneSecond = 10000000

# PC praticamente idle un'ora intera: il contatore "inverso" (tempo
# inattivo accumulato) e' cresciuto quasi quanto il tempo trascorso.
$previous = [pscustomobject]@{ Value = 0; Timestamp = 0 }
$current = [pscustomobject]@{ Value = [uint64](3600 * $oneSecond * 0.95); Timestamp = [uint64](3600 * $oneSecond) }
Assert-Equal (Get-WifireCpuPercentFromRawSamples -Previous $previous -Current $current) 5.0 "PC quasi idle un'ora (5% di uso atteso)"

# PC sotto carico pesante: il tempo inattivo accumulato e' una piccola
# frazione del tempo trascorso.
$previous = [pscustomobject]@{ Value = 0; Timestamp = 0 }
$current = [pscustomobject]@{ Value = [uint64](3600 * $oneSecond * 0.1); Timestamp = [uint64](3600 * $oneSecond) }
Assert-Equal (Get-WifireCpuPercentFromRawSamples -Previous $previous -Current $current) 90.0 "PC sotto carico un'ora (90% di uso atteso)"

# Nessun tempo trascorso (due letture nello stesso istante, o timestamp
# corrotto/tornato indietro): nessuna percentuale calcolabile, mai un
# risultato inventato.
$previous = [pscustomobject]@{ Value = [uint64]1000; Timestamp = [uint64]5000 }
$current = [pscustomobject]@{ Value = [uint64]1000; Timestamp = [uint64]5000 }
Assert-Equal (Get-WifireCpuPercentFromRawSamples -Previous $previous -Current $current) $null "timestamp identico -> nessun dato, non zero"

$previous = [pscustomobject]@{ Value = [uint64]1000; Timestamp = [uint64]5000 }
$current = [pscustomobject]@{ Value = [uint64]1000; Timestamp = [uint64]4000 }
Assert-Equal (Get-WifireCpuPercentFromRawSamples -Previous $previous -Current $current) $null "timestamp all'indietro -> nessun dato, non un numero negativo"

# Clamping: un delta di tempo inattivo negativo (contatore leggermente
# instabile su alcuni sistemi, caso raro ma documentato) non deve produrre
# una percentuale sopra il 100%.
$previous = [pscustomobject]@{ Value = [uint64]($oneSecond * 2); Timestamp = [uint64]0 }
$current = [pscustomobject]@{ Value = [uint64]0; Timestamp = [uint64]$oneSecond }
Assert-Equal (Get-WifireCpuPercentFromRawSamples -Previous $previous -Current $current) 100.0 "clamp al 100% con delta inattivo negativo"

if ($failures.Count -gt 0) {
    Write-Host ""
    Write-Host "TEST FALLITI:" -ForegroundColor Red
    $failures | ForEach-Object { Write-Host $_ -ForegroundColor Red }
    exit 1
}

Write-Host ""
Write-Host "Tutti i test CPU sono passati." -ForegroundColor Green
exit 0
