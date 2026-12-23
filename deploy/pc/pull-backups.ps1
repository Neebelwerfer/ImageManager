<#
 Runs on the PC (Windows). Copies backup bundles that are on the Pi but not yet here, checks each copy, and keeps the
 newest few on the PC. Safe to run any time and as often as you like; it only ever adds files (and removes the oldest
 local copies beyond -Keep).

 Needs: OpenSSH (ssh, scp, tar come with Windows 10/11) and a key login to the Pi, so nothing asks for a password.
   .\pull-backups.ps1 -PiHost pi -LocalDir D:\ImageManagerBackups
#>
param(
    [string]$PiHost = 'pi',                              # the SSH name or user@address of the Pi
    [string]$RemoteDir = 'imagemanager-backups',          # relative to the Pi user's home, as written by backup.sh
    [string]$LocalDir = (Join-Path $env:USERPROFILE 'ImageManagerBackups'),
    [int]$Keep = 8                                       # bundles kept on the PC (about two months of weekly bundles)
)
$ErrorActionPreference = 'Stop'
New-Item -ItemType Directory -Force -Path $LocalDir | Out-Null
$log = Join-Path $LocalDir 'pull-backups.log'
function Write-Log($message) { $line = '{0}  {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $message; Write-Host $line; Add-Content -Path $log -Value $line }

try {
    $remoteFiles = ssh -o BatchMode=yes $PiHost "ls -1 $RemoteDir/imagemanager-*.tar" 2>&1
    if ($LASTEXITCODE -ne 0) { throw "could not list the bundles on $PiHost : $remoteFiles" }
    $copied = 0
    # Only the newest -Keep bundles are wanted: older ones that were trimmed here must not be fetched again every run.
    # (File names start with the date, so sorting the names sorts by age.)
    $wanted = $remoteFiles -split "`n" | Where-Object { $_.Trim() -ne '' } | Sort-Object -Descending | Select-Object -First $Keep
    foreach ($remote in $wanted) {
        $name = Split-Path -Leaf $remote.Trim()
        $target = Join-Path $LocalDir $name
        if (Test-Path $target) { continue }
        $partial = "$target.partial"
        Write-Log "copying $name"
        scp -o BatchMode=yes -q "${PiHost}:$($remote.Trim())" $partial
        if ($LASTEXITCODE -ne 0) { Remove-Item -Force -ErrorAction SilentlyContinue $partial; throw "scp failed for $name" }
        $remoteSize = [int64](ssh -o BatchMode=yes $PiHost "stat -c %s $($remote.Trim())")
        if ((Get-Item $partial).Length -ne $remoteSize) { Remove-Item -Force $partial; throw "$name arrived with the wrong size" }
        tar -tf $partial | Out-Null
        if ($LASTEXITCODE -ne 0) { Remove-Item -Force $partial; throw "$name is not a readable archive" }
        Move-Item $partial $target
        $copied++
    }
    Get-ChildItem $LocalDir -Filter 'imagemanager-*.tar' | Sort-Object LastWriteTime -Descending | Select-Object -Skip $Keep | ForEach-Object { Write-Log "removing old local copy $($_.Name)"; Remove-Item -Force $_.FullName }
    Write-Log "done: $copied new bundle(s); $((Get-ChildItem $LocalDir -Filter 'imagemanager-*.tar').Count) kept in $LocalDir"
} catch {
    Write-Log "ERROR: $($_.Exception.Message)"
    exit 1
}
