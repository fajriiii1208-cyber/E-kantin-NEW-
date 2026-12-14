@echo off
setlocal
set "BIND=%~1"
set "PORT=%~2"
set "PHP=%~3"
for %%I in ("%~dp0..") do set "ROOT=%%~fI"

title E-Kantin Server
cd /d "%ROOT%"
echo ==========================================================
echo  E-Kantin - server lokal
echo  Alamat : http://%BIND%:%PORT%/
echo  Tutup jendela ini untuk menghentikan server.
echo ==========================================================
echo.
"%PHP%" -S %BIND%:%PORT% -t "%ROOT%" "%ROOT%\tools\router.php"
echo.
echo Server berhenti.
pause
