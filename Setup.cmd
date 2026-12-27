@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File "%~dp0Timekeeper.ps1" -Mode Setup
set "rc=%errorlevel%"
pause
exit /b %rc%
