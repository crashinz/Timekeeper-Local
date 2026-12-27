param([ValidateSet('Start','Setup','Check')][string]$Mode = 'Check')
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot

function Find-TimekeeperNode {
    $paths = @((Get-Command node.exe -CommandType Application -All -ErrorAction SilentlyContinue).Source)
    $paths += Join-Path $env:ProgramFiles 'nodejs\node.exe'
    foreach ($exe in ($paths | Where-Object { $_ } | Select-Object -Unique)) {
        if (!(Test-Path -LiteralPath $exe -PathType Leaf)) { continue }
        $npm = Join-Path (Split-Path -Parent $exe) 'npm.cmd'
        if (!(Test-Path -LiteralPath $npm)) { continue }
        $version = & $exe --version
        if ($LASTEXITCODE -eq 0 -and $version -match '^v(\d+)\.' -and [int]$Matches[1] -ge 18) {
            return @{Exe=$exe; Npm=$npm; Version=$version}
        }
    }
}

function Find-TimekeeperPhp {
    $paths = @(Join-Path $PSScriptRoot 'runtime\php.exe')
    $paths += @((Get-Command php.exe,php84.exe -CommandType Application -All -ErrorAction SilentlyContinue).Source)
    foreach ($root in @($env:LOCALAPPDATA,$env:ProgramFiles)) {
        $packages = Join-Path $root 'Microsoft\WinGet\Packages'
        if (Test-Path -LiteralPath $packages) {
            foreach ($folder in Get-ChildItem -LiteralPath $packages -Directory -Filter 'PHP.PHP.NTS.8.4_*') {
                $paths += Join-Path $folder.FullName 'php.exe'
            }
        }
    }
    foreach ($exe in ($paths | Where-Object { $_ } | Select-Object -Unique)) {
        if (!(Test-Path -LiteralPath $exe -PathType Leaf)) { continue }
        $probe = & $exe -r 'echo PHP_VERSION_ID,chr(32),PHP_INT_SIZE,chr(32),PHP_BINARY;'
        if ($LASTEXITCODE -eq 0 -and $probe -match '^(\d+) 8 (.+)$' -and [int]$Matches[1] -ge 80100) {
            return $Matches[2]
        }
    }
}

function Install-TimekeeperPackages($Packages) {
    $winget = Get-Command winget.exe -CommandType Application -ErrorAction SilentlyContinue
    if (!$winget) {
        throw 'WinGet is unavailable. Install or update App Installer from Microsoft Store, or follow the manual instructions in README.md.'
    }
    Write-Host ('Timekeeper needs: ' + ($Packages -join ', '))
    Write-Host 'WinGet may request administrator approval or install required dependencies.'
    if ((Read-Host 'Install these packages with WinGet now? [y/N]') -notin @('y','yes')) {
        throw 'Installation canceled. Settings were not changed.'
    }
    foreach ($package in $Packages) {
        & $winget.Source install --id $package --exact --source winget
        if ($LASTEXITCODE -ne 0) {
            throw "WinGet could not complete $package (exit $LASTEXITCODE). See the output above and README.md. Run Setup.cmd again after resolving the issue."
        }
    }
    # A child process cannot update our PATH. Preserve session-only entries as well.
    $env:Path = @($env:Path,[Environment]::GetEnvironmentVariable('Path','Machine'),[Environment]::GetEnvironmentVariable('Path','User')) -join ';'
}

function Set-TimekeeperStartup([string]$Folder) {
    if (!$Folder -or !(Test-Path -LiteralPath $Folder -PathType Container)) {
        throw 'Windows Startup folder unavailable.'
    }
    $target = Join-Path $PSScriptRoot 'Start.cmd'
    $shell = New-Object -ComObject WScript.Shell
    $tag = 'Timekeeper - start at Windows sign-in'
    $managed = $null
    $manual = $false
    foreach ($file in Get-ChildItem -LiteralPath $Folder -Filter '*.lnk' -File) {
        try { $link = $shell.CreateShortcut($file.FullName) } catch { continue }
        if ($link.TargetPath -ne $target) { continue }
        if ($link.Description -eq $tag -and !$link.Arguments) {
            $managed = $file.FullName
        } else {
            $manual = $true
        }
    }
    if ($manual) {
        Write-Host 'A separate startup shortcut already points to this Start.cmd. Manage it in shell:startup.'
        if (!$managed) { return }
    }
    $default = if ($managed) { 'Y/n' } else { 'y/N' }
    do {
        $choice = (Read-Host "Start Timekeeper automatically when you sign in to Windows? [$default]").Trim()
    } until ($choice -in @('', 'y', 'yes', 'n', 'no'))
    $enable = if ($choice) { $choice -in @('y','yes') } else { [bool]$managed }
    if ($enable -and !$managed) {
        $path = Join-Path $Folder 'Timekeeper.lnk'
        $number = 2
        while (Test-Path -LiteralPath $path) {
            $path = Join-Path $Folder "Timekeeper ($number).lnk"
            $number++
        }
        $link = $shell.CreateShortcut($path)
        $link.TargetPath = $target
        $link.WorkingDirectory = $PSScriptRoot
        $link.Description = $tag
        $link.WindowStyle = 7
        $link.Save()
    } elseif (!$enable -and $managed) {
        Remove-Item -LiteralPath $managed
    }
    if ($enable) { Write-Host 'Timekeeper will start minimized at sign-in for this Windows account.' }
    else { Write-Host 'Automatic startup by Timekeeper is off.' }
}

