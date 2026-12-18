param(
    [int]$Port = 8001,
    [switch]$StopServer
)

$ErrorActionPreference = 'Stop'

# Pindah ke folder project (tempat file ini berada)
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $root

$base   = "http://127.0.0.1:$Port/api"
$appUrl = "http://127.0.0.1:$Port"
$accept = @{ Accept = 'application/json' }
$log    = New-Object System.Collections.Generic.List[string]
$script:passed = 0
$script:failed = 0
$script:no = 0

function Write-Line([string]$Text, [string]$Color = 'Gray') {
    Write-Host $Text -ForegroundColor $Color
    $log.Add($Text)
}

function Test-PortOpen([string]$HostName, [int]$PortNumber) {
    try {
        $client = New-Object System.Net.Sockets.TcpClient
        $iar = $client.BeginConnect($HostName, $PortNumber, $null, $null)
        $ok = $iar.AsyncWaitHandle.WaitOne(1000, $false)
        if ($ok) { $client.EndConnect($iar) }
        $client.Close()
        return $ok
    } catch {
        return $false
    }
}

function Call-Api {
    param([string]$Method, [string]$Path, [hashtable]$Headers, [string]$Body)
    $params = @{
        Method          = $Method
        Uri             = "$base$Path"
        Headers         = $Headers
        UseBasicParsing = $true
        TimeoutSec      = 20
    }
    if ($Body) {
        $params.ContentType = 'application/json; charset=utf-8'
        $params.Body = [System.Text.Encoding]::UTF8.GetBytes($Body)
    }
    try {
        $r = Invoke-WebRequest @params
        $text = $r.Content
        if ($text -is [byte[]]) { $text = [System.Text.Encoding]::UTF8.GetString($text) }
        return [pscustomobject]@{ Status = [int]$r.StatusCode; Body = [string]$text }
    } catch {
        $resp = $_.Exception.Response
        if ($resp) {
            $sr = New-Object System.IO.StreamReader($resp.GetResponseStream())
            return [pscustomobject]@{ Status = [int]$resp.StatusCode; Body = $sr.ReadToEnd() }
        }
        return [pscustomobject]@{ Status = 0; Body = $_.Exception.Message }
    }
}

function To-JsonBody($Hashtable) {
    return ($Hashtable | ConvertTo-Json -Compress)
}

function Test-Case {
    param([string]$Name, [int]$Expected, $Res, [bool]$ExtraOk = $true, [string]$Note = '')
    $script:no++
    $ok = ($Res.Status -eq $Expected) -and $ExtraOk
    if ($ok) {
        $script:passed++
        $tag = 'LULUS'
        $color = 'Green'
    } else {
        $script:failed++
        $tag = 'GAGAL'
        $color = 'Red'
    }
    $body = $Res.Body -replace '\d+\|[A-Za-z0-9]{20,}', '[token-disembunyikan]'
    if ($body.Length -gt 200) { $body = $body.Substring(0, 200) + '...' }
    $line = ('{0,2}. [{1}] {2} -> HTTP {3} (harus {4})' -f $script:no, $tag, $Name, $Res.Status, $Expected)
    Write-Line $line $color
    Write-Line ("     " + $body) 'DarkGray'
    if ($Note) { Write-Line ("     " + $Note) 'DarkGray' }
}

Write-Line '================================================================' 'Cyan'
Write-Line '  TES REST API E-KANTIN - MODUL MENU (LARAVEL + SANCTUM)' 'Cyan'
Write-Line ('  Waktu: ' + (Get-Date -Format 'yyyy-MM-dd HH:mm:ss')) 'Cyan'
Write-Line '================================================================' 'Cyan'

# --- 1. Pastikan PHP tersedia ---
$php = Get-Command php -ErrorAction SilentlyContinue
if (-not $php) {
    Write-Line 'PHP tidak ditemukan di PATH. Pastikan PHP/XAMPP terpasang.' 'Red'
    exit 1
}
if (-not (Test-Path (Join-Path $root 'artisan'))) {
    Write-Line 'File artisan tidak ditemukan. Pastikan script ini ada di folder api-laravel.' 'Red'
    exit 1
}

# --- 2. Perbaiki atribut ReadOnly bawaan OneDrive ---
try {
    & attrib.exe -R (Join-Path $root 'bootstrap\cache') /S /D 2>$null | Out-Null
    & attrib.exe -R (Join-Path $root 'storage') /S /D 2>$null | Out-Null
    Write-Line '[OK] Atribut ReadOnly folder cache/storage sudah dirapikan.' 'Green'
} catch {
    Write-Line '[INFO] Gagal merapikan atribut ReadOnly (lanjut saja).' 'Yellow'
}

