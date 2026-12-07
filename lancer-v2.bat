@echo off
setlocal
powershell.exe -NoProfile -File "%~dp0v2\outils\ouvrir-apercu.ps1"
if errorlevel 1 pause
