<#
.SYNOPSIS
    Crea los accesos directos de la ventana «Inventario» (encender y apagar): en el escritorio y en el inicio de Windows.

.DESCRIPTION
    Ejecutar en PowerShell normal (sin administrador), con el usuario que usa la PC:

        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\instalar-control.ps1
        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\instalar-control.ps1 -Quitar

    El del inicio la deja en los iconos ocultos (la flecha ^ junto al reloj) al entrar a Windows. Se puede ejecutar otra vez sin riesgo.
    -Quitar borra los dos accesos directos; no apaga ni desinstala nada.

    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param([switch]$Quitar)

$ErrorActionPreference = 'Stop'
$control = Join-Path $PSScriptRoot 'control\control.ps1'
$accesos = @(
    @{ Ruta = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Inventario.lnk'; Extra = '' },
    @{ Ruta = Join-Path ([Environment]::GetFolderPath('Startup')) 'Inventario.lnk'; Extra = ' -Minimizado' }
)

if ($Quitar) {
    foreach ($a in $accesos) { if (Test-Path -LiteralPath $a.Ruta) { Remove-Item -LiteralPath $a.Ruta; Write-Host "Quitado: $($a.Ruta)" } }
    exit 0
}

$shell = New-Object -ComObject WScript.Shell
foreach ($a in $accesos) {
    $acceso = $shell.CreateShortcut($a.Ruta)
    $acceso.TargetPath = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $acceso.Arguments = '-NoProfile -Sta -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"{1}' -f $control, $a.Extra
    $acceso.WorkingDirectory = Split-Path -Parent $control
    $acceso.IconLocation = (Join-Path $PSScriptRoot 'control\inventario.ico') + ',0'
    $acceso.WindowStyle = 7   # la consola de PowerShell arranca minimizada para que no parpadee en pantalla
    $acceso.Description = 'Encender y apagar el inventario'
    $acceso.Save()
    Write-Host "Creado: $($a.Ruta)" -ForegroundColor Green
}
