param(
    [string]$OutputDir = "dist",
    [switch]$SkipZip,
    [switch]$IncludeDemo
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$stage = Join-Path $root (Join-Path $OutputDir "e-kantin-$stamp")

if (Test-Path $stage) {
    Remove-Item $stage -Recurse -Force
}
New-Item -ItemType Directory -Force -Path $stage | Out-Null

function Copy-One([string]$relative) {
    $src = Join-Path $root $relative
    if (Test-Path $src) {
        $dest = Join-Path $stage $relative
        $destDir = Split-Path -Parent $dest
        if (-not (Test-Path $destDir)) { New-Item -ItemType Directory -Force -Path $destDir | Out-Null }
        Copy-Item $src $dest -Force
    }
}

# File root yang ikut rilis
$rootFiles = @(
    '.htaccess',
    'index.php',
    'login.php',
    'register.php',
    'daftar-kantin.php',
    'logout.php',
    'keranjang.php',
    'pesanan.php',
    'akun.php',
    'config.php',
    'config.local.example.php',
    'database.sql',
    'README.md',
    'PRODUCTION_CHECKLIST.md'
)
foreach ($file in $rootFiles) { Copy-One $file }
if ($IncludeDemo) { Copy-One 'database.demo.sql' }

# Folder aplikasi
$appDirs = @('includes', 'admin', 'kantin', 'assets', 'deploy')
foreach ($dir in $appDirs) {
    $src = Join-Path $root $dir
    if (Test-Path $src) {
        Copy-Item $src (Join-Path $stage $dir) -Recurse -Force
    }
}

# Tools: hanya yang aman/berguna di server
$toolsStage = Join-Path $stage 'tools'
New-Item -ItemType Directory -Force -Path $toolsStage | Out-Null
$toolFiles = @(
    '.htaccess',
    'migrate.php',
    'create-admin.php',
    'remove-demo.php',
    'expire-orders.php',
    'disable-2fa.php',
    'login-digest.php',
    'setup-production.php'
)
foreach ($file in $toolFiles) {
    $src = Join-Path $root (Join-Path 'tools' $file)
    if (Test-Path $src) { Copy-Item $src $toolsStage -Force }
}

# Uploads: struktur + proteksi, tanpa gambar pengguna
$uploadsStage = Join-Path $stage 'uploads'
$menuStage = Join-Path $uploadsStage 'menu'
New-Item -ItemType Directory -Force -Path $menuStage | Out-Null
Copy-One 'uploads\.htaccess'
if (Test-Path (Join-Path $root 'uploads\menu\.htaccess')) {
    Copy-Item (Join-Path $root 'uploads\menu\.htaccess') $menuStage -Force
}

# Jangan pernah mengirim config lokal / data sensitif
$forbidden = @('config.local.php', 'database.demo.sql', 'backup-mockup', '.vscode', 'dist', 'backups')
foreach ($name in $forbidden) {
    if ([IO.Path]::GetFileName($name) -eq $name) {
        Get-ChildItem $stage -Recurse -Force -ErrorAction SilentlyContinue |
            Where-Object { $_.Name -eq $name } |
            ForEach-Object { Remove-Item $_.FullName -Recurse -Force -ErrorAction SilentlyContinue }
    }
}

$fileCount = (Get-ChildItem $stage -Recurse -File | Measure-Object).Count
$sizeKb = [math]::Round(((Get-ChildItem $stage -Recurse -File | Measure-Object Length -Sum).Sum / 1KB), 1)

Write-Host ""
Write-Host "=== Paket rilis dibuat ===" -ForegroundColor Green
Write-Host "Folder : $stage"
Write-Host "File   : $fileCount ($sizeKb KB)"
Write-Host ""
Write-Host "Tidak diikutkan: cloudflared.exe, share-*.ps1, serve-edge.ps1, stop-server.ps1,"
Write-Host "                 launcher .bat, router.php, .vscode, backup-mockup, config.local.php,"
Write-Host "                 database.demo.sql, gambar uploads, LAPORAN_*."

if (-not $SkipZip) {
    $zip = Join-Path $root (Join-Path $OutputDir "e-kantin-$stamp.zip")
    if (Test-Path $zip) { Remove-Item $zip -Force }

    # Buat ZIP manual agar separator selalu '/' (kompatibel unzip di Linux).
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zipStream = [IO.File]::Open($zip, [IO.FileMode]::Create)
    $archive = New-Object IO.Compression.ZipArchive($zipStream, [IO.Compression.ZipArchiveMode]::Create)
    try {
        Get-ChildItem $stage -Recurse -File | ForEach-Object {
            $relative = $_.FullName.Substring($stage.Length + 1).Replace('\', '/')
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $archive, $_.FullName, $relative, [IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    } finally {
        $archive.Dispose()
        $zipStream.Dispose()
    }

    $zipKb = [math]::Round(((Get-Item $zip).Length / 1KB), 1)
    Write-Host ""
    Write-Host "ZIP    : $zip ($zipKb KB)" -ForegroundColor Green
}

Write-Host ""
Write-Host "Langkah upload:" -ForegroundColor Cyan
Write-Host "1. Ekstrak ke folder web hosting (di luar/public_html sesuai panel)."
Write-Host "2. Jalankan: php tools/setup-production.php"
Write-Host "3. Ikuti PRODUCTION_CHECKLIST.md."
Write-Host ""
