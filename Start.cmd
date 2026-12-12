@echo off
cd /d "%~dp0"
if not exist settings.xml call Setup.cmd
if not exist settings.xml exit /b 1
if not exist node_modules\discord.js\package.json call npm.cmd ci --ignore-scripts --no-audit --no-fund
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; $config=Import-Clixml -LiteralPath '.\settings.xml'; $env:SERVER_ID=$config.Server; $env:CHANNEL_ID=$config.Channel; $env:DISCORD_TOKEN=[System.Net.NetworkCredential]::new('', $config.Token).Password; node .\bot.js"
pause
