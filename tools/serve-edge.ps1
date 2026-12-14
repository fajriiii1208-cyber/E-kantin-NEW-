param(
    [int]$Port = 8080,
    [switch]$Lan,
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Stop'

# Folder proyek = satu tingkat di atas folder tools
$root = Split-Path -Parent $PSScriptRoot
$infoFile = Join-Path $env:TEMP 'ekantin-server.json'

function Test-PortFree([int]$p) {
    try {
        $listener = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $p)
        $listener.Start()
        $listener.Stop()
        return $true
    } catch {
        return $false
    }
}

function Test-HttpReady([string]$u) {
    try {
        $r = Invoke-WebRequest -Uri $u -UseBasicParsing -TimeoutSec 2
        return ($r.StatusCode -ge 200 -and $r.StatusCode -lt 500)
    } catch {
        return $false
    }
}

function Get-LanIp {
    try {
        $adapters = Get-NetAdapter -Physical -ErrorAction Stop |
            Where-Object { $_.Status -eq 'Up' } |
            Sort-Object ifIndex
        foreach ($a in $adapters) {
            $ip = Get-NetIPAddress -InterfaceIndex $a.ifIndex -AddressFamily IPv4 -ErrorAction SilentlyContinue |
                Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
                Select-Object -First 1
            if ($ip) { return $ip.IPAddress }
        }
    } catch { }

    # Cadangan: ambil alamat privat yang aktif
    try {
        $private = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction Stop |
            Where-Object {
                $_.IPAddress -match '^10\.' -or
                $_.IPAddress -match '^192\.168\.' -or
                $_.IPAddress -match '^172\.(1[6-9]|2[0-9]|3[0-1])\.'
            } |
            Select-Object -First 1
        if ($private) { return $private.IPAddress }
    } catch { }

    return '127.0.0.1'
}

function Open-InEdge([string]$u) {
    $edgeCandidates = @(
        (Join-Path $env:ProgramFiles 'Microsoft\Edge\Application\msedge.exe'),
        (Join-Path ${env:ProgramFiles(x86)} 'Microsoft\Edge\Application\msedge.exe'),
        (Join-Path $env:LOCALAPPDATA 'Microsoft\Edge\Application\msedge.exe')
    )
    foreach ($edge in $edgeCandidates) {
        if ($edge -and (Test-Path $edge)) {
            Start-Process -FilePath $edge -ArgumentList @('--new-window', $u) | Out-Null
            return $true
        }
    }
    Write-Warning 'Microsoft Edge tidak ditemukan. Membuka dengan browser default.'
    Start-Process $u | Out-Null
    return $false
}

function Get-SavedInfo {
    if (-not (Test-Path $infoFile)) { return $null }
    try { return (Get-Content $infoFile -Raw | ConvertFrom-Json) } catch { return $null }
}

function Test-ServerAlive($info) {
    if (-not $info) { return $false }
    if ($info.pid) {
        $p = Get-Process -Id $info.pid -ErrorAction SilentlyContinue
        if ($p -and -not $p.HasExited) { return $true }
    }
    return (Test-HttpReady ("http://127.0.0.1:" + $info.port + "/index.php"))
}

# --- 1. Jika server E-Kantin sudah berjalan, langsung buka Edge ---
$saved = Get-SavedInfo
if (Test-ServerAlive $saved) {
    Write-Host "Server E-Kantin sudah berjalan di $($saved.display)" -ForegroundColor Green
    if (-not $NoBrowser) { Open-InEdge $saved.url | Out-Null }
    exit 0
}
if (Test-Path $infoFile) { Remove-Item $infoFile -Force -ErrorAction SilentlyContinue }

# --- 2. Cari php.exe (XAMPP/Laragon/WAMP/PATH) ---
$php = $null
$candidates = @()
if ($env:PHP_EXE) { $candidates += $env:PHP_EXE }
$candidates += @(
    'C:\xampp\php\php.exe',
    'C:\laragon\bin\php\php.exe'
)
foreach ($g in @('C:\laragon\bin\php\php-*\php.exe', 'C:\wamp64\bin\php\php*\php.exe', 'C:\wamp\bin\php\php*\php.exe')) {
    $candidates += (Get-ChildItem $g -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | ForEach-Object { $_.FullName })
}
$pathPhp = Get-Command php -ErrorAction SilentlyContinue
if ($pathPhp) { $candidates += $pathPhp.Source }

