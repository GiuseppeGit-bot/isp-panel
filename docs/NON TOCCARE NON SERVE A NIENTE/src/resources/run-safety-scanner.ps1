# Il task GPO che lancia questo script si ripete ogni 90-120 minuti (ciclo
# di aggiornamento criteri di gruppo), ma la scansione vera deve girare
# solo UNA VOLTA AL GIORNO - richiesto esplicitamente, per non sovraccaricare
# i PC con controlli troppo frequenti. Un marcatore locale con la data
# dell'ultima esecuzione riuscita: se e' gia' di oggi, lo script esce subito
# senza far nulla, indipendentemente da quante volte il GPO lo richiama.
$markerPath = "C:\ProgramData\WifireTools\last-scan-date.txt"
$today = (Get-Date).ToString("yyyy-MM-dd")
if ((Test-Path $markerPath) -and ((Get-Content $markerPath -Raw).Trim() -eq $today)) {
    return
}

if (Test-Path "C:\ProgramData\WifireTools\msert.exe") {
    $proc = Start-Process "C:\ProgramData\WifireTools\msert.exe" -ArgumentList "/Q" -Wait -PassThru
    $exitCode = $proc.ExitCode

    # msert.exe: 0 = nessuna minaccia, diverso da 0 = minaccia trovata/rimossa.
    $result = "threat"
    if ($exitCode -eq 0) { $result = "clean" }

    # Marcatore aggiornato solo a scansione conclusa: se lo script viene
    # interrotto a metà, il prossimo ciclo GPO riprova comunque oggi stesso.
    Set-Content -Path $markerPath -Value $today -Encoding UTF8

    # Stato sempre scritto (minaccia trovata o no): la scheda cliente deve
    # poter mostrare l'esito di OGNI PC, non solo di quelli con un
    # problema - un file per PC, sovrascritto a ogni esecuzione, letto da
    # monitor.ps1 -> data.security_scan_status.
    $statusPath = "\\$env:USERDNSDOMAIN\SYSVOL\$env:USERDNSDOMAIN\scripts\safety-scanner-status"
    if (-not (Test-Path $statusPath)) { New-Item -ItemType Directory -Path $statusPath -Force | Out-Null }
    $status = [pscustomobject]@{
        hostname = $env:COMPUTERNAME
        last_run_at = (Get-Date).ToUniversalTime().ToString("o")
        result = $result
        exit_code = $exitCode
    }
    $status | ConvertTo-Json | Set-Content -Path (Join-Path $statusPath "$($env:COMPUTERNAME).json") -Encoding UTF8

    $log = "C:\Windows\debug\msert.log"
    if (Test-Path $log) {
        $content = Get-Content $log -Raw
        if ($content -match "Threats detected" -or $content -match "found") {
            $reportPath = "\\$env:USERDNSDOMAIN\SYSVOL\$env:USERDNSDOMAIN\scripts\safety-scanner-alerts"
            if (-not (Test-Path $reportPath)) { New-Item -ItemType Directory -Path $reportPath -Force | Out-Null }
            Copy-Item $log "$reportPath\$($env:COMPUTERNAME)-$(Get-Date -Format yyyyMMdd-HHmm).log" -Force
        }
    }
}
