[CmdletBinding()]
param(
    [string]$SubscriptionName = 'WiFire-Workstation-Activity',
    [int]$ForwardedLogSizeMb = 1024
)

$ErrorActionPreference = 'Stop'
if (-not ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Eseguire PowerShell come amministratore sul Windows Server che farà da collector.'
}

wecutil.exe qc /q:true | Out-Null
Set-Service -Name Wecsvc -StartupType Automatic
Start-Service -Name Wecsvc
Set-Service -Name WinRM -StartupType Automatic
Start-Service -Name WinRM

$maximumBytes = $ForwardedLogSizeMb * 1MB
wevtutil.exe sl ForwardedEvents /e:true /ms:$maximumBytes /rt:false

$existing = wecutil.exe enum-subscription 2>$null
if ($existing -contains $SubscriptionName) {
    Write-Host "Sottoscrizione già presente: $SubscriptionName"
    Write-Host 'Non è stata ricreata, così non perdiamo i bookmark degli eventi già raccolti.'
    exit 0
}

$query = @'
<QueryList>
  <Query Id="0" Path="Security">
    <Select Path="Security">*[System[(EventID=4624 or EventID=4625 or EventID=4634 or EventID=4647 or EventID=4778 or EventID=4779 or EventID=4800 or EventID=4801)]]</Select>
  </Query>
  <Query Id="1" Path="System">
    <Select Path="System">*[System[(EventID=1 or EventID=42 or EventID=6005 or EventID=6006 or EventID=6008)]]</Select>
  </Query>
</QueryList>
'@

$escapedQuery = [Security.SecurityElement]::Escape($query)
$subscriptionXml = @"
<?xml version="1.0" encoding="UTF-8"?>
<Subscription xmlns="http://schemas.microsoft.com/2006/03/windows/events/subscription">
  <SubscriptionId>$SubscriptionName</SubscriptionId>
  <SubscriptionType>SourceInitiated</SubscriptionType>
  <Description>Accessi, blocchi, sospensioni e stato alimentazione dei PC per Wi-Fire.</Description>
  <Enabled>true</Enabled>
  <Uri>http://schemas.microsoft.com/wbem/wsman/1/windows/EventLog</Uri>
  <ConfigurationMode>Custom</ConfigurationMode>
  <Delivery Mode="Push">
    <Batching><MaxItems>20</MaxItems><MaxLatencyTime>60000</MaxLatencyTime></Batching>
    <PushSettings><Heartbeat Interval="900000" /></PushSettings>
  </Delivery>
  <Query>$escapedQuery</Query>
  <ReadExistingEvents>false</ReadExistingEvents>
  <TransportName>HTTP</TransportName>
  <ContentFormat>Events</ContentFormat>
  <Locale Language="it-IT" />
  <LogFile>ForwardedEvents</LogFile>
  <AllowedSourceNonDomainComputers></AllowedSourceNonDomainComputers>
  <AllowedSourceDomainComputers>O:NSG:NSD:(A;;GA;;;DC)(A;;GA;;;NS)</AllowedSourceDomainComputers>
</Subscription>
"@

$temporaryFile = [IO.Path]::GetTempFileName()
try {
    [IO.File]::WriteAllText($temporaryFile, $subscriptionXml, [Text.Encoding]::UTF8)
    wecutil.exe create-subscription $temporaryFile
} finally {
    Remove-Item -LiteralPath $temporaryFile -Force -ErrorAction SilentlyContinue
}

Write-Host "Collector pronto. Sottoscrizione creata: $SubscriptionName"
Write-Host 'Ora distribuire configure-wef-client.ps1 ai PC tramite una GPO di avvio computer.'
