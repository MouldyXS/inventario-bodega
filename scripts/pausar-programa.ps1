<#
.SYNOPSIS
    Detiene Apache, MySQL y Tailscale para usar el PC con normalidad, sin desinstalar nada (o los vuelve a iniciar con -Reanudar).

.DESCRIPTION
    Ejecutar en PowerShell COMO ADMINISTRADOR:

        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\pausar-programa.ps1
        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\pausar-programa.ps1 -Reanudar
        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\pausar-programa.ps1 -SoloComprobar

    Solo detiene los servicios Apache2.4, MySQL84 y Tailscale en esta sesión de Windows. NO cambia su
    tipo de inicio (siguen en Automático) ni toca archivos, base de datos, tarea de copias o configuración.
    Al reiniciar el PC arrancan solos y el programa vuelve a estar disponible, sin ejecutar nada más.
    Con -Reanudar se inician sin reiniciar el PC.

    Antes de detener nada lanza la tarea InventarioRespaldo y espera su resultado. Si la copia falla, no detiene nada.
    Mientras está en pausa la tablet no tiene acceso y las copias de las 13:00 y las 23:30 fallan.

    Opciones:
      -ConservarTailscale  no detiene Tailscale (útil si lo usas para otras cosas; la tablet seguirá sin acceso).
      -SinCopia            detiene sin hacer antes la copia de seguridad.
      -SoloComprobar       muestra el estado sin cambiar nada (no hace falta ser administrador).

    Termina con código 0 si todo fue bien, 2 si hay una copia de seguridad en curso, 3 si la copia previa falló
    (no se detuvo nada) y 1 en cualquier otro error
    (los usa la ventana scripts\control\control.ps1).

    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [switch]$Reanudar,
    [switch]$ConservarTailscale,
    [switch]$SinCopia,
    [switch]$SoloComprobar
)

$ErrorActionPreference = 'Stop'

# Orden de parada: primero lo que usa la base de datos, después la base de datos y por último el acceso remoto.
$servicios = @('Apache2.4', 'MySQL84')
if (-not $ConservarTailscale) { $servicios += 'Tailscale' }

$estadoCopia = Join-Path (Split-Path -Parent $PSScriptRoot) 'storage\app\respaldo-estado.json'

# Lanza la tarea de copias y espera su resultado, que respaldo.ps1 escribe al terminar. Devuelve $false si falló.
function Hacer-Copia([int]$Minutos = 5) {
    if ((Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue).Status -ne 'Running') { return $true }   # nada nuevo que copiar
    $inicio = Get-Date
    try { Start-ScheduledTask -TaskName 'InventarioRespaldo' -ErrorAction Stop }
    catch { Write-Host "No se pudo iniciar la copia: $($_.Exception.Message)" -ForegroundColor Red; return $false }
    while ((Get-Date) -lt $inicio.AddMinutes($Minutos)) {
        Start-Sleep -Milliseconds 500
        try { $estado = Get-Content -LiteralPath $estadoCopia -Raw -ErrorAction Stop | ConvertFrom-Json } catch { continue }   # aún no existe o se está escribiendo
        if ([datetime]$estado.ultimo_intento -gt $inicio) {
            if (-not $estado.ok) { Write-Host "La copia falló: $($estado.error)" -ForegroundColor Red }
            return [bool]$estado.ok
        }
    }
    Write-Host "La copia no terminó en $Minutos minutos." -ForegroundColor Red
    return $false
}

function Mostrar-Estado {
    foreach ($nombre in 'Apache2.4', 'MySQL84', 'Tailscale') {
        $servicio = Get-Service -Name $nombre -ErrorAction SilentlyContinue
        if ($null -eq $servicio) { Write-Host ('  {0,-10} no existe' -f $nombre) -ForegroundColor Yellow; continue }
        Write-Host ('  {0,-10} {1,-9} (inicio: {2})' -f $nombre, $servicio.Status, $servicio.StartType)
    }
}

if ($SoloComprobar) {
    Write-Host 'Estado actual:'
    Mostrar-Estado
    exit 0
}

$administrador = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $administrador) {
    Write-Host 'Abre PowerShell como administrador y vuelve a ejecutar este script.' -ForegroundColor Red
    exit 1
}

if ($Reanudar) {
    # Orden inverso: base de datos, aplicación y acceso remoto.
    foreach ($nombre in 'MySQL84', 'Apache2.4', 'Tailscale') {
        $servicio = Get-Service -Name $nombre
        if ($servicio.Status -ne 'Running') {
            Write-Host "Iniciando $nombre..."
            Start-Service -Name $nombre
        }
        $servicio.WaitForStatus('Running', [TimeSpan]::FromSeconds(60))
    }

    try {
        $respuesta = Invoke-WebRequest -Uri 'http://127.0.0.1:8080/login' -UseBasicParsing -TimeoutSec 15
        Write-Host "Programa en marcha (HTTP $($respuesta.StatusCode))." -ForegroundColor Green
    } catch {
        Write-Host 'Los servicios están iniciados, pero la aplicación aún no responde. Espera unos segundos y abre http://127.0.0.1:8080' -ForegroundColor Yellow
    }
    Mostrar-Estado
    exit 0
}

# No cortar una copia de seguridad en curso: dejaría un respaldo incompleto.
$copia = Get-ScheduledTask -TaskName 'InventarioRespaldo' -ErrorAction SilentlyContinue
if ($copia -and $copia.State -eq 'Running') {
    Write-Host 'Hay una copia de seguridad en curso. Espera a que termine y vuelve a ejecutar este script.' -ForegroundColor Red
    exit 2
}

if (-not $SinCopia) {
    if (-not $copia) { Write-Host 'No hay tarea de copias instalada: se detiene sin hacer una copia.' -ForegroundColor Yellow }
    else {
        Write-Host 'Haciendo una copia de seguridad antes de detener...'
        if (-not (Hacer-Copia)) {
            Write-Host 'No se detuvo nada. Para detener sin copia, usa -SinCopia.' -ForegroundColor Red
            exit 3
        }
    }
}

foreach ($nombre in $servicios) {
    $servicio = Get-Service -Name $nombre -ErrorAction SilentlyContinue
    if ($null -eq $servicio) { Write-Host "$nombre no existe; se omite." -ForegroundColor Yellow; continue }
    if ($servicio.Status -eq 'Stopped') { continue }
    Write-Host "Deteniendo $nombre..."
    Stop-Service -Name $nombre -Force
    $servicio.WaitForStatus('Stopped', [TimeSpan]::FromSeconds(90))
}

Write-Host 'Programa en pausa. Nada se ha desinstalado ni cambiado.' -ForegroundColor Green
Write-Host 'Vuelve solo al reiniciar el PC, o ahora con: pausar-programa.ps1 -Reanudar'
Mostrar-Estado
