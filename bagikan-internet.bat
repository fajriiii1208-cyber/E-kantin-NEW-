@echo off
setlocal
cd /d "%~dp0"

rem Buat link publik E-Kantin lewat Cloudflare Tunnel (butuh internet).
rem Pemakaian: bagikan-internet.bat  (opsional: bagikan-internet.bat -Port 8090)

echo.
echo Menyiapkan link publik E-Kantin...
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\share-internet.ps1" %*
set "RC=%ERRORLEVEL%"

if not "%RC%"=="0" (
    echo.
    echo Gagal membuat link publik. Periksa pesan di atas.
)

echo.
pause
exit /b %RC%
