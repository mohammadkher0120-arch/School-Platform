<#
.SYNOPSIS
  Starts the local development stack: the Laravel API, the queue worker, the scheduler and the Vite dev server.

.DESCRIPTION
  Each service runs as its own process. By default every one opens in its own PowerShell window, so its output
  stays visible and closing the window stops it. With -Background they run hidden and write to log files under
  backend/storage/logs (dev-*.log). A service whose port is already taken, or which is already running for this
  project, is skipped rather than started twice. -Stop ends every service this script starts.

.EXAMPLE
  .\start-dev.ps1               # four windows
  .\start-dev.ps1 -Background   # hidden, logs in backend\storage\logs
  .\start-dev.ps1 -Stop         # stop them all
  .\start-dev.ps1 -Background -ApiPort 8100 -WebPort 5180   # when 8000 or 5173 belong to another project
#>
[CmdletBinding()]
param(
    [switch]$Background,
    [switch]$Stop,
    # Other ports for a machine where 8000 or 5173 are taken by another project. The web server is pointed at the API
    # on its port, and the API's APP_URL follows it, so uploaded logos load from the right address.
    [int]$ApiPort = 8000,
    [int]$WebPort = 5173
)

$ErrorActionPreference = 'Stop'
$root = $PSScriptRoot
$backend = Join-Path $root 'backend'
$frontend = Join-Path $root 'frontend'
$logs = Join-Path $backend 'storage\logs'
$apiPort = $ApiPort
$webPort = $WebPort
$customPorts = ($apiPort -ne 8000) -or ($webPort -ne 5173)
if ($customPorts) {
    $env:NASAQ_API_TARGET = "http://127.0.0.1:$apiPort"
    $env:APP_URL = "http://127.0.0.1:$apiPort"
}
$shell = (Get-Process -Id $PID).Path

$artisan = Join-Path $backend 'artisan'
$services = @(
    @{ Name = 'api';      Dir = $backend;  Exe = 'php';     Args = @($artisan, 'serve', '--host=127.0.0.1', "--port=$apiPort"); Port = $apiPort; Match = "artisan serve*--port=$apiPort" },
    @{ Name = 'queue';    Dir = $backend;  Exe = 'php';     Args = @($artisan, 'queue:work');                                    Port = $null;    Match = 'artisan queue:work' },
    @{ Name = 'schedule'; Dir = $backend;  Exe = 'php';     Args = @($artisan, 'schedule:work');                                 Port = $null;    Match = 'artisan schedule:work' },
    @{ Name = 'web';      Dir = $frontend; Exe = 'npm.cmd'; Args = $(if ($webPort -eq 5173) { @('run', 'dev') } else { @('run', 'dev', '--', '--port', "$webPort") }); Port = $webPort; Match = $(if ($webPort -eq 5173) { 'vite.js' } else { "vite.js*--port $webPort" }); Exclude = $(if ($webPort -eq 5173) { '*--port*' } else { $null }) }
)

# This project's processes for a service: the command names the service and a path inside this working tree.
# The absolute artisan path above is what makes the PHP ones recognisable; a Vite started on another port is left alone.
function Get-ServiceProcess([hashtable]$service) {
    Get-CimInstance Win32_Process | Where-Object {
        $_.CommandLine -and $_.CommandLine -like "*$($service.Dir)*" -and $_.CommandLine -like "*$($service.Match)*" -and
        $_.CommandLine -notlike '*WindowTitle*' -and (-not $service.Exclude -or $_.CommandLine -notlike $service.Exclude)
    }
}

# The windows this script opened, found by their title.
function Get-ServiceWindow([hashtable]$service) {
    Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -and $_.CommandLine -like "*WindowTitle = 'nasaq $($service.Name)'*" }
}

function Get-PortOwner([int]$port) {
    $listener = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if (-not $listener) { return $null }
    Get-CimInstance Win32_Process -Filter "ProcessId=$($listener.OwningProcess)"
}

