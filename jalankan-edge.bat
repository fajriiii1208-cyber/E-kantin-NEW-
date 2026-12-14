@echo off
setlocal
cd /d "%~dp0"

rem Jalankan E-Kantin lalu buka di Microsoft Edge.
rem Pemakaian:
rem   jalankan-edge.bat               -> http://127.0.0.1:8080
rem   jalankan-edge.bat -Port 8090    -> pilih port lain
rem   jalankan-edge.bat -Lan          -> bisa diakses perangkat lain di jaringan yang sama

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\serve-edge.ps1" %*
set "RC=%ERRORLEVEL%"

if not "%RC%"=="0" (
    echo.
    echo Gagal menjalankan E-Kantin. Periksa pesan di atas.
    pause
)

exit /b %RC%
