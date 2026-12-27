@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -ExecutionPolicy RemoteSigned -File "%~dp0Timekeeper.ps1" -Mode Start
set "rc=%errorlevel%"
pause
exit /b %rc%