# --- 3. Pastikan MySQL E-Kantin (port 3307) jalan ---
if (Test-PortOpen '127.0.0.1' 3307) {
    Write-Line '[OK] MySQL E-Kantin sudah jalan di 127.0.0.1:3307.' 'Green'
} else {
    $mysqlExe = 'C:\xampp\mysql\bin\mysqld.exe'
    $myIni = 'C:\xampp\mysql\bin\my.ini'
    if (Test-Path $mysqlExe) {
        Write-Line '[..] MySQL belum jalan, mencoba menyalakan XAMPP MySQL...' 'Yellow'
        Start-Process -FilePath $mysqlExe -ArgumentList @("--defaults-file=$myIni") `
            -WorkingDirectory 'C:\xampp\mysql\bin' -WindowStyle Hidden | Out-Null
        for ($i = 0; $i -lt 20; $i++) {
            Start-Sleep -Milliseconds 700
            if (Test-PortOpen '127.0.0.1' 3307) { break }
        }
    }
    if (Test-PortOpen '127.0.0.1' 3307) {
        Write-Line '[OK] MySQL E-Kantin berhasil dinyalakan di 127.0.0.1:3307.' 'Green'
    } else {
        Write-Line '[GAGAL] MySQL E-Kantin tidak jalan di port 3307.' 'Red'
        Write-Line '        Nyalakan MySQL di XAMPP Control Panel, lalu jalankan script ini lagi.' 'Red'
        exit 1
    }
}

# --- 4. Nyalakan server Laravel kalau belum jalan ---
$serverProc = $null
$alreadyRunning = $false
try {
    $probe = Invoke-WebRequest -Uri $appUrl -UseBasicParsing -TimeoutSec 3
    if ($probe.StatusCode -eq 200) { $alreadyRunning = $true }
} catch { }

if ($alreadyRunning) {
    Write-Line ("[OK] Server sudah jalan di " + $appUrl + " (dipakai yang ada).") 'Green'
} else {
    Write-Line "[..] Menyalakan server: php artisan serve --port=$Port ..." 'Yellow'
    $outLog = Join-Path $env:TEMP 'ekantin-api-serve-out.log'
    $errLog = Join-Path $env:TEMP 'ekantin-api-serve-err.log'
    $serverProc = Start-Process -FilePath 'php' `
        -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', "--port=$Port") `
        -WorkingDirectory $root -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $outLog -RedirectStandardError $errLog

    $siap = $false
    for ($i = 0; $i -lt 25; $i++) {
        Start-Sleep -Milliseconds 800
        try {
            $probe = Invoke-WebRequest -Uri $appUrl -UseBasicParsing -TimeoutSec 3
            if ($probe.StatusCode -eq 200) { $siap = $true; break }
        } catch { }
    }
    if ($siap) {
        Write-Line ("[OK] Server jalan di " + $appUrl + " (PID " + $serverProc.Id + ')') 'Green'
    } else {
        Write-Line '[GAGAL] Server tidak merespons dalam 20 detik.' 'Red'
        if (Test-Path $errLog) { Get-Content $errLog | Select-Object -Last 10 | ForEach-Object { Write-Line $_ 'Red' } }
        exit 1
    }
}

# --- 5. Jalankan skenario tes ---
$email = 'api.uji.' + (Get-Date -Format 'yyyyMMddHHmmss') + '@ekantin.test'
$pass  = 'password123'

Write-Line ''
Write-Line ("Base URL : " + $base) 'Gray'
Write-Line ("Email tes: " + $email) 'Gray'
Write-Line ''

# 1. GET menus (publik)
$r = Call-Api GET '/menus' $accept $null
$countAwal = 0
try { $countAwal = ($r.Body | ConvertFrom-Json).data.Count } catch { }
Test-Case 'GET /api/menus (publik)' 200 $r ($countAwal -gt 0) ("Jumlah menu awal: $countAwal")

# 2. GET detail menu
$r = Call-Api GET '/menus/1' $accept $null
$ok = $false
try { $ok = ($r.Body | ConvertFrom-Json).data.id -eq 1 } catch { }
Test-Case 'GET /api/menus/1' 200 $r $ok

# 3. Register valid
$body = To-JsonBody @{ nama = 'Mahasiswa PWL'; email = $email; password = $pass }
$r = Call-Api POST '/register' $accept $body
Test-Case 'POST /api/register (valid)' 201 $r

# 4. Register email duplikat
$r = Call-Api POST '/register' $accept $body
Test-Case 'POST /api/register (email duplikat)' 422 $r

# 5. Login password benar
$body = To-JsonBody @{ email = $email; password = $pass }
$r = Call-Api POST '/login' $accept $body
$token = $null
try { $token = ($r.Body | ConvertFrom-Json).access_token } catch { }
Test-Case 'POST /api/login (benar)' 200 $r ([bool]$token) 'Token tidak ditampilkan di log.'

# 6. Login password salah
$body = To-JsonBody @{ email = $email; password = 'salahbanget' }
$r = Call-Api POST '/login' $accept $body
Test-Case 'POST /api/login (password salah)' 401 $r

$auth = @{ Accept = 'application/json'; Authorization = "Bearer $token" }

# 7. Profile dengan token
$r = Call-Api GET '/profile' $auth $null
$ok = $false
try { $ok = ($r.Body | ConvertFrom-Json).data.email -eq $email } catch { }
Test-Case 'GET /api/profile (token valid)' 200 $r $ok

# 8. Profile tanpa token
$r = Call-Api GET '/profile' $accept $null
Test-Case 'GET /api/profile (tanpa token)' 401 $r

# 9. Profile token palsu
$r = Call-Api GET '/profile' @{ Accept = 'application/json'; Authorization = 'Bearer 999|tokenpalsusekali' } $null
Test-Case 'GET /api/profile (token palsu)' 401 $r

# 10. POST menu tanpa token
$body = To-JsonBody @{ kantin_id = 1; nama = '[TES API] Tanpa Token'; harga = 10000; stok = 5 }
$r = Call-Api POST '/menus' $accept $body
Test-Case 'POST /api/menus (tanpa token)' 401 $r

# 11. POST menu valid
$body = To-JsonBody @{
    kantin_id  = 1
    kategori_id = 1
    nama       = '[TES API] Nasi Uji Otomatis'
    deskripsi  = 'Menu uji coba otomatis'
    harga      = 12000
    stok       = 10
    is_active  = $true
}
$r = Call-Api POST '/menus' $auth $body
$menuId = $null
try { $menuId = ($r.Body | ConvertFrom-Json).data.id } catch { }
Test-Case 'POST /api/menus (valid)' 201 $r ([bool]$menuId) ("ID menu baru: $menuId")

# 12. POST menu invalid
$body = To-JsonBody @{ kantin_id = 99999; nama = ''; harga = 0; stok = -5 }
$r = Call-Api POST '/menus' $auth $body
$errOk = $false
try {
    $keys = @((($r.Body | ConvertFrom-Json).errors.PSObject.Properties | ForEach-Object { $_.Name }))
    $errOk = ($keys -contains 'kantin_id') -and ($keys -contains 'nama') -and ($keys -contains 'harga') -and ($keys -contains 'stok')
} catch { }
Test-Case 'POST /api/menus (input tidak valid)' 422 $r $errOk 'Error validasi: kantin_id, nama, harga, stok.'

# 13. Pastikan data invalid tidak tersimpan
$r = Call-Api GET '/menus' $accept $null
$countSetelahInvalid = 0
try { $countSetelahInvalid = ($r.Body | ConvertFrom-Json).data.Count } catch { }
Test-Case 'Jumlah menu tidak bertambah setelah 422' 200 $r ($countSetelahInvalid -eq ($countAwal + 1)) ("Jumlah: $countSetelahInvalid")

# 14. GET menu baru
$r = Call-Api GET "/menus/$menuId" $accept $null
$ok = $false
try { $ok = ($r.Body | ConvertFrom-Json).data.nama -eq '[TES API] Nasi Uji Otomatis' } catch { }
Test-Case ("GET /api/menus/$menuId") 200 $r $ok

# 15. PUT menu (ganti seluruh data)
$body = To-JsonBody @{
    kantin_id   = 2
    kategori_id = 2
    nama        = '[TES API] Nasi Uji (PUT)'
    deskripsi   = 'Diubah lewat PUT'
    harga       = 15000
    stok        = 7
    is_active   = $false
}
$r = Call-Api PUT "/menus/$menuId" $auth $body
$ok = $false
try {
    $d = ($r.Body | ConvertFrom-Json).data
    $ok = ($d.nama -eq '[TES API] Nasi Uji (PUT)') -and ($d.kantin_id -eq 2) -and ($d.kategori_id -eq 2) -and
          ($d.harga -eq 15000) -and ($d.stok -eq 7) -and ($d.is_active -eq $false)
} catch { }
Test-Case ("PUT /api/menus/$menuId") 200 $r $ok

# 16. PATCH menu (parsial)
$body = To-JsonBody @{ stok = 9 }
$r = Call-Api PATCH "/menus/$menuId" $auth $body
$ok = $false
try {
    $d = ($r.Body | ConvertFrom-Json).data
    $ok = ($d.nama -eq '[TES API] Nasi Uji (PUT)') -and ($d.harga -eq 15000) -and ($d.stok -eq 9) -and
          ($d.kantin_id -eq 2) -and ($d.is_active -eq $false)
} catch { }
Test-Case ("PATCH /api/menus/$menuId (parsial)") 200 $r $ok 'Hanya stok berubah; field lain tetap.'

# 17. PATCH invalid
$body = To-JsonBody @{ harga = -100 }
$r = Call-Api PATCH "/menus/$menuId" $auth $body
$errOk = $false
try { $errOk = @((($r.Body | ConvertFrom-Json).errors.PSObject.Properties | ForEach-Object { $_.Name })) -contains 'harga' } catch { }
Test-Case 'PATCH /api/menus/{id} (harga negatif)' 422 $r $errOk

# 18. GET setelah update
$r = Call-Api GET "/menus/$menuId" $accept $null
$ok = $false
try {
    $d = ($r.Body | ConvertFrom-Json).data
    $ok = ($d.nama -eq '[TES API] Nasi Uji (PUT)') -and ($d.stok -eq 9)
} catch { }
Test-Case ("GET /api/menus/$menuId (setelah update)") 200 $r $ok

# 19. DELETE menu
$r = Call-Api DELETE "/menus/$menuId" $auth $null
Test-Case ("DELETE /api/menus/$menuId") 204 $r

# 20. GET menu terhapus
$r = Call-Api GET "/menus/$menuId" $accept $null
Test-Case ("GET /api/menus/$menuId (terhapus)") 404 $r

# 21. GET id tidak ada
$r = Call-Api GET '/menus/99999' $accept $null
Test-Case 'GET /api/menus/99999 (tidak ada)' 404 $r

# 22. Logout
$r = Call-Api POST '/logout' $auth $null
Test-Case 'POST /api/logout' 200 $r

# 23. Profile dengan token lama
$r = Call-Api GET '/profile' $auth $null
Test-Case 'GET /api/profile (token setelah logout)' 401 $r

# --- 6. Bersihkan data tes ---
try {
    $cleanup = @'
$uid = DB::table('users')->where('email', '__EMAIL__')->value('id');
if ($uid) {
    DB::table('personal_access_tokens')->where('tokenable_id', $uid)->where('tokenable_type', 'App\\Models\\User')->delete();
    DB::table('users')->where('id', $uid)->delete();
}
DB::table('menu')->where('nama', 'like', '[TES API]%')->delete();
echo 'cleaned';
'@
    $cleanup = $cleanup.Replace('__EMAIL__', $email)
    & php artisan tinker --execute $cleanup 2>$null | Out-Null
    Write-Line '[OK] Akun & menu tes sudah dihapus dari database.' 'Green'
} catch {
    Write-Line '[INFO] Data tes tidak berhasil dihapus otomatis (tidak masalah).' 'Yellow'
}

# --- 7. Ringkasan ---
Write-Line ''
Write-Line '================================================================' 'Cyan'
$total = $script:passed + $script:failed
if ($script:failed -eq 0) {
    Write-Line ("  HASIL: SEMUA LULUS ($($script:passed)/$total skenario)") 'Green'
} else {
    Write-Line ("  HASIL: $($script:passed) lulus, $($script:failed) gagal dari $total skenario") 'Red'
}
Write-Line '================================================================' 'Cyan'

# --- 8. Simpan bukti ke file ---
$bukti = Join-Path $root 'bukti-tes-api.txt'
$log | Set-Content -Path $bukti -Encoding UTF8
Write-Line ("[OK] Bukti tersimpan di: " + $bukti) 'Green'

# --- 9. Server ---
if ($serverProc) {
    if ($StopServer) {
        Stop-Process -Id $serverProc.Id -Force -ErrorAction SilentlyContinue
        Write-Line '[OK] Server dimatikan (karena pakai -StopServer).' 'Yellow'
    } else {
        Write-Line ("[INFO] Server tetap jalan di " + $appUrl + " (PID " + $serverProc.Id + ').') 'Cyan'
        Write-Line ("       Untuk mematikan nanti: Stop-Process -Id " + $serverProc.Id) 'Cyan'
    }
} else {
    Write-Line '[INFO] Server sebelumnya sudah jalan dan tetap dibiarkan jalan.' 'Cyan'
}
