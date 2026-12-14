$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$infoFile = Join-Path $env:TEMP 'ekantin-server.json'
$tunnelFile = Join-Path $env:TEMP 'ekantin-tunnel.json'
$stopped = $false

# --- Hentikan tunnel publik (cloudflared) ---
if (Test-Path $tunnelFile) {
    try {
        $tunnel = Get-Content $tunnelFile -Raw | ConvertFrom-Json
        if ($tunnel.pid) {
            $tp = Get-Process -Id $tunnel.pid -ErrorAction SilentlyContinue
            if ($tp) {
                Stop-Process -Id $tunnel.pid -Force -ErrorAction SilentlyContinue
                Write-Host "Link publik dihentikan (PID $($tunnel.pid))." -ForegroundColor Green
                $stopped = $true
            }
        }
    } catch {
        Write-Warning "Gagal membaca info tunnel: $($_.Exception.Message)"
    }
    Remove-Item $tunnelFile -Force -ErrorAction SilentlyContinue
}

$cloudflaredExe = Join-Path $PSScriptRoot 'cloudflared.exe'
Get-CimInstance Win32_Process -Filter "Name = 'cloudflared.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.ExecutablePath -eq $cloudflaredExe } |
    ForEach-Object {
        Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue
        Write-Host "Proses cloudflared sisa dihentikan (PID $($_.ProcessId))." -ForegroundColor Yellow
        $stopped = $true
    }

# --- Hentikan server lokal ---
if (Test-Path $infoFile) {
    try {
        $info = Get-Content $infoFile -Raw | ConvertFrom-Json
        if ($info.pid) {
            $proc = Get-Process -Id $info.pid -ErrorAction SilentlyContinue
            if ($proc) {
                Stop-Process -Id $info.pid -Force -ErrorAction SilentlyContinue
                Write-Host "Server E-Kantin dihentikan (PID $($info.pid), port $($info.port))." -ForegroundColor Green
                $stopped = $true
            }
        }
    } catch {
        Write-Warning "Gagal membaca info server: $($_.Exception.Message)"
    }
    Remove-Item $infoFile -Force -ErrorAction SilentlyContinue
}

# Bersihkan proses php -S yang mungkin tertinggal untuk folder proyek ini
$escapedRoot = [regex]::Escape($root)
$leftover = Get-CimInstance Win32_Process -Filter "Name = 'php.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.CommandLine -match '-S\s+\S+:\d+' -and $_.CommandLine -match $escapedRoot }
foreach ($p in $leftover) {
    Stop-Process -Id $p.ProcessId -Force -ErrorAction SilentlyContinue
    Write-Host "Proses PHP sisa dihentikan (PID $($p.ProcessId))." -ForegroundColor Yellow
    $stopped = $true
}

if (-not $stopped) {
    Write-Host 'Tidak ada server E-Kantin yang sedang berjalan.'
}

exit 0