function Initialize-Timekeeper {
    $node = Find-TimekeeperNode
    $php = Find-TimekeeperPhp
    $missing = @()
    if (!$node) { $missing += 'OpenJS.NodeJS.LTS' }
    if (!$php) { $missing += 'PHP.PHP.NTS.8.4' }
    if ($missing.Count) {
        if ($Mode -eq 'Check') { throw ('Missing: ' + ($missing -join ', ')) }
        Install-TimekeeperPackages $missing
        $node = Find-TimekeeperNode
        $php = Find-TimekeeperPhp
    }
    if (!$node -or !$php) { throw 'Close this window and run Setup.cmd again to refresh PATH. See README.md for manual setup.' }
    $env:TIMEKEEPER_PHP = $php
    $env:Path = (Split-Path -Parent $node.Exe) + ';' + $env:Path
    Write-Host "Node.js $($node.Version) and PHP ($php) found."
    & $node.Exe -e "try {require('./desktop').phpRuntime()} catch(e) {console.error(e.message);process.exit(1)}"
    if ($LASTEXITCODE -ne 0) { throw 'PHP validation failed. See README.md for mbstring and zlib.' }
    if ($Mode -eq 'Check') { return }
    if (!(Test-Path -LiteralPath 'node_modules\discord.js\package.json')) {
        Write-Host 'Installing the Discord libraries...'
        & $node.Npm ci --ignore-scripts --no-audit --no-fund
        if ($LASTEXITCODE -ne 0) { throw 'npm installation failed. Check Internet access and retry.' }
    }
    $firstRun = !(Test-Path -LiteralPath 'settings.xml')
    if ($firstRun -or ($Mode -eq 'Setup' -and (Read-Host 'Replace saved Discord settings? [y/N]') -in @('y','yes'))) {
        $server = Read-Host 'Paste Server ID'
        $channel = Read-Host 'Paste Channel ID'
        if ($server -notmatch '^[0-9]{17,20}$' -or $channel -notmatch '^[0-9]{17,20}$') {
            throw 'Use Copy Server ID and Copy Channel ID in Discord.'
        }
        $token = Read-Host 'Paste bot token here only, then press Enter (input is hidden)' -AsSecureString
        if (!$token.Length) { throw 'Token required.' }
        @{Server=$server; Channel=$channel; Token=$token} | Export-Clixml -LiteralPath '.\settings.xml'
        Write-Host 'Saved settings for this Windows account.'
    }
    if ($firstRun -or $Mode -eq 'Setup') {
        try { Set-TimekeeperStartup ([Environment]::GetFolderPath('Startup')) }
        catch { Write-Warning "Startup preference could not be applied. Check shell:startup. $($_.Exception.Message)" }
    }
    if ($Mode -eq 'Setup') {
        Write-Host 'Setup complete. Double-click Start.cmd to run Timekeeper.'
        return
    }
    $config = Import-Clixml -LiteralPath '.\settings.xml'
    $env:SERVER_ID = $config.Server
    $env:CHANNEL_ID = $config.Channel
    $env:DISCORD_TOKEN = [System.Net.NetworkCredential]::new('', $config.Token).Password
    try { & $node.Exe .\bot.js } finally { Remove-Item Env:DISCORD_TOKEN -ErrorAction SilentlyContinue }
    if ($LASTEXITCODE -ne 0) { throw 'Timekeeper exited. Check the message above or bot.log.' }
}

if ($MyInvocation.InvocationName -ne '.') {
    try { Initialize-Timekeeper } catch { Write-Host $_.Exception.Message -ForegroundColor Red; exit 1 }
}
