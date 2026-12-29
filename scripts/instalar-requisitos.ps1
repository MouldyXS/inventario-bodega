<#
.SYNOPSIS
    Instala desde el kit (memoria USB) los programas que necesita el inventario en una PC nueva.

.DESCRIPTION
    Lo arma scripts\preparar-kit.ps1. En la PC nueva: doble clic en INSTALAR.cmd, o en
    PowerShell COMO ADMINISTRADOR:

        powershell -ExecutionPolicy Bypass -File <kit>\instalar-requisitos.ps1

    -SoloComprobar verifica los archivos del kit y dice qué se instalaría, sin cambiar nada.

    Instala, saltando lo que ya esté: Visual C++, PHP en C:\php, Apache en C:\Apache24 (sin servicio: lo
    crea el instalador del programa), MySQL 8.4 (servicio MySQL84), 7-Zip y Tailscale. No usa internet.
    Al terminar abre inventario-instalador-*.exe, que instala el programa.
    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [string]$Kit,
    [switch]$SoloComprobar
)

$ErrorActionPreference = 'Stop'
# En Windows PowerShell 5.1, $PSScriptRoot llega vacío como valor por defecto de un parámetro.
if (-not $Kit) { $Kit = $PSScriptRoot }
$requisitos = Join-Path $Kit 'requisitos'
$mysqlBin = 'C:\Program Files\MySQL\MySQL Server 8.4\bin'
$datosMysql = 'C:\ProgramData\MySQL\MySQL Server 8.4\Data'

function Paso([string]$texto) { Write-Host ''; Write-Host $texto -ForegroundColor Cyan }
function Hecho([string]$texto) { Write-Host "    $texto" }

function Archivo([string]$patron) {
    $encontrado = @(Get-ChildItem -LiteralPath $requisitos -Filter $patron -ErrorAction SilentlyContinue)
    if ($encontrado.Count -ne 1) { throw "El kit debe tener exactamente un archivo «$patron» en $requisitos." }
    return $encontrado[0].FullName
}

function Instalar([string]$exe, [string]$argumentos, [string]$nombre) {
    $proceso = Start-Process -FilePath $exe -ArgumentList $argumentos -Wait -PassThru
    # 3010: pide reiniciar; 1638: ya hay una versión más nueva.
    if (@(0, 1638, 3010) -notcontains $proceso.ExitCode) { throw "La instalación de $nombre falló (código $($proceso.ExitCode))." }
    if ($proceso.ExitCode -eq 3010) { $script:reiniciar = $true }
}

