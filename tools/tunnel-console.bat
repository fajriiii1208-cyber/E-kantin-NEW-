@echo off
setlocal
set "PORT=%~1"
set "METRICS=%~2"
set "LOGFILE=%~3"

title E-Kantin Tunnel (jangan ditutup)
echo ==========================================================
echo  E-Kantin - link publik (Cloudflare Tunnel)
echo  Meneruskan http://127.0.0.1:%PORT%/ ke internet.
echo  Biarkan jendela ini terbuka selama link dibagikan.
echo  Tutup jendela ini untuk mematikan link publik.
echo ==========================================================
echo.

"%~dp0cloudflared.exe" tunnel --url http://127.0.0.1:%PORT% --no-autoupdate --metrics 127.0.0.1:%METRICS% --logfile "%LOGFILE%" --loglevel info

echo.
echo Tunnel berhenti.
pause
