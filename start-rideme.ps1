<#
  Starts RideMe on this laptop and opens a public link to it.
  Run in PowerShell:   powershell -ExecutionPolicy Bypass -File D:\RideME\start-rideme.ps1
  Keep the window open; closing it stops the site and the link.
  The link is a Cloudflare quick tunnel: it is new every time this script starts.
#>
$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$php = 'C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe'
$mysqlDir = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64'
$tunnel = 'C:\Users\suchona\rideme-tunnel\cloudflared.exe'
$log = Join-Path $env:TEMP 'rideme-tunnel.log'

if (-not (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue)) {
    Write-Host 'Starting MySQL...'
    Start-Process "$mysqlDir\bin\mysqld.exe" -ArgumentList "--defaults-file=`"$mysqlDir\my.ini`"" -WindowStyle Hidden
    while (-not (Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue)) { Start-Sleep 1 }
}

if (-not (Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue)) {
    Write-Host 'Starting the RideMe site...'
    Start-Process $php -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', '--port=8000' -WorkingDirectory $root -WindowStyle Hidden
    while (-not (Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue)) { Start-Sleep 1 }
}

# The scheduler lapses unanswered ride offers; the simulator keeps the demo drivers online and moving.
foreach ($command in 'schedule:work', 'rideme:simulate-drivers') {
    $running = Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match [regex]::Escape($command) }
    if (-not $running) { Start-Process $php -ArgumentList 'artisan', $command -WorkingDirectory $root -WindowStyle Hidden }
}

Remove-Item $log -ErrorAction SilentlyContinue
Write-Host 'Opening the public link...'
$proc = Start-Process $tunnel -ArgumentList 'tunnel', '--no-autoupdate', '--url', 'http://127.0.0.1:8000' -RedirectStandardError $log -WindowStyle Hidden -PassThru

$url = $null
for ($i = 0; $i -lt 60 -and -not $url; $i++) {
    Start-Sleep 1
    if (Test-Path $log) { $url = (Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -First 1).Matches.Value }
}
if (-not $url) { Write-Host 'Could not get a link. See' $log; exit 1 }

Write-Host ''
Write-Host "  Public link:  $url" -ForegroundColor Green
Write-Host "  Admin panel:  $url/admin"
Write-Host ''
Write-Host 'Press Ctrl+C or close this window to stop.'
try { Wait-Process -Id $proc.Id } finally { Stop-Process -Id $proc.Id -ErrorAction SilentlyContinue }