if ($Stop) {
    foreach ($service in $services) {
        $found = @(Get-ServiceWindow $service) + @(Get-ServiceProcess $service)
        if ($service.Port) {
            $owner = Get-PortOwner $service.Port
            if ($owner -and $owner.CommandLine -like "*$($service.Dir)*") { $found += $owner }
        }
        foreach ($process in ($found | Sort-Object ProcessId -Unique)) {
            & taskkill.exe /PID $process.ProcessId /T /F *> $null
            Write-Host ("stopped  {0,-9} pid {1}" -f $service.Name, $process.ProcessId)
        }
        if (-not $found) { Write-Host ("idle     {0}" -f $service.Name) }
    }
    return
}

foreach ($tool in @('php', 'npm.cmd')) {
    if (-not (Get-Command $tool -ErrorAction SilentlyContinue)) { throw "$tool is not on PATH." }
}
if (-not (Test-Path (Join-Path $frontend 'node_modules'))) {
    Write-Host 'Installing frontend packages (first run)...'
    Push-Location $frontend; try { & npm.cmd install } finally { Pop-Location }
}
New-Item -ItemType Directory -Force $logs | Out-Null

foreach ($service in $services) {
    if ($service.Port) {
        $owner = Get-PortOwner $service.Port
        if ($owner -and $owner.CommandLine -like "*$($service.Dir)*") {
            Write-Host ("running  {0,-9} (already started, pid {1})" -f $service.Name, $owner.ProcessId)
            continue
        }
        if ($owner) {
            Write-Warning ("{0}: port {1} is already in use by pid {2} ({3}). Skipped; stop that process first if it is not this project's." -f $service.Name, $service.Port, $owner.ProcessId, $owner.Name)
            continue
        }
    } elseif (Get-ServiceProcess $service) {
        Write-Host ("running  {0,-9} (already started)" -f $service.Name)
        continue
    }

    $command = "$($service.Exe) $(($service.Args | ForEach-Object { if ($_ -match '\s') { "'$_'" } else { $_ } }) -join ' ')"
    if ($Background) {
        $out = Join-Path $logs "dev-$($service.Name).log"
        $err = Join-Path $logs "dev-$($service.Name).err.log"
        $process = Start-Process -FilePath $service.Exe -ArgumentList $service.Args -WorkingDirectory $service.Dir `
            -WindowStyle Hidden -RedirectStandardOutput $out -RedirectStandardError $err -PassThru
    } else {
        $title = "nasaq $($service.Name)"
        $inner = "`$Host.UI.RawUI.WindowTitle = '$title'; Set-Location -LiteralPath '$($service.Dir)'; $command"
        $process = Start-Process -FilePath $shell -ArgumentList @('-NoExit', '-NoProfile', '-Command', $inner) `
            -WorkingDirectory $service.Dir -PassThru
    }
    Write-Host ("started  {0,-9} pid {1}  ->  {2}" -f $service.Name, $process.Id, $command)
}

# Wait until the API and the web server answer.
function Wait-Http([string]$url, [int]$seconds = 60) {
    $deadline = (Get-Date).AddSeconds($seconds)
    while ((Get-Date) -lt $deadline) {
        try {
            $response = Invoke-WebRequest -Uri $url -UseBasicParsing -TimeoutSec 5
            if ($response.StatusCode -lt 500) { return $true }
        } catch {
            if ($_.Exception.Response -and [int]$_.Exception.Response.StatusCode -lt 500) { return $true }
        }
        Start-Sleep -Milliseconds 700
    }
    return $false
}

$apiUp = Wait-Http "http://127.0.0.1:$apiPort/up"
$webUp = Wait-Http "http://localhost:$webPort/"
Write-Host ''
Write-Host ("API  http://127.0.0.1:{0}   {1}" -f $apiPort, $(if ($apiUp) { 'up' } else { 'NOT responding' }))
Write-Host ("Web  http://localhost:{0}/login   {1}" -f $webPort, $(if ($webUp) { 'up' } else { 'NOT responding' }))
if ($Background) { Write-Host "Logs $logs\dev-*.log" }
