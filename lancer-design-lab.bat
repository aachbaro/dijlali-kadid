@echo off
setlocal
cd /d "%~dp0"
set PYTHONUTF8=1
where python >nul 2>nul
if errorlevel 1 (
    echo Python 3 est necessaire pour lancer le Design Lab.
    pause
    exit /b 1
)
python design-lab\serveur.py --ouvrir %*
if errorlevel 1 pause
