@echo off
cd /d "%~dp0"
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; $s=Read-Host 'Paste Server ID'; $c=Read-Host 'Paste Channel ID'; if ($s -notmatch '^[0-9]{17,20}$' -or $c -notmatch '^[0-9]{17,20}$') {throw 'Use Copy Server ID and Copy Channel ID in Discord'}; $t=Read-Host 'Paste bot token here only, then press Enter' -AsSecureString; if (!$t.Length) {throw 'Token required'}; @{Server=$s;Channel=$c;Token=$t} | Export-Clixml -LiteralPath '.\settings.xml'; Write-Host 'Saved for this Windows user. Double-click Start.cmd to run the bot.'"
pause