function Instalar-Msi([string]$msi, [string]$nombre, [string]$propiedades = '') {
    Instalar 'msiexec.exe' "/i `"$msi`" /qn /norestart $propiedades" $nombre
}

function Leer-Secreto([string]$pregunta) {
    $segura = Read-Host -Prompt $pregunta -AsSecureString
    $puntero = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($puntero) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($puntero) }
}

# --- Comprobar el kit (los archivos pueden dañarse al copiarlos a la memoria) ------------------------------
Paso 'Comprobando los archivos del kit'
$sumas = Join-Path $Kit 'SHA256SUMS.txt'
if (-not (Test-Path -LiteralPath $sumas)) { throw "Falta $sumas. Arma el kit con scripts\preparar-kit.ps1." }
foreach ($linea in (Get-Content -LiteralPath $sumas | Where-Object { $_.Trim() })) {
    $esperada, $relativa = $linea -split '\s+', 2
    $ruta = Join-Path $Kit $relativa
    if (-not (Test-Path -LiteralPath $ruta)) { throw "Falta en el kit: $relativa" }
    if ((Get-FileHash -LiteralPath $ruta -Algorithm SHA256).Hash -ne $esperada) { throw "Archivo dañado o cambiado: $relativa. Vuelve a copiar el kit." }
    Hecho "$relativa correcto."
}

$pendiente = [ordered]@{
    'PHP'       = -not (Test-Path -LiteralPath 'C:\php\php.exe')
    'Apache'    = -not (Test-Path -LiteralPath 'C:\Apache24\bin\httpd.exe')
    'MySQL'     = -not (Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue)
    '7-Zip'     = -not (Test-Path -LiteralPath 'C:\Program Files\7-Zip\7z.exe')
    'Tailscale' = -not (Test-Path -LiteralPath 'C:\Program Files\Tailscale\tailscale.exe')
}
foreach ($nombre in $pendiente.Keys) { Hecho ('{0,-10} {1}' -f $nombre, $(if ($pendiente[$nombre]) { 'se instalará' } else { 'ya está' })) }
if ($SoloComprobar) { exit 0 }

if (-not [Environment]::Is64BitOperatingSystem) { throw 'Hace falta Windows de 64 bits.' }
$administrador = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $administrador) {
    Write-Host 'Abre PowerShell como administrador (o usa INSTALAR.cmd) y vuelve a ejecutar.' -ForegroundColor Red
    exit 1
}
$reiniciar = $false

Paso '1. Visual C++'
Instalar (Archivo 'VC_redist.x64.exe') '/install /quiet /norestart' 'Visual C++'
Hecho 'Listo.'

Paso '2. PHP'
if ($pendiente['PHP']) {
    Expand-Archive -LiteralPath (Archivo 'php-8.5*.zip') -DestinationPath 'C:\php' -Force
    Hecho 'Descomprimido en C:\php.'
} else { Hecho 'C:\php ya tiene PHP: no se toca.' }

Paso '3. Apache'
if ($pendiente['Apache']) {
    if (Test-Path -LiteralPath 'C:\Apache24') { throw 'C:\Apache24 existe pero está incompleta. Renómbrala y vuelve a ejecutar.' }
    $temporal = Join-Path $env:TEMP 'kit-apache'
    if (Test-Path -LiteralPath $temporal) { Remove-Item -LiteralPath $temporal -Recurse -Force }
    Expand-Archive -LiteralPath (Archivo 'httpd-2.4*.zip') -DestinationPath $temporal
    Move-Item -LiteralPath (Join-Path $temporal 'Apache24') -Destination 'C:\Apache24'
    Remove-Item -LiteralPath $temporal -Recurse -Force
    Hecho 'Descomprimido en C:\Apache24.'
} else { Hecho 'C:\Apache24 ya está: no se toca.' }

Paso '4. MySQL'
if ($pendiente['MySQL']) {
    if (-not (Test-Path -LiteralPath (Join-Path $mysqlBin 'mysqld.exe'))) {
        Hecho 'Instalando (tarda unos minutos)...'
        Instalar-Msi (Archivo 'mysql-8.4*.msi') 'MySQL'
    }
    if (Test-Path -LiteralPath $datosMysql) {
        throw "Ya existe $datosMysql de una instalación anterior, pero no el servicio MySQL84. No se toca: configúralo a mano con MySQL Configurator."
    }
    do {
        $clave = Leer-Secreto 'Elige la contraseña de root de MySQL (8 caracteres o más). ANÓTALA'
        $repetida = Leer-Secreto 'Repítela'
        $valida = ($clave.Length -ge 8) -and ($clave -ceq $repetida)
        if (-not $valida) { Write-Host '    No coinciden o es demasiado corta.' -ForegroundColor Yellow }
    } until ($valida)
    # La contraseña va en una variable de entorno de este proceso, no en la línea de comandos.
    $env:MYSQL_PWD = $clave
    try {
        $proceso = Start-Process -FilePath (Join-Path $mysqlBin 'mysql_configurator.exe') -Wait -PassThru -NoNewWindow -ArgumentList `
            '--console --action=configure --port=3306 --windows-service-name=MySQL84 --windows-service-auto-start=true --open-windows-firewall=false'
    } finally {
        Remove-Item Env:\MYSQL_PWD
        $clave = $null; $repetida = $null
    }
    if ($proceso.ExitCode -ne 0 -or -not (Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue)) {
        Write-Host '    La configuración automática no terminó. Se abre MySQL Configurator: puerto 3306, servicio MySQL84, arranque automático.' -ForegroundColor Yellow
        Start-Process -FilePath (Join-Path $mysqlBin 'mysql_configurator.exe') -Wait
        if (-not (Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue)) { throw 'No quedó el servicio MySQL84. Vuelve a ejecutar este script.' }
    }
    Hecho 'Servicio MySQL84 listo.'
} else { Hecho 'El servicio MySQL84 ya existe: no se toca.' }

Paso '5. 7-Zip'
if ($pendiente['7-Zip']) { Instalar-Msi (Archivo '7z*.msi') '7-Zip'; Hecho 'Instalado.' } else { Hecho 'Ya está.' }

Paso '6. Tailscale'
if ($pendiente['Tailscale']) {
    Instalar-Msi (Archivo 'tailscale*.msi') 'Tailscale' 'TS_UNATTENDEDMODE=always'
    Hecho 'Instalado.'
} else { Hecho 'Ya está.' }

Write-Host ''
Write-Host 'Programas listos.' -ForegroundColor Green
if ($reiniciar) {
    Write-Host 'Windows necesita reiniciarse. Reinicia la PC y vuelve a abrir INSTALAR.cmd: seguirá donde se quedó.' -ForegroundColor Yellow
    exit 0
}
$instalador = @(Get-ChildItem -LiteralPath $Kit -Filter 'inventario-instalador-*.exe' -File)
if ($instalador.Count -ne 1) { throw "El kit debe tener exactamente un inventario-instalador-*.exe en $Kit." }
Write-Host 'Ahora se abre el instalador del inventario en otra ventana. Te pedirá la contraseña de root de MySQL.'
Start-Process -FilePath $instalador[0].FullName -Wait
exit 0
