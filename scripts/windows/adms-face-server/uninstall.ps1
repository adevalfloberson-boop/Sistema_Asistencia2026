$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.UTF8Encoding]::new()

$principal = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Start-Process powershell.exe -Verb RunAs -ArgumentList @(
        '-NoProfile',
        '-ExecutionPolicy', 'Bypass',
        '-File', "`"$PSCommandPath`""
    )
    exit
}

$installRoot = Join-Path $env:ProgramData 'AdmsFaceServer'
$binDirectory = Join-Path $installRoot 'bin'
$taskName = 'AdmsFaceServer'
$firewallRuleName = 'ADMS Face Server TCP 2081'

$existingTask = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
if ($null -ne $existingTask) {
    Stop-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $taskName -Confirm:$false
}
Get-NetFirewallRule -DisplayName $firewallRuleName -ErrorAction SilentlyContinue | Remove-NetFirewallRule

$resolvedProgramData = (Resolve-Path -LiteralPath $env:ProgramData).Path
$resolvedInstallRoot = [IO.Path]::GetFullPath($installRoot)
if ($resolvedInstallRoot.StartsWith($resolvedProgramData, [StringComparison]::OrdinalIgnoreCase) -and (Test-Path -LiteralPath $binDirectory)) {
    Remove-Item -LiteralPath $binDirectory -Recurse -Force
}

Write-Host 'Servidor desinstalado. Los datos biométricos se conservaron en:' -ForegroundColor Yellow
Write-Host (Join-Path $installRoot 'data')
Read-Host 'Presiona Enter para cerrar'
