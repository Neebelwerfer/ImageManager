<#
 Runs once on the PC: creates a weekly scheduled task that runs pull-backups.ps1 (Sunday 10:00, after the Pi has made
 its bundle at 03:00). If the PC was off at that time, the task runs as soon as the PC is on again.
   .\register-task.ps1 -PiHost pi -LocalDir D:\ImageManagerBackups
 Remove it later with:  Unregister-ScheduledTask -TaskName ImageManagerPullBackups -Confirm:$false
#>
param(
    [string]$PiHost = 'pi',
    [string]$LocalDir = (Join-Path $env:USERPROFILE 'ImageManagerBackups')
)
$script = Join-Path $PSScriptRoot 'pull-backups.ps1'
$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$script`" -PiHost $PiHost -LocalDir `"$LocalDir`""
$trigger = New-ScheduledTaskTrigger -Weekly -DaysOfWeek Sunday -At 10:00
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Hours 2)
Register-ScheduledTask -TaskName 'ImageManagerPullBackups' -Action $action -Trigger $trigger -Settings $settings -Description 'Copies the ImageManager backup bundles from the Pi' -Force | Out-Null
Write-Host "Task created. Test it now with: Start-ScheduledTask -TaskName ImageManagerPullBackups"
