@echo off
setlocal
cd /d "%~dp0"

echo Menghentikan server E-Kantin dan link publik (jika aktif)...
echo.

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\stop-server.ps1"
echo.
pause
