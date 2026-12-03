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

try {
    $packageRoot = (Resolve-Path -LiteralPath $PSScriptRoot).Path
    $sourceExecutable = Join-Path $packageRoot 'AdmsFaceServer.exe'
    $sourceDatabase = Join-Path $packageRoot 'seed\adms-face-poc.sqlite'
    $installRoot = Join-Path $env:ProgramData 'AdmsFaceServer'
    $binDirectory = Join-Path $installRoot 'bin'
    $dataDirectory = Join-Path $installRoot 'data'
    $installedExecutable = Join-Path $binDirectory 'AdmsFaceServer.exe'
    $taskName = 'AdmsFaceServer'
    $firewallRuleName = 'ADMS Face Server TCP 2081'

    if (-not (Test-Path -LiteralPath $sourceExecutable)) {
        throw "No se encontró $sourceExecutable. Extrae el paquete completo antes de instalar."
    }

    New-Item -ItemType Directory -Force -Path $binDirectory, $dataDirectory | Out-Null

    $existingTask = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    if ($null -ne $existingTask) {
        Stop-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
    }
    Copy-Item -LiteralPath $sourceExecutable -Destination $installedExecutable -Force

    $installedDatabase = Join-Path $dataDirectory 'adms-face-poc.sqlite'
    if ((Test-Path -LiteralPath $sourceDatabase) -and -not (Test-Path -LiteralPath $installedDatabase)) {
        Copy-Item -LiteralPath $sourceDatabase -Destination $installedDatabase
    }

    $taskAction = New-ScheduledTaskAction `
        -Execute $installedExecutable `
        -Argument '--host 0.0.0.0 --port 2081'
    $taskTrigger = New-ScheduledTaskTrigger -AtStartup
    $taskPrincipal = New-ScheduledTaskPrincipal `
        -UserId 'SYSTEM' `
        -LogonType ServiceAccount `
        -RunLevel Highest
    Register-ScheduledTask `
        -TaskName $taskName `
        -Action $taskAction `
        -Trigger $taskTrigger `
        -Principal $taskPrincipal `
        -Force | Out-Null

    Get-NetFirewallRule -DisplayName $firewallRuleName -ErrorAction SilentlyContinue | Remove-NetFirewallRule
    New-NetFirewallRule `
        -DisplayName $firewallRuleName `
        -Direction Inbound `
        -Action Allow `
        -Protocol TCP `
        -LocalPort 2081 `
        -RemoteAddress LocalSubnet | Out-Null

    Start-ScheduledTask -TaskName $taskName
    Start-Sleep -Seconds 4

    $localAddress = Get-NetIPAddress -AddressFamily IPv4 `
        | Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } `
        | Sort-Object InterfaceMetric `
        | Select-Object -First 1 -ExpandProperty IPAddress

    Write-Host ''
    Write-Host 'Servidor ADMS facial instalado correctamente.' -ForegroundColor Green
    Write-Host "Dirección para el lector: $localAddress"
    Write-Host 'Puerto: 2081'
    Write-Host 'HTTPS: desactivado'
    Write-Host 'PIN facial incluido: 1'
    Write-Host ''
} catch {
    $diagnosticPath = Join-Path $PSScriptRoot 'AdmsFaceServer-error.txt'
    $diagnostic = @(
        "Fecha: $(Get-Date -Format o)"
        "Error: $($_.Exception.Message)"
        "Detalle: $($_ | Out-String)"
    ) -join [Environment]::NewLine
    $diagnostic | Set-Content -LiteralPath $diagnosticPath -Encoding UTF8

    Write-Host ''
    Write-Host 'LA INSTALACIÓN FALLÓ' -ForegroundColor Red
    Write-Host $_.Exception.Message -ForegroundColor Red
    Write-Host "Diagnóstico guardado en: $diagnosticPath" -ForegroundColor Yellow
    Write-Host ''
}

Read-Host 'Presiona Enter para cerrar'
