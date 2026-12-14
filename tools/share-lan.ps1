param(
    [int]$Port = 8080,
    [switch]$NoFirewall
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$infoFile = Join-Path $env:TEMP 'ekantin-server.json'
$serveScript = Join-Path $PSScriptRoot 'serve-edge.ps1'
$stopScript = Join-Path $PSScriptRoot 'stop-server.ps1'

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

function Test-Admin {
    $id = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = [Security.Principal.WindowsPrincipal]::new($id)
    return $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
}

# --- Pastikan server berjalan dalam mode LAN (0.0.0.0) ---
$info = Get-Info
$alive = $false
if ($info) { $alive = Test-HttpReady ("http://127.0.0.1:" + $info.port + "/index.php") }

if ($alive -and $info.bind -ne '0.0.0.0') {
    Write-Host 'Server sedang berjalan mode lokal saja. Menyalakan ulang dalam mode LAN...'
    & powershell -NoProfile -ExecutionPolicy Bypass -File $stopScript | Out-Null
    $alive = $false
}

if (-not $alive) {
    & powershell -NoProfile -ExecutionPolicy Bypass -File $serveScript -Lan -Port $Port -NoBrowser
    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
}

$info = Get-Info
if (-not $info) {
    Write-Host 'Server gagal dijalankan.' -ForegroundColor Red
    exit 1
}

$lanIp = Get-LanIp
if ($lanIp -eq '127.0.0.1') {
    Write-Host 'IP LAN tidak terdeteksi. Pastikan komputer terhubung ke Wi-Fi/LAN.' -ForegroundColor Yellow
}
$shareUrl = "http://${lanIp}:$($info.port)/"

# --- Izinkan php.exe di Windows Firewall (dibutuhkan agar perangkat lain bisa masuk) ---
$ruleName = 'E-Kantin Server (PHP)'
$firewallOk = $false
if (-not $NoFirewall) {
    try {
        $existing = netsh advfirewall firewall show rule name="$ruleName" 2>&1
        if ($LASTEXITCODE -eq 0) {
            $firewallOk = $true
        }
    } catch { }

    if (-not $firewallOk -and $info.php) {
        Write-Host 'Menambahkan aturan Windows Firewall untuk php.exe...'
        $netshArgs = @(
            'advfirewall', 'firewall', 'add', 'rule',
            'name=' + $ruleName,
            'dir=in', 'action=allow',
            'program=' + $info.php,
            'enable=yes', 'profile=private,domain'
        )
        try {
            if (Test-Admin) {
                & netsh @netshArgs | Out-Null
            } else {
                Write-Host 'Windows akan meminta izin Administrator sebentar...'
                $argString = ($netshArgs | ForEach-Object { if ($_ -match '\s') { '"' + $_ + '"' } else { $_ } }) -join ' '
                Start-Process -FilePath 'netsh.exe' -ArgumentList $argString -Verb RunAs -Wait -WindowStyle Hidden
            }
            $check = netsh advfirewall firewall show rule name="$ruleName" 2>&1
            $firewallOk = ($LASTEXITCODE -eq 0)
        } catch {
            $firewallOk = $false
        }
    }
}

if (-not $firewallOk) {
    Write-Host 'Catatan: aturan firewall belum bisa ditambahkan otomatis.' -ForegroundColor Yellow
    Write-Host 'Jika perangkat lain tidak bisa membuka link, izinkan php.exe saat Windows Firewall bertanya,' -ForegroundColor Yellow
    Write-Host 'atau jalankan bagikan-lan.bat sebagai Administrator.' -ForegroundColor Yellow
}

# --- Tampilkan & salin link ---
try { Set-Clipboard -Value $shareUrl } catch { }

Write-Host ''
Write-Host '================================================================' -ForegroundColor Cyan
Write-Host ' LINK LAN E-KANTIN (satu Wi-Fi / jaringan yang sama)' -ForegroundColor Cyan
Write-Host ''
Write-Host "   $shareUrl" -ForegroundColor Green
Write-Host ''
Write-Host ' Link sudah disalin ke clipboard. Kirim ke perangkat lain,'
Write-Host ' lalu buka dengan Edge di perangkat tersebut.'
Write-Host ''
Write-Host ' Syarat: perangkat terhubung ke Wi-Fi yang sama dan server'
Write-Host ' (jendela "E-Kantin Server") tetap terbuka.'
Write-Host '================================================================' -ForegroundColor Cyan
Write-Host ''
