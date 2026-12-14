param(
    [string]$DbHost = "127.0.0.1",
    [int]$Port = 3306,
    [string]$DbName = "e_kantin",
    [string]$DbUser = "root",
    [string]$DbPass = "",
    [string]$Mysqldump = "",
    [string]$OutputDir = "backups",
    [int]$Keep = 14
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot

# --- Cari mysqldump ---
if ($Mysqldump -eq "") {
    $candidates = @(
        "C:\xampp\mysql\bin\mysqldump.exe",
        "C:\laragon\bin\mysql\mysql-*\bin\mysqldump.exe"
    )
    foreach ($candidate in $candidates) {
        $found = Get-ChildItem $candidate -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($found) { $Mysqldump = $found.FullName; break }
    }
}
if ($Mysqldump -eq "" -or -not (Test-Path $Mysqldump)) {
    $cmd = Get-Command mysqldump -ErrorAction SilentlyContinue
    if ($cmd) { $Mysqldump = $cmd.Source }
}
if ($Mysqldump -eq "" -or -not (Test-Path $Mysqldump)) {
    throw "mysqldump tidak ditemukan. Tentukan path-nya dengan -Mysqldump 'C:\xampp\mysql\bin\mysqldump.exe'."
}

if ($DbName -notmatch '^[A-Za-z0-9_]+$' -or $DbUser -notmatch '^[A-Za-z0-9_]+$') {
    throw "Nama database/user hanya boleh huruf, angka, dan garis bawah."
}
if ($DbHost -notmatch '^[A-Za-z0-9_.\-]+$') {
    throw "Host database tidak valid."
}

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$outRoot = if ([IO.Path]::IsPathRooted($OutputDir)) { $OutputDir } else { Join-Path $root $OutputDir }
$workDir = Join-Path $outRoot "e-kantin-backup-$stamp"
New-Item -ItemType Directory -Force -Path $workDir | Out-Null

$dumpPath = Join-Path $workDir "database.sql"
$errPath = Join-Path $workDir "mysqldump.err"

Write-Host ""
Write-Host "=== Backup E-Kantin ===" -ForegroundColor Cyan
Write-Host "Database : $DbName @ ${DbHost}:$Port"
Write-Host "Tujuan   : $workDir"
Write-Host ""

# --- Dump database ---
$dumpArgs = @(
    "--host=$DbHost",
    "--port=$Port",
    "--user=$DbUser",
    "--default-character-set=utf8mb4",
    "--single-transaction",
    "--quick",
    "--routines",
    "--triggers",
    "--events",
    "--no-tablespaces",
    $DbName
)

$oldPassword = $env:MYSQL_PWD
$env:MYSQL_PWD = $DbPass
try {
    $process = Start-Process -FilePath $Mysqldump -ArgumentList $dumpArgs `
        -RedirectStandardOutput $dumpPath -RedirectStandardError $errPath `
        -NoNewWindow -Wait -PassThru
} finally {
    if ($null -eq $oldPassword) { Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue }
    else { $env:MYSQL_PWD = $oldPassword }
}

if ($process.ExitCode -ne 0) {
    $err = ""
    if (Test-Path $errPath) { $err = Get-Content $errPath -Raw }
    throw "mysqldump gagal (exit $($process.ExitCode)). $err"
}
Remove-Item $errPath -Force -ErrorAction SilentlyContinue
$dumpKb = [math]::Round(((Get-Item $dumpPath).Length / 1KB), 1)
Write-Host "Database : OK ($dumpKb KB)" -ForegroundColor Green

# --- Backup uploads ---
$uploadsDir = Join-Path $root 'uploads'
$uploadsZip = Join-Path $workDir 'uploads.zip'
if (Test-Path $uploadsDir) {
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $zipStream = [IO.File]::Open($uploadsZip, [IO.FileMode]::Create)
    $archive = New-Object IO.Compression.ZipArchive($zipStream, [IO.Compression.ZipArchiveMode]::Create)
    try {
        Get-ChildItem $uploadsDir -Recurse -File -Force | ForEach-Object {
            $relative = $_.FullName.Substring($uploadsDir.Length + 1).Replace('\', '/')
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $archive, $_.FullName, "uploads/$relative", [IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    } finally {
        $archive.Dispose()
        $zipStream.Dispose()
    }
    $uploadsKb = [math]::Round(((Get-Item $uploadsZip).Length / 1KB), 1)
    Write-Host "Uploads  : OK ($uploadsKb KB)" -ForegroundColor Green
} else {
    Write-Host "Uploads  : folder tidak ada, dilewati." -ForegroundColor Yellow
}

# --- Info ---
$info = @(
    "E-Kantin backup",
    "Waktu    : $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')",
    "Database : $DbName",
    "Host     : ${DbHost}:$Port",
    "Berisi   : database.sql, uploads.zip",
    "",
    "JANGAN simpan backup di folder publik/web root.",
    "Simpan juga salinan config.local.php secara terpisah dan aman."
)
Set-Content -Path (Join-Path $workDir 'INFO.txt') -Value $info -Encoding UTF8

# --- ZIP final ---
$finalZip = Join-Path $outRoot "e-kantin-backup-$stamp.zip"
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zipStream = [IO.File]::Open($finalZip, [IO.FileMode]::Create)
$archive = New-Object IO.Compression.ZipArchive($zipStream, [IO.Compression.ZipArchiveMode]::Create)
try {
    Get-ChildItem $workDir -Recurse -File -Force | ForEach-Object {
        $relative = $_.FullName.Substring($workDir.Length + 1).Replace('\', '/')
        [IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $archive, $_.FullName, $relative, [IO.Compression.CompressionLevel]::Optimal
        ) | Out-Null
    }
} finally {
    $archive.Dispose()
    $zipStream.Dispose()
}

Remove-Item $workDir -Recurse -Force -ErrorAction SilentlyContinue
$finalKb = [math]::Round(((Get-Item $finalZip).Length / 1KB), 1)

# --- Retensi ---
if ($Keep -gt 0) {
    Get-ChildItem $outRoot -Filter 'e-kantin-backup-*.zip' |
        Sort-Object LastWriteTime -Descending |
        Select-Object -Skip $Keep |
        ForEach-Object {
            Remove-Item $_.FullName -Force -ErrorAction SilentlyContinue
            Write-Host "Hapus backup lama: $($_.Name)" -ForegroundColor DarkGray
        }
}

Write-Host ""
Write-Host "=== Selesai ===" -ForegroundColor Green
Write-Host "File backup: $finalZip ($finalKb KB)"
Write-Host "Simpan file ini di luar server/web root, dan uji restore secara berkala."
Write-Host ""