foreach ($c in $candidates) {
    if ($c -and (Test-Path $c)) { $php = $c; break }
}

if (-not $php) {
    Write-Host 'PHP tidak ditemukan.' -ForegroundColor Red
    Write-Host 'Pastikan XAMPP terpasang (C:\xampp\php\php.exe) atau tambahkan php ke PATH.'
    exit 1
}

$versionLine = (& $php --version 2>&1 | Select-Object -First 1)
Write-Host "PHP  : $php"
Write-Host "Info : $versionLine"

# --- 3. Cek MySQL (aplikasi butuh MySQL untuk database) ---
$mysqlUp = $false
try {
    $client = [System.Net.Sockets.TcpClient]::new()
    $task = $client.ConnectAsync('127.0.0.1', 3306)
    if ($task.Wait(800)) { $mysqlUp = $true }
    $client.Close()
} catch { }
if ($mysqlUp) {
    Write-Host 'MySQL: berjalan di 127.0.0.1:3306' -ForegroundColor Green
} else {
    Write-Warning 'MySQL tidak terdeteksi di 127.0.0.1:3306. Jalankan MySQL dari XAMPP Control Panel agar database bisa dipakai.'
}

# --- 4. Tentukan port ---
$bindHost = if ($Lan) { '0.0.0.0' } else { '127.0.0.1' }
$chosenPort = $Port
if (-not (Test-PortFree $chosenPort)) {
    if ($PSBoundParameters.ContainsKey('Port')) {
        Write-Host "Port $chosenPort sedang dipakai. Pilih port lain, misalnya: jalankan-edge.bat -Port 8090" -ForegroundColor Red
        exit 1
    }
    $chosenPort = 0
    for ($p = 8080; $p -le 8099; $p++) {
        if (Test-PortFree $p) { $chosenPort = $p; break }
    }
    if (-not $chosenPort) {
        Write-Host 'Tidak ada port kosong di rentang 8080-8099.' -ForegroundColor Red
        exit 1
    }
}

$localUrl = "http://127.0.0.1:$chosenPort/"
$displayHost = if ($Lan) { Get-LanIp } else { '127.0.0.1' }
$displayUrl = "http://${displayHost}:$chosenPort/"

# --- 5. Jalankan server di jendela konsol tersendiri ---
$consoleScript = Join-Path $PSScriptRoot 'server-console.bat'
try {
    $proc = Start-Process -FilePath $consoleScript `
        -ArgumentList @($bindHost, "$chosenPort", ('"' + $php + '"')) `
        -WorkingDirectory $root `
        -PassThru
} catch {
    Write-Host "Gagal menjalankan server PHP: $($_.Exception.Message)" -ForegroundColor Red
    exit 1
}

$ready = $false
for ($i = 0; $i -lt 60; $i++) {
    Start-Sleep -Milliseconds 250
    if (Test-HttpReady "http://127.0.0.1:$chosenPort/index.php") { $ready = $true; break }
    if ($proc.HasExited) { break }
}

if (-not $ready) {
    Write-Host 'Server PHP gagal merespons. Periksa jendela "E-Kantin Server" untuk detail.' -ForegroundColor Red
    Stop-Process -Id $proc.Id -Force -ErrorAction SilentlyContinue
    exit 1
}

# --- 6. Simpan info server & buka Edge ---
$info = [ordered]@{
    pid       = $proc.Id
    port      = $chosenPort
    url       = $localUrl
    display   = $displayUrl
    bind      = $bindHost
    lan       = [bool]$Lan
    root      = $root
    php       = $php
    startedAt = (Get-Date).ToString('s')
}
$info | ConvertTo-Json | Set-Content -Path $infoFile -Encoding UTF8

Write-Host ''
Write-Host 'E-Kantin siap diakses.' -ForegroundColor Green
Write-Host "URL   : $displayUrl"
if ($Lan) {
    Write-Host 'Mode LAN aktif: perangkat lain di jaringan yang sama bisa membuka URL di atas lewat Edge.'
}
Write-Host 'Server: jendela "E-Kantin Server" (tutup jendela itu untuk menghentikan server)'
Write-Host 'Stop  : atau jalankan hentikan-server.bat'
Write-Host ''

if (-not $NoBrowser) {
    Open-InEdge $localUrl | Out-Null
}
