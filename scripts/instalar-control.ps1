<#
.SYNOPSIS
    Compila Inventario.exe y crea los accesos directos de la ventana «Inventario» (encender y apagar): en el escritorio y en el inicio de Windows.

.DESCRIPTION
    Ejecutar en PowerShell normal (sin administrador), con el usuario que usa la PC:

        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\instalar-control.ps1
        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\instalar-control.ps1 -Quitar

    El del inicio la deja en los iconos ocultos (la flecha ^ junto al reloj) al entrar a Windows. Se puede ejecutar otra vez sin riesgo.
    También vale el doble clic en «Crear accesos directos.cmd», en la carpeta principal.
    Inventario.exe queda en la carpeta principal y se compila aquí mismo con el compilador de .NET Framework que trae Windows (no descarga nada).
    Si no se puede compilar, los accesos directos abren la ventana con PowerShell, como antes.
    Si la ventana está abierta, ciérrala antes con «Salir»: Windows no deja reemplazar un .exe en uso.
    -Quitar borra los dos accesos directos; no apaga ni desinstala nada.

    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param([switch]$Quitar)

$ErrorActionPreference = 'Stop'
$control = Join-Path $PSScriptRoot 'control\control.ps1'
$raiz = Split-Path -Parent $PSScriptRoot
$exe = Join-Path $raiz 'Inventario.exe'
$accesos = @(
    @{ Ruta = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Inventario.lnk'; Extra = '' },
    @{ Ruta = Join-Path ([Environment]::GetFolderPath('Startup')) 'Inventario.lnk'; Extra = ' -Minimizado' }
)

if ($Quitar) {
    foreach ($a in $accesos) { if (Test-Path -LiteralPath $a.Ruta) { Remove-Item -LiteralPath $a.Ruta; Write-Host "Quitado: $($a.Ruta)" } }
    exit 0
}

function Compilar-Exe {
    $csc = Join-Path $env:SystemRoot 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'
    if (-not (Test-Path -LiteralPath $csc)) { throw "No existe $csc." }
    $motor = Get-ChildItem -Path (Join-Path $env:SystemRoot 'Microsoft.NET\assembly\GAC_MSIL\System.Management.Automation') -Recurse -Filter 'System.Management.Automation.dll' | Select-Object -First 1
    if (-not $motor) { throw 'No se encontró System.Management.Automation.dll.' }
    # Se compila aparte y se reemplaza al final: si algo falla, queda el .exe anterior.
    $nuevo = "$exe.nuevo"
    $salida = & $csc /nologo /target:winexe /platform:x64 /optimize+ "/out:$nuevo" "/win32icon:$(Join-Path $PSScriptRoot 'control\inventario.ico')" "/reference:$($motor.FullName)" /reference:System.Windows.Forms.dll (Join-Path $PSScriptRoot 'control\Inventario.cs') 2>&1
    if ($LASTEXITCODE -ne 0) { throw "La compilación falló: $($salida -join ' ')" }
    try { Move-Item -LiteralPath $nuevo -Destination $exe -Force }
    catch { Remove-Item -LiteralPath $nuevo -Force -ErrorAction SilentlyContinue; throw 'La ventana está abierta: ciérrala con «Salir» y vuelve a ejecutar este script.' }
}

$conExe = $true
try { Compilar-Exe; Write-Host "Compilado: $exe" -ForegroundColor Green }
catch {
    $conExe = Test-Path -LiteralPath $exe
    Write-Host "Aviso: $($_.Exception.Message)" -ForegroundColor Yellow
}

$shell = New-Object -ComObject WScript.Shell
foreach ($a in $accesos) {
    $acceso = $shell.CreateShortcut($a.Ruta)
    if ($conExe) {
        $acceso.TargetPath = $exe
        $acceso.Arguments = $a.Extra.Trim()
        $acceso.WindowStyle = 1
    } else {
        $acceso.TargetPath = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
        $acceso.Arguments = '-NoProfile -Sta -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"{1}' -f $control, $a.Extra
        $acceso.WindowStyle = 7   # la consola de PowerShell arranca minimizada para que no parpadee en pantalla
    }
    $acceso.WorkingDirectory = $raiz
    $acceso.IconLocation = (Join-Path $PSScriptRoot 'control\inventario.ico') + ',0'
    $acceso.Description = 'Encender y apagar el inventario'
    $acceso.Save()
    Write-Host "Creado: $($a.Ruta)" -ForegroundColor Green
}
