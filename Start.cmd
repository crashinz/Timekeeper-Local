@echo off
cd /d "%~dp0"
where.exe node.exe >nul 2>nul
if errorlevel 1 (
  echo Install Node.js 24 LTS and reopen Start.cmd. See README.txt.
  pause
  exit /b 1
)
if not exist settings.xml call Setup.cmd
if not exist settings.xml exit /b 1
if not exist node_modules\discord.js\package.json call npm.cmd ci --ignore-scripts --no-audit --no-fund
if not exist node_modules\discord.js\package.json (
  echo Dependency installation failed. Check your internet connection and npm.
  pause
  exit /b 1
)
node -e "try {require('./desktop').phpRuntime()} catch(e) {console.error(e.message);process.exit(1)}"
if errorlevel 1 (
  pause
  exit /b 1
)
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; $config=Import-Clixml -LiteralPath '.\settings.xml'; $env:SERVER_ID=$config.Server; $env:CHANNEL_ID=$config.Channel; $env:DISCORD_TOKEN=[System.Net.NetworkCredential]::new('', $config.Token).Password; node .\bot.js"
pause
