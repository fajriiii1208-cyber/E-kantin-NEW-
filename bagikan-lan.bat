@echo off
setlocal
cd /d "%~dp0"

rem Bagikan E-Kantin ke perangkat lain di Wi-Fi/jaringan yang sama.
rem Pemakaian: bagikan-lan.bat  (opsional: bagikan-lan.bat -Port 8090)

echo.
echo Menyiapkan link LAN E-Kantin...
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\share-lan.ps1" %*
set "RC=%ERRORLEVEL%"

if not "%RC%"=="0" (
    echo.
    echo Gagal menyiapkan link LAN. Periksa pesan di atas.
)

echo.
pause
exit /b %RC%
