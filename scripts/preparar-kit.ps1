<#
.SYNOPSIS
    Arma la carpeta «kit» para instalar el inventario en una PC nueva sin descargar nada allí.

.DESCRIPTION
    Ejecutar en ESTE PC (el de desarrollo), sin administrador y con los cambios confirmados en Git:

        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\preparar-kit.ps1

    Toma los instaladores de -Descargas (no descarga nada; si falta uno, dice cuál y dónde está), comprueba
    las firmas digitales, copia instalar-requisitos, arma el instalador del programa con empaquetar.ps1 y
    escribe SHA256SUMS.txt para que la PC nueva detecte archivos dañados. Copia la carpeta a una memoria USB.
    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [string]$Descargas = (Join-Path $env:USERPROFILE 'Downloads'),
    [string]$Salida = (Join-Path ([Environment]::GetFolderPath('MyDocuments')) "kit-inventario-$(Get-Date -Format 'yyyyMMdd-HHmm')")
)

$ErrorActionPreference = 'Stop'

# Versiones probadas. Al actualizar una, cambia aquí el patrón y la dirección.
$lista = @(
    @{ Patron = 'VC_redist.x64.exe'; Firmado = $true; Url = 'https://aka.ms/vc14/vc_redist.x64.exe' }
    @{ Patron = 'php-8.5*-vs17-x64.zip'; Firmado = $false; Url = 'https://windows.php.net/download/ (x64 Thread Safe)' }
    @{ Patron = 'httpd-2.4*-Win64-VS18.zip'; Firmado = $false; Url = 'https://www.apachelounge.com/download/' }
    @{ Patron = 'mysql-8.4*-winx64.msi'; Firmado = $true; Url = 'https://dev.mysql.com/downloads/mysql/8.4.html' }
    # 7-Zip no firma sus instaladores: la integridad queda en SHA256SUMS.txt.
    @{ Patron = '7z*-x64.msi'; Firmado = $false; Url = 'https://www.7-zip.org/download.html' }
    @{ Patron = 'tailscale-setup-*-amd64.msi'; Firmado = $true; Url = 'https://pkgs.tailscale.com/stable/#windows' }
)

$archivos = @()
$faltan = @()
foreach ($item in $lista) {
    # Si hay varias versiones, la más reciente.
    $archivo = Get-ChildItem -LiteralPath $Descargas -Filter $item.Patron -File -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTime | Select-Object -Last 1
    if ($null -eq $archivo) { $faltan += "$($item.Patron)  ->  $($item.Url)"; continue }
    if ($item.Firmado -and (Get-AuthenticodeSignature -LiteralPath $archivo.FullName).Status -ne 'Valid') {
        throw "$($archivo.Name) no tiene una firma digital válida. Descárgalo otra vez."
    }
    $archivos += $archivo
}
if ($faltan.Count -gt 0) {
    Write-Host "Faltan en ${Descargas}:" -ForegroundColor Red
    $faltan | ForEach-Object { Write-Host "  $_" }
    exit 1
}

$destino = Join-Path $Salida 'requisitos'
New-Item -ItemType Directory -Path $destino -Force | Out-Null
foreach ($archivo in $archivos) {
    Write-Host "Copiando $($archivo.Name)..."
    Copy-Item -LiteralPath $archivo.FullName -Destination $destino -Force
}
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'instalar-requisitos.ps1') -Destination $Salida -Force
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'plantillas\instalar-requisitos.cmd') -Destination (Join-Path $Salida 'INSTALAR.cmd') -Force
Copy-Item -LiteralPath (Join-Path (Split-Path -Parent $PSScriptRoot) 'docs\INSTALACION.md') -Destination $Salida -Force
# La guía en PDF no está en Git: si falta o quedó atrasada se avisa, pero el kit se arma igual.
$guia = Join-Path (Split-Path -Parent $PSScriptRoot) 'docs\GUIA_DE_USO.pdf'
$conGuia = Test-Path -LiteralPath $guia
if ($conGuia) {
    Copy-Item -LiteralPath $guia -Destination $Salida -Force
    if ((Get-Item -LiteralPath $guia).LastWriteTime -lt (Get-Item -LiteralPath ([IO.Path]::ChangeExtension($guia, '.md'))).LastWriteTime) {
        Write-Host 'Aviso: GUIA_DE_USO.pdf es anterior a los últimos cambios de la guía; conviene regenerarlo.' -ForegroundColor Yellow
    }
} else { Write-Host 'Aviso: no existe docs\GUIA_DE_USO.pdf; el kit va sin la guía en PDF.' -ForegroundColor Yellow }

& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'empaquetar.ps1') -Salida $Salida
if ($LASTEXITCODE -ne 0) { throw 'No se pudo armar el instalador del programa (empaquetar.ps1).' }

$leeme = @(
    'INVENTARIO - instalación en una PC nueva (Windows 10/11 de 64 bits)',
    '',
    'Doble clic en INSTALAR.cmd, acepta el permiso de administrador y responde a las preguntas.',
    'Si algo se interrumpe, vuelve a abrirlo: salta lo que ya esté hecho.',
    '',
    'Ten a mano papel (o un gestor de contraseñas). Vas a elegir tres contraseñas:',
    '  - root de MySQL: 8 caracteres o más. Se elige al principio y se pide otra vez después.',
    '  - tu usuario del inventario: 8 o más. Con ella y tu correo entras en el programa.',
    '  - cifrado de las copias: 12 o más, sin espacios. Guárdala fuera de esta PC.',
    'También necesitas la cuenta de Tailscale que usa la tablet, e internet para iniciar sesión.',
    '',
    'Al terminar queda «Inventario» en el escritorio, para abrirlo, encenderlo y apagarlo.',
    '',
    'Detalles y problemas frecuentes: INSTALACION.md (se abre con el Bloc de notas).'
)
if ($conGuia) { $leeme += 'Cómo se usa el inventario: GUIA_DE_USO.pdf.' }
[IO.File]::WriteAllLines((Join-Path $Salida 'LEEME.txt'), $leeme, (New-Object Text.UTF8Encoding($true)))

$sumas = @(Get-ChildItem -LiteralPath $Salida -Recurse -File | Where-Object { $_.Name -ne 'SHA256SUMS.txt' } | ForEach-Object {
    '{0}  {1}' -f (Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash, $_.FullName.Substring($Salida.Length + 1)
})
[IO.File]::WriteAllLines((Join-Path $Salida 'SHA256SUMS.txt'), $sumas, (New-Object Text.UTF8Encoding($true)))

$megas = [math]::Round((Get-ChildItem -LiteralPath $Salida -Recurse -File | Measure-Object Length -Sum).Sum / 1MB)
Write-Host ''
Write-Host "Kit listo: $Salida ($megas MB). Copia la carpeta entera a una memoria USB." -ForegroundColor Green
