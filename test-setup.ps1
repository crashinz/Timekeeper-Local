# Offline installer tests. No credentials or real install commands.
. "$PSScriptRoot\Timekeeper.ps1" -Mode Check
Initialize-Timekeeper
function Test-TimekeeperSelection([bool]$NodeMissing,[bool]$PhpMissing,[string]$Expected) {
    $Mode='Setup'
    $observed = [System.Collections.Generic.List[string]]::new()
    function Find-TimekeeperNode { if (!$NodeMissing) { return @{Exe='mock'} } }
    function Find-TimekeeperPhp { if (!$PhpMissing) { return 'mock' } }
    function Install-TimekeeperPackages($Packages) {
        $observed.Add(($Packages -join ','))
        throw 'stop after selection'
    }
    try { Initialize-Timekeeper } catch {
        if ($_.Exception.Message -ne 'stop after selection') { throw }
    }
    if ($observed.Count -ne 1 -or $observed[0] -ne $Expected) { throw 'Incorrect package selection' }
}
Test-TimekeeperSelection $true $false 'OpenJS.NodeJS.LTS'
Test-TimekeeperSelection $false $true 'PHP.PHP.NTS.8.4'
Test-TimekeeperSelection $true $true 'OpenJS.NodeJS.LTS,PHP.PHP.NTS.8.4'
function Test-TimekeeperDecline {
    function Get-Command { return @{Source='never-execute'} }
    function Read-Host { return 'n' }
    try { Install-TimekeeperPackages @('mock') } catch {
        if ($_.Exception.Message -like 'Installation canceled*') { return }
        throw
    }
    throw 'Cancel failed'
}
Test-TimekeeperDecline
function Test-TimekeeperApproval {
    $oldPath=$env:Path
    $calls=[System.Collections.Generic.List[string]]::new()
    function Get-Command { return @{Source='Invoke-MockPackageManager'} }
    function Read-Host { return 'y' }
    function Invoke-MockPackageManager {
        $calls.Add(($args -join ' '))
        $script:LASTEXITCODE=0
    }
    try {
        Install-TimekeeperPackages @('OpenJS.NodeJS.LTS','PHP.PHP.NTS.8.4')
        if ($calls.Count -ne 2 -or $calls[0] -ne 'install --id OpenJS.NodeJS.LTS --exact --source winget' -or
            $calls[1] -ne 'install --id PHP.PHP.NTS.8.4 --exact --source winget') {
            throw 'Unexpected install command'
        }
    } finally { $env:Path=$oldPath }
}
Test-TimekeeperApproval
Write-Host 'Runtime validation, missing packages, approval and cancellation passed.'

function Test-TimekeeperStartup {
    $folder = Join-Path ([IO.Path]::GetTempPath()) ('Timekeeper startup ' + [guid]::NewGuid().ToString('N'))
    $null = New-Item -ItemType Directory -Path $folder
    $path = Join-Path $folder 'Timekeeper.lnk'
    $other = Join-Path $folder 'Timekeeper (2).lnk'
    $shell = New-Object -ComObject WScript.Shell
    function Read-Host { return $answer }
    try {
        $answer = ''
        Set-TimekeeperStartup $folder
        if (Test-Path -LiteralPath $path) { throw 'Startup should default to off' }
        $existing = $shell.CreateShortcut($path)
        $existing.TargetPath = Join-Path $PSScriptRoot 'Setup.cmd'
        $existing.Save()
        $answer = 'y'
        Set-TimekeeperStartup $folder
        $link = $shell.CreateShortcut($other)
        if ($link.TargetPath -ne (Join-Path $PSScriptRoot 'Start.cmd') -or $link.Arguments -or $link.WindowStyle -ne 7) {
            throw 'Invalid startup shortcut'
        }
        $answer = ''
        Set-TimekeeperStartup $folder
        $answer = 'yes'
        Set-TimekeeperStartup $folder
        if (@(Get-ChildItem -LiteralPath $folder).Count -ne 2) { throw 'Duplicate startup shortcut' }
        $answer = 'N'
        Set-TimekeeperStartup $folder
        if ((Test-Path -LiteralPath $other) -or $shell.CreateShortcut($path).TargetPath -ne $existing.TargetPath) {
            throw 'Startup removal failed'
        }
        Write-Host 'Opt-in, repeat setup, collision handling and opt-out passed.'
    } finally {
        foreach ($item in @($path,$other)) {
            if (Test-Path -LiteralPath $item) { Remove-Item -LiteralPath $item }
        }
        [IO.Directory]::Delete($folder)
    }
}
Test-TimekeeperStartup
