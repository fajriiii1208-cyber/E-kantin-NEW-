param(
    [int]$Port = 8080
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$infoFile = Join-Path $env:TEMP 'ekantin-server.json'
$tunnelFile = Join-Path $env:TEMP 'ekantin-tunnel.json'
$tunnelLog = Join-Path $env:TEMP 'ekantin-tunnel.log'
$cloudflared = Join-Path $PSScriptRoot 'cloudflared.exe'
$serveScript = Join-Path $PSScriptRoot 'serve-edge.ps1'
$tunnelConsole = Join-Path $PSScriptRoot 'tunnel-console.bat'

function Get-Info {
    if (-not (Test-Path $infoFile)) { return $null }
    try { return (Get-Content $infoFile -Raw | ConvertFrom-Json) } catch { return $null }
}

function Test-HttpReady([string]$u) {
    try {
        $r = Invoke-WebRequest -Uri $u -UseBasicParsing -TimeoutSec 2
        return ($r.StatusCode -ge 200 -and $r.StatusCode -lt 500)
    } catch {
        return $false
    }
}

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

# --- Pastikan server lokal berjalan ---
$info = Get-Info
$alive = $false
if ($info) { $alive = Test-HttpReady ("http://127.0.0.1:" + $info.port + "/index.php") }

if (-not $alive) {
    Write-Host 'Menyalakan server E-Kantin...'
    & powershell -NoProfile -ExecutionPolicy Bypass -File $serveScript -Port $Port -NoBrowser
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
    $info = Get-Info
}

if (-not $info) {
    Write-Host 'Server lokal gagal dijalankan.' -ForegroundColor Red
    exit 1
}
$localPort = $info.port

# --- Siapkan cloudflared ---
if (-not (Test-Path $cloudflared)) {
    $fromPath = Get-Command cloudflared -ErrorAction SilentlyContinue
    if ($fromPath) { $cloudflared = $fromPath.Source }
}

if (-not (Test-Path $cloudflared)) {
    $arch = if ($env:PROCESSOR_ARCHITECTURE -eq 'ARM64') { 'arm64' } else { 'amd64' }
    $downloadUrl = "https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-$arch.exe"
    Write-Host 'Cloudflare Tunnel (cloudflared) belum ada. Mengunduh sekali saja...'
    Write-Host "Sumber: $downloadUrl"
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
        Invoke-WebRequest -Uri $downloadUrl -OutFile $cloudflared -UseBasicParsing
    } catch {
        Write-Host ''
        Write-Host 'Gagal mengunduh cloudflared.' -ForegroundColor Red
        Write-Host "Unduh manual dari: $downloadUrl" -ForegroundColor Yellow
        Write-Host "lalu simpan sebagai: $cloudflared" -ForegroundColor Yellow
        exit 1
    }
}

# --- Hentikan tunnel lama jika masih ada ---
if (Test-Path $tunnelFile) {
    try {
        $oldTunnel = Get-Content $tunnelFile -Raw | ConvertFrom-Json
        if ($oldTunnel.pid) { Stop-Process -Id $oldTunnel.pid -Force -ErrorAction SilentlyContinue }
    } catch { }
    Remove-Item $tunnelFile -Force -ErrorAction SilentlyContinue
}
Get-CimInstance Win32_Process -Filter "Name = 'cloudflared.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.ExecutablePath -eq $cloudflared } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }

# --- Pilih port untuk metrics cloudflared ---
$metricsPort = 0
for ($p = 20245; $p -le 20260; $p++) {
    if (Test-PortFree $p) { $metricsPort = $p; break }
}
if (-not $metricsPort) { $metricsPort = 20245 }

Remove-Item $tunnelLog -Force -ErrorAction SilentlyContinue

Write-Host 'Membuat link publik (butuh internet, tunggu sebentar)...'
$tunnelProc = Start-Process -FilePath $tunnelConsole `
    -ArgumentList @($localPort, $metricsPort, $tunnelLog) `
    -WorkingDirectory $root `
    -PassThru

# --- Ambil URL dari metrics server cloudflared ---
$publicUrl = $null
for ($i = 0; $i -lt 120; $i++) {
    Start-Sleep -Milliseconds 500

    try {
        $q = Invoke-WebRequest -Uri "http://127.0.0.1:$metricsPort/quicktunnel" -UseBasicParsing -TimeoutSec 2
        $hostname = ($q.Content | ConvertFrom-Json).hostname
        if ($hostname) { $publicUrl = "https://$hostname"; break }
    } catch { }

    # Cadangan: baca dari log cloudflared
    if (Test-Path $tunnelLog) {
        try {
            $text = Get-Content $tunnelLog -Raw -ErrorAction SilentlyContinue
            if ($text) {
                $m = [regex]::Match($text, 'https://[a-z0-9-]+\.trycloudflare\.com')
                if ($m.Success) { $publicUrl = $m.Value; break }
            }
        } catch { }
    }

    if ($tunnelProc.HasExited) { break }
}

if (-not $publicUrl) {
    Stop-Process -Id $tunnelProc.Id -Force -ErrorAction SilentlyContinue
    Write-Host 'Gagal membuat link publik.' -ForegroundColor Red
    if (Test-Path $tunnelLog) {
        Write-Host "--- $tunnelLog ---" -ForegroundColor Yellow
        Get-Content $tunnelLog -Tail 20 | ForEach-Object { Write-Host $_ }
    }
    Write-Host 'Cek koneksi internet, lalu coba lagi.' -ForegroundColor Yellow
    exit 1
}

$tunnelInfo = [ordered]@{
    pid         = $tunnelProc.Id
    url         = $publicUrl
    localPort   = $localPort
    metricsPort = $metricsPort
    startedAt   = (Get-Date).ToString('s')
}
$tunnelInfo | ConvertTo-Json | Set-Content -Path $tunnelFile -Encoding UTF8

try { Set-Clipboard -Value $publicUrl } catch { }

Write-Host ''
Write-Host '================================================================' -ForegroundColor Cyan
Write-Host ' LINK PUBLIK E-KANTIN (bisa dibuka dari mana saja)' -ForegroundColor Cyan
Write-Host ''
Write-Host "   $publicUrl" -ForegroundColor Green
Write-Host ''
Write-Host ' Link sudah disalin ke clipboard. Siapa pun yang punya link'
Write-Host ' ini bisa membukanya lewat Edge/Chrome di internet.'
Write-Host ''
Write-Host ' PENTING:'
Write-Host ' - Link aktif selama jendela "E-Kantin Server" dan'
Write-Host '   "E-Kantin Tunnel" terbuka serta komputer online.'
Write-Host ' - Link berubah setiap kali dijalankan ulang.'
Write-Host ' - Ganti password akun demo sebelum membagikan link.'
Write-Host ' - Matikan dengan hentikan-server.bat setelah selesai.'
Write-Host '================================================================' -ForegroundColor Cyan
Write-Host ''
