<#
.SYNOPSIS
    Instala (o actualiza) el inventario en una computadora nueva a partir del paquete de scripts\empaquetar.ps1.

.DESCRIPTION
    Antes hay que instalar a mano PHP, Apache, MySQL, 7-Zip y Tailscale (docs\INSTALACION.md). Después,
    con el paquete descomprimido en cualquier carpeta, en PowerShell COMO ADMINISTRADOR:

        powershell -ExecutionPolicy Bypass -File <carpeta del paquete>\inventario\scripts\instalar.ps1

    Para ver qué falta sin cambiar nada (no hace falta ser administrador):

        powershell -ExecutionPolicy Bypass -File <carpeta del paquete>\inventario\scripts\instalar.ps1 -SoloComprobar

    Pasos (cada uno se salta si ya está hecho; se puede volver a ejecutar sin riesgo):
      1. Copia el programa a C:\inventario. Conserva .env y storage (datos, imágenes y registros).
      2. php.ini: extensiones, zona horaria y tamaño de subida.
      3. Apache: escribe httpd.conf (plantilla scripts\plantillas\httpd.conf) y lo instala como servicio.
      4. MySQL: solo escucha en 127.0.0.1 y sin el protocolo X.
      5. .env: nombre, clave de la aplicación y contraseñas aleatorias de las cuentas de MySQL.
      6. Base de datos: cuentas (con la contraseña de root, que se pide y no se guarda), tablas y permisos.
      7. Tailscale: publica el programa en la red privada y ajusta la dirección (APP_URL).
      8. Arranca Apache y comprueba que responde.
      9. Primer administrador, si todavía no hay ninguno.
     10. Inventario.exe y sus accesos directos (scripts\instalar-control.ps1).
     11. Copias de seguridad programadas (scripts\instalar-respaldo.ps1), si aún no están instaladas.

    Para ACTUALIZAR una instalación: arma un paquete nuevo, descomprímelo y ejecuta su instalar.ps1. Se
    copian los archivos nuevos, se aplican las migraciones y los permisos; los datos no se tocan.

    Opciones:
      -Nombre "Bodega X"      nombre que muestra la aplicación (solo en la primera instalación).
      -DestinoCopias <ruta>   carpeta de las copias (por defecto D:\Respaldos\Inventario si existe D:).
      -SinCopias              no instala las copias ahora.
      -SinTailscale           no toca Tailscale (el programa queda solo en http://127.0.0.1:8080).
    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [string]$Proyecto = 'C:\inventario',
    [string]$CarpetaPhp = 'C:\php',
    [string]$CarpetaApache = 'C:\Apache24',
    [string]$ServicioApache = 'Apache2.4',
    [string]$ServicioMysql = 'MySQL84',
    [string]$Nombre,
    [string]$DestinoCopias,
    [switch]$SinCopias,
    [switch]$SinTailscale,
    [switch]$SoloComprobar
)

$ErrorActionPreference = 'Stop'
$utf8SinBom = New-Object Text.UTF8Encoding($false)
$latin1 = [Text.Encoding]::GetEncoding(28591)   # php.ini y my.ini pueden traer bytes que no son UTF-8: se conservan tal cual.
$origen = Split-Path -Parent $PSScriptRoot
$php = Join-Path $CarpetaPhp 'php.exe'
$phpIni = Join-Path $CarpetaPhp 'php.ini'
$httpd = Join-Path $CarpetaApache 'bin\httpd.exe'
$sieteZip = 'C:\Program Files\7-Zip\7z.exe'
$tailscale = 'C:\Program Files\Tailscale\tailscale.exe'
$extensiones = 'curl', 'exif', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'sodium', 'zip'

function Paso([string]$texto) { Write-Host ''; Write-Host $texto -ForegroundColor Cyan }

function Ejecutar([string]$exe, [string[]]$argumentos, [string]$descripcion) {
    # Los avisos en stderr no detienen el script; solo el código de salida.
    $anterior = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $exe @argumentos 2>&1 | ForEach-Object { "    $_" } | Write-Host } finally { $ErrorActionPreference = $anterior }
    if ($LASTEXITCODE -ne 0) { throw "$descripcion falló (código $LASTEXITCODE)." }
}

function Artisan([string[]]$argumentos, [string]$descripcion) {
    Push-Location $Proyecto
    try { Ejecutar $php (@('artisan') + $argumentos) $descripcion } finally { Pop-Location }
}

function Leer-Secreto([string]$pregunta) {
    $segura = Read-Host -Prompt $pregunta -AsSecureString
    $puntero = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($segura)
    try { return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($puntero) }
    finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($puntero) }
}

function Clave-Aleatoria([int]$largo = 32) {
    # Solo letras y números: no necesitan escaparse ni en .env ni en SQL.
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
    $bytes = New-Object byte[] $largo
    $generador = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $generador.GetBytes($bytes) } finally { $generador.Dispose() }
    return -join ($bytes | ForEach-Object { $alfabeto[$_ % $alfabeto.Length] })
}

function Fijar-Linea([string]$texto, [string]$patron, [string]$linea, [string]$comentario = ';', [string]$seccion) {
    # Si hay una línea activa con la clave, se reemplaza; si solo hay comentadas, se activa la primera;
    # si no hay ninguna, se añade tras la cabecera de $seccion (o al final).
    $activa = [regex]::Match($texto, "(?m)^[ \t]*$patron[^\r\n]*")
    if ($activa.Success) { return $texto.Remove($activa.Index, $activa.Length).Insert($activa.Index, $linea) }
    $comentada = [regex]::Match($texto, "(?m)^[ \t]*$([regex]::Escape($comentario))[ \t]*$patron[^\r\n]*")
    if ($comentada.Success) { return $texto.Remove($comentada.Index, $comentada.Length).Insert($comentada.Index, $linea) }
    if ($seccion) {
        $cabecera = [regex]::Match($texto, "(?m)^\[$([regex]::Escape($seccion))\][ \t]*\r?\n")
        if ($cabecera.Success) { return $texto.Insert($cabecera.Index + $cabecera.Length, "$linea`r`n") }
    }
    return $texto.TrimEnd() + "`r`n$linea`r`n"
}

function Leer-Env([string]$texto, [string]$clave) {
    $m = [regex]::Match($texto, "(?m)^$([regex]::Escape($clave))=(.*)$")
    if (-not $m.Success) { return $null }
    return $m.Groups[1].Value.Trim().Trim('"')
}

function Fijar-Env([string]$texto, [string]$clave, [string]$valor, [string]$despuesDe) {
    $m = [regex]::Match($texto, "(?m)^$([regex]::Escape($clave))=[^\r\n]*")
    if ($m.Success) { return $texto.Remove($m.Index, $m.Length).Insert($m.Index, "$clave=$valor") }
    if ($despuesDe) {
        $ancla = [regex]::Match($texto, "(?m)^$([regex]::Escape($despuesDe))=[^\r\n]*\r?\n")
        if ($ancla.Success) { return $texto.Insert($ancla.Index + $ancla.Length, "$clave=$valor`r`n") }
    }
    return $texto.TrimEnd() + "`r`n$clave=$valor`r`n"
}

function Ruta-MyIni {
    $servicio = Get-CimInstance Win32_Service -Filter "Name='$ServicioMysql'"
    if ($null -eq $servicio) { return $null }
    $m = [regex]::Match($servicio.PathName, '--defaults-file=(?:"([^"]+)"|(\S+))')
    if (-not $m.Success) { return $null }
    if ($m.Groups[1].Success) { return $m.Groups[1].Value }
    return $m.Groups[2].Value
}

function Ruta-Mysql {
    $servicio = Get-CimInstance Win32_Service -Filter "Name='$ServicioMysql'"
    if ($null -eq $servicio) { return $null }
    $exe = [regex]::Match($servicio.PathName, '^"?([^"]+?mysqld\.exe)').Groups[1].Value
    return (Join-Path (Split-Path -Parent $exe) 'mysql.exe')
}

function Mysql-Root([string]$sql, [string]$claveRoot, [string]$descripcion) {
    # La contraseña va en un archivo de opciones temporal, nunca en la línea de comandos.
    $cnf = [IO.Path]::GetTempFileName()
    try {
        $escapada = $claveRoot.Replace('\', '\\').Replace('"', '\"')
        [IO.File]::WriteAllText($cnf, "[client]`r`nuser=root`r`nhost=127.0.0.1`r`npassword=`"$escapada`"`r`n", $utf8SinBom)
        $anterior = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        $OutputEncoding = $utf8SinBom   # Windows PowerShell envía ASCII por defecto a los programas.
        try { $salida = $sql | & (Ruta-Mysql) "--defaults-extra-file=$cnf" '--default-character-set=utf8mb4' 2>&1 } finally { $ErrorActionPreference = $anterior }
        if ($LASTEXITCODE -ne 0) { throw "$descripcion falló: $(($salida | ForEach-Object { "$_" }) -join ' ')" }
    } finally { Remove-Item -LiteralPath $cnf -Force -ErrorAction SilentlyContinue }
}

function Pedir-ClaveRoot {
    while ($true) {
        $clave = Leer-Secreto 'Contraseña de root de MySQL (la elegiste al instalar MySQL; no se guarda)'
        try { Mysql-Root 'SELECT 1;' $clave 'Entrar en MySQL'; return $clave }
        catch {
            # 1045: contraseña equivocada. Cualquier otro fallo no se arregla volviendo a escribirla.
            if ($_.Exception.Message -notmatch '1045') { throw }
            Write-Host '    Esa contraseña no es correcta. Escríbela otra vez.' -ForegroundColor Yellow
        }
    }
}

function Estado-Tailscale {
    try { $estado = (& $tailscale status --json 2>$null | Out-String) | ConvertFrom-Json } catch { return $null }
    if ($estado -and $estado.BackendState -eq 'Running' -and $estado.Self.DNSName) { return $estado }
}

function Sql-Cuentas([string]$plantilla, [string]$claveApp, [string]$claveMigra, [string]$claveBackup, [bool]$fijarBackup) {
    # 01_cuentas.sql sin comentarios (llevan «;») ni lo de las pruebas automatizadas (inventario_test).
    $sinComentarios = ($plantilla -split "`n" | Where-Object { $_.Trim() -notmatch '^--' }) -join "`n"
    $sentencias = $sinComentarios -split ';' | Where-Object { $_.Trim() -and $_ -notmatch 'inventario_test' }
    $sql = (($sentencias | ForEach-Object { $_.Trim() + ';' }) -join "`r`n")
    $sql = $sql.Replace('CAMBIAR_APP', $claveApp).Replace('CAMBIAR_MIGRA', $claveMigra).Replace('CAMBIAR_BACKUP', $claveBackup)
    # CREATE USER IF NOT EXISTS no cambia la contraseña de una cuenta que ya existe: se sincroniza con .env.
    $sql += "`r`nALTER USER 'inventario_app'@'127.0.0.1' IDENTIFIED BY '$claveApp';"
    $sql += "`r`nALTER USER 'inventario_migra'@'127.0.0.1' IDENTIFIED BY '$claveMigra';"
    if ($fijarBackup) { $sql += "`r`nALTER USER 'inventario_backup'@'127.0.0.1' IDENTIFIED BY '$claveBackup';" }
    return $sql + "`r`n"
}

function Requisitos {
    $faltan = @()
    if (-not (Test-Path -LiteralPath $php)) { $faltan += "PHP 8.5 Thread Safe x64 en $CarpetaPhp (falta php.exe)" }
    elseif (-not (Test-Path -LiteralPath (Join-Path $CarpetaPhp 'php8apache2_4.dll'))) { $faltan += "php8apache2_4.dll en $CarpetaPhp (¿bajaste la versión Non Thread Safe?)" }
    if (-not (Test-Path -LiteralPath $httpd)) { $faltan += "Apache 2.4 en $CarpetaApache (falta bin\httpd.exe)" }
    if (-not (Get-Service -Name $ServicioMysql -ErrorAction SilentlyContinue)) { $faltan += "MySQL 8.4 instalado como servicio «$ServicioMysql»" }
    elseif (-not (Test-Path -LiteralPath (Ruta-Mysql))) { $faltan += 'mysql.exe junto a mysqld.exe' }
    if (-not $SinCopias -and -not (Test-Path -LiteralPath $sieteZip)) { $faltan += "7-Zip en C:\Program Files\7-Zip (o usa -SinCopias)" }
    if (-not $SinTailscale -and -not (Test-Path -LiteralPath $tailscale)) { $faltan += 'Tailscale (o usa -SinTailscale)' }
    if (-not (Test-Path -LiteralPath (Join-Path $origen 'vendor\autoload.php'))) { $faltan += "el paquete completo: $origen no trae vendor\ (ármalo con scripts\empaquetar.ps1)" }
    return ,$faltan
}

# Permite cargar las funciones sin ejecutar nada (pruebas): . .\instalar.ps1
if ($MyInvocation.InvocationName -eq '.') { return }

# --- Comprobaciones previas -------------------------------------------------------------------------------
$faltan = Requisitos
if ($faltan.Count -gt 0) {
    Write-Host 'Falta instalar o preparar (docs\INSTALACION.md, «Antes de empezar»):' -ForegroundColor Red
    $faltan | ForEach-Object { Write-Host "  - $_" }
    exit 1
}
if (Test-Path -LiteralPath (Join-Path $Proyecto '.git')) {
    Write-Host "$Proyecto es una copia de desarrollo (tiene .git). Este script es para una computadora nueva; aquí no se ejecuta." -ForegroundColor Red
    exit 1
}
if ($SoloComprobar) {
    Write-Host 'Requisitos completos. Ejecuta el script sin -SoloComprobar, como administrador.' -ForegroundColor Green
    if (Test-Path -LiteralPath (Join-Path $Proyecto '.env')) { Write-Host "Ya hay una instalación en ${Proyecto}: se actualizaría." }
    exit 0
}
$administrador = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $administrador) {
    Write-Host 'Abre PowerShell como administrador (clic derecho > Ejecutar como administrador) y vuelve a ejecutar este script.' -ForegroundColor Red
    exit 1
}

$archivoEnv = Join-Path $Proyecto '.env'
$primeraVez = -not (Test-Path -LiteralPath $archivoEnv)
$apacheExiste = [bool](Get-Service -Name $ServicioApache -ErrorAction SilentlyContinue)

# --- 1. Programa ------------------------------------------------------------------------------------------
Paso '1. Copiando el programa'
if ($apacheExiste -and (Get-Service $ServicioApache).Status -eq 'Running') {
    Write-Host '    Deteniendo Apache mientras se copian los archivos...'
    Stop-Service -Name $ServicioApache -Force
}
if ((Resolve-Path -LiteralPath $origen).Path.TrimEnd('\') -ieq $Proyecto.TrimEnd('\')) {
    Write-Host "    El paquete ya está en $Proyecto."
} else {
    # Espejo del paquete, salvo .env, storage (datos, imágenes, sesiones y registros de esta instalación) e
    # Inventario.exe, que se compila en cada PC y puede estar abierto.
    & robocopy $origen $Proyecto /MIR /XD (Join-Path $Proyecto 'storage') (Join-Path $origen 'storage') /XF '.env' 'Inventario.exe' /R:3 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "No se pudo copiar el programa a $Proyecto (robocopy $LASTEXITCODE)." }
    # storage: solo se añade lo que falte (carpetas vacías del paquete); nunca se borra nada.
    & robocopy (Join-Path $origen 'storage') (Join-Path $Proyecto 'storage') /E /XC /XN /XO /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "No se pudo preparar $Proyecto\storage (robocopy $LASTEXITCODE)." }
    Write-Host "    Copiado a $Proyecto."
}

# --- 2. PHP -----------------------------------------------------------------------------------------------
Paso '2. Configurando PHP'
if (-not (Test-Path -LiteralPath $phpIni)) {
    Copy-Item -LiteralPath (Join-Path $CarpetaPhp 'php.ini-production') -Destination $phpIni
    Write-Host '    php.ini creado a partir de php.ini-production.'
} elseif (-not (Test-Path -LiteralPath "$phpIni.antes-inventario")) {
    Copy-Item -LiteralPath $phpIni -Destination "$phpIni.antes-inventario"
}
$texto = [IO.File]::ReadAllText($phpIni, $latin1)
$texto = Fijar-Linea $texto 'extension_dir\s*=' "extension_dir = `"$($CarpetaPhp.Replace('\', '/'))/ext`""
foreach ($extension in $extensiones) { $texto = Fijar-Linea $texto "extension\s*=\s*(php_)?$extension(\.dll)?\s*(?=\r?$)" "extension=$extension" }
$texto = Fijar-Linea $texto 'date\.timezone\s*=' 'date.timezone = America/Guayaquil'
$texto = Fijar-Linea $texto 'upload_max_filesize\s*=' 'upload_max_filesize = 10M'
$texto = Fijar-Linea $texto 'post_max_size\s*=' 'post_max_size = 12M'
$texto = Fijar-Linea $texto 'opcache\.enable\s*=' 'opcache.enable=1'
$texto = Fijar-Linea $texto 'expose_php\s*=' 'expose_php = Off'
[IO.File]::WriteAllText($phpIni, $texto, $latin1)
$cargadas = (& $php -c $phpIni -r "echo implode(',', array_map('strtolower', get_loaded_extensions()));" 2>$null) -split ','
$noCargan = @($extensiones | Where-Object { $cargadas -notcontains $_ })
if ($noCargan.Count -gt 0) { throw "PHP no carga: $($noCargan -join ', '). Revisa que existan en $CarpetaPhp\ext y que esté instalado Visual C++ Redistributable x64." }
Write-Host "    Extensiones: $($extensiones -join ', ')."

# --- 3. Apache --------------------------------------------------------------------------------------------
Paso '3. Configurando Apache'
$httpdConf = Join-Path $CarpetaApache 'conf\httpd.conf'
$plantilla = Join-Path $Proyecto 'scripts\plantillas\httpd.conf'
if ((Test-Path -LiteralPath $httpdConf) -and -not (Test-Path -LiteralPath "$httpdConf.antes-inventario")) {
    Copy-Item -LiteralPath $httpdConf -Destination "$httpdConf.antes-inventario"
}
$conf = [IO.File]::ReadAllText($plantilla, $utf8SinBom)
$conf = $conf.Replace('C:/Apache24', $CarpetaApache.Replace('\', '/')).Replace('C:/inventario', $Proyecto.Replace('\', '/')).Replace('C:/php', $CarpetaPhp.Replace('\', '/'))
[IO.File]::WriteAllText($httpdConf, $conf, $utf8SinBom)
Ejecutar $httpd @('-t') 'La comprobación de httpd.conf'
if (-not $apacheExiste) {
    Ejecutar $httpd @('-k', 'install', '-n', $ServicioApache) 'Instalar el servicio de Apache'
}
Set-Service -Name $ServicioApache -StartupType Automatic
# Las extensiones de PHP cargan DLL de la carpeta de PHP (OpenSSL, ICU, sodium...). El PATH del sistema
# no llega a los servicios hasta reiniciar Windows, así que el servicio de Apache lleva el suyo.
$rutaPhp = $CarpetaPhp.TrimEnd('\')
$pathMaquina = [Environment]::GetEnvironmentVariable('Path', 'Machine')
if (($pathMaquina -split ';' | ForEach-Object { $_.TrimEnd('\') }) -notcontains $rutaPhp) {
    [Environment]::SetEnvironmentVariable('Path', "$($pathMaquina.TrimEnd(';'));$rutaPhp", 'Machine')
    Write-Host "    $rutaPhp añadido al PATH del sistema (para usar php en la consola)."
}
$sistema = $env:SystemRoot
New-ItemProperty -Path "HKLM:\SYSTEM\CurrentControlSet\Services\$ServicioApache" -Name 'Environment' -PropertyType MultiString `
    -Value @("PATH=$rutaPhp;$sistema\system32;$sistema;$sistema\System32\Wbem") -Force | Out-Null

# --- 4. MySQL ---------------------------------------------------------------------------------------------
Paso '4. Configurando MySQL'
$myIni = Ruta-MyIni
if ($myIni -and (Test-Path -LiteralPath $myIni)) {
    $antes = [IO.File]::ReadAllText($myIni, $latin1)
    $texto = $antes
    if ($texto -notmatch '(?m)^[ \t]*bind-address[ \t]*=[ \t]*127\.0\.0\.1') { $texto = Fijar-Linea $texto 'bind-address\s*=' 'bind-address=127.0.0.1' '#' 'mysqld' }
    if ($texto -notmatch '(?m)^[ \t]*mysqlx[ \t]*=[ \t]*(OFF|0)\b') { $texto = Fijar-Linea $texto 'mysqlx\s*=' 'mysqlx=OFF' '#' 'mysqld' }
    if ($texto -ne $antes) {
        Copy-Item -LiteralPath $myIni -Destination "$myIni.antes-inventario" -Force
        [IO.File]::WriteAllText($myIni, $texto, $latin1)
        Write-Host '    my.ini: solo 127.0.0.1 y sin protocolo X. Reiniciando MySQL...'
        Restart-Service -Name $ServicioMysql -Force
    } else { Write-Host '    my.ini ya estaba bien.' }
} else {
    Write-Host "    Aviso: no se encontró my.ini del servicio $ServicioMysql; revisa a mano bind-address=127.0.0.1 y mysqlx=OFF." -ForegroundColor Yellow
}
Set-Service -Name $ServicioMysql -StartupType Automatic
if ((Get-Service $ServicioMysql).Status -ne 'Running') { Start-Service -Name $ServicioMysql }
(Get-Service $ServicioMysql).WaitForStatus('Running', [TimeSpan]::FromSeconds(60))

# --- 5. .env ----------------------------------------------------------------------------------------------
Paso '5. Configuración de la aplicación (.env)'
if ($primeraVez) {
    if (-not $Nombre) { $Nombre = Read-Host 'Nombre que mostrará la aplicación (Enter = Inventario)' }
    if (-not $Nombre) { $Nombre = 'Inventario' }
    $contenidoEnv = [IO.File]::ReadAllText((Join-Path $Proyecto '.env.example'), $utf8SinBom)
    $contenidoEnv = Fijar-Env $contenidoEnv 'APP_NAME' ('"' + $Nombre.Replace('"', '') + '"')
    $contenidoEnv = Fijar-Env $contenidoEnv 'APP_ENV' 'production'
    $contenidoEnv = Fijar-Env $contenidoEnv 'APP_DEBUG' 'false'
    $contenidoEnv = Fijar-Env $contenidoEnv 'APP_URL' 'http://127.0.0.1:8080'
    $contenidoEnv = Fijar-Env $contenidoEnv 'DB_PASSWORD' (Clave-Aleatoria)
    $contenidoEnv = Fijar-Env $contenidoEnv 'DB_MIGRA_PASSWORD' (Clave-Aleatoria)
    $contenidoEnv = Fijar-Env $contenidoEnv 'SESSION_SECURE_COOKIE' 'false' 'SESSION_ENCRYPT'
    [IO.File]::WriteAllText($archivoEnv, $contenidoEnv, $utf8SinBom)
    Artisan @('key:generate', '--force') 'Generar la clave de la aplicación'
    Write-Host '    .env creado con contraseñas aleatorias (no hace falta anotarlas: solo las usa el programa).'
} else {
    Write-Host '    .env ya existe: se conserva.'
}
$contenidoEnv = [IO.File]::ReadAllText($archivoEnv, $utf8SinBom)
$claveApp = Leer-Env $contenidoEnv 'DB_PASSWORD'
$claveMigra = Leer-Env $contenidoEnv 'DB_MIGRA_PASSWORD'
if (-not $claveApp -or -not $claveMigra) { throw "Faltan DB_PASSWORD o DB_MIGRA_PASSWORD en $archivoEnv." }

# --- 6. Base de datos -------------------------------------------------------------------------------------
Paso '6. Base de datos'
$tareaCopias = Get-ScheduledTask -TaskName 'InventarioRespaldo' -ErrorAction SilentlyContinue
$instalarCopias = (-not $SinCopias) -and -not ($tareaCopias -and (Test-Path -LiteralPath 'C:\ProgramData\InventarioRespaldo\mysql-backup.cnf'))
$claveBackup = Clave-Aleatoria
$claveRoot = Pedir-ClaveRoot
Mysql-Root (Sql-Cuentas ([IO.File]::ReadAllText((Join-Path $Proyecto 'database\sql\01_cuentas.sql'), $utf8SinBom)) $claveApp $claveMigra $claveBackup $instalarCopias) $claveRoot 'Crear la base y las cuentas'
Write-Host '    Base inventario y cuentas listas.'
Artisan @('migrate', '--database=migraciones', '--force') 'Las migraciones'
Mysql-Root ([IO.File]::ReadAllText((Join-Path $Proyecto 'database\sql\02_permisos_app.sql'), $utf8SinBom)) $claveRoot 'Los permisos de inventario_app'
$claveRoot = $null
Artisan @('inventario:verificar-permisos') 'La comprobación de permisos'
Artisan @('view:clear') 'Limpiar vistas compiladas'

# --- 7. Tailscale -----------------------------------------------------------------------------------------
Paso '7. Acceso por Tailscale'
$contenidoEnv = [IO.File]::ReadAllText($archivoEnv, $utf8SinBom)
if ($SinTailscale) {
    Write-Host '    Omitido (-SinTailscale).'
} else {
    $estado = Estado-Tailscale
    if (-not $estado) {
        Write-Host '    Falta iniciar sesión en Tailscale. Se abre ahora: búscalo junto al reloj, pulsa «Log in» y usa la cuenta de la tablet.' -ForegroundColor Yellow
        # Con explorer.exe se abre con los permisos normales del usuario, no como administrador.
        Start-Process -FilePath (Join-Path $env:SystemRoot 'explorer.exe') -ArgumentList ('"{0}"' -f (Join-Path (Split-Path -Parent $tailscale) 'tailscale-ipn.exe'))
        while (-not $estado) {
            if ((Read-Host '    Cuando ya tengas la sesión iniciada pulsa Enter (o escribe S para seguir sin la tablet)').Trim() -ieq 's') { break }
            $estado = Estado-Tailscale
            if (-not $estado) { Write-Host '    Tailscale todavía no está conectado.' -ForegroundColor Yellow }
        }
    }
    if ($estado) {
        Write-Host '    Si aparece una dirección para activar «Serve», ábrela en el navegador y acepta; la instalación sigue sola.'
        $url = 'https://' + $estado.Self.DNSName.TrimEnd('.')
        Ejecutar $tailscale @('serve', '--bg', 'http://127.0.0.1:8080') 'tailscale serve'
        $contenidoEnv = Fijar-Env $contenidoEnv 'APP_URL' $url
        $contenidoEnv = Fijar-Env $contenidoEnv 'SESSION_SECURE_COOKIE' 'true' 'SESSION_ENCRYPT'
        [IO.File]::WriteAllText($archivoEnv, $contenidoEnv, $utf8SinBom)
        Write-Host "    Publicado en $url (solo dentro de tu red Tailscale)."
    } else {
        Write-Host '    La tablet queda sin acceso. Para dárselo, inicia sesión en Tailscale y vuelve a abrir este instalador.' -ForegroundColor Yellow
    }
}

# --- 8. Arranque ------------------------------------------------------------------------------------------
Paso '8. Arrancando Apache'
Start-Service -Name $ServicioApache
(Get-Service $ServicioApache).WaitForStatus('Running', [TimeSpan]::FromSeconds(60))
Start-Sleep -Seconds 3
try { $codigo = (Invoke-WebRequest -Uri 'http://127.0.0.1:8080/up' -UseBasicParsing -TimeoutSec 20).StatusCode } catch { $codigo = 'sin respuesta' }
if ($codigo -ne 200) { throw "Apache arrancó pero http://127.0.0.1:8080/up responde: $codigo. Revisa $CarpetaApache\logs y $Proyecto\storage\logs." }
Write-Host '    El programa responde.'

# --- 9. Primer administrador ------------------------------------------------------------------------------
Paso '9. Usuarios'
Push-Location $Proyecto
try { $administradores = (& $php artisan tinker --execute "echo \App\Models\User::where('rol', 'admin')->count();" 2>$null | Select-Object -Last 1) } finally { Pop-Location }
if ("$administradores".Trim() -eq '0') {
    Write-Host '    Crea tu usuario de ADMINISTRADOR. Con este correo y esta contraseña entrarás en el programa.'
    while ($true) {
        Push-Location $Proyecto
        try { & $php artisan usuarios:crear --admin } finally { Pop-Location }
        if ($LASTEXITCODE -eq 0) { break }
        if ((Read-Host '    No se creó. Pulsa Enter para intentarlo otra vez (o escribe S para dejarlo para después)').Trim() -ieq 's') {
            Write-Host '    Sin administrador no se puede entrar: vuelve a abrir este instalador para crearlo.' -ForegroundColor Yellow
            break
        }
    }
} else {
    Write-Host "    Ya hay $("$administradores".Trim()) administrador(es)."
}

# --- 10. Ventana para encender y apagar -------------------------------------------------------------------
Paso '10. Inventario.exe'
# En otro proceso: no es imprescindible y un fallo aquí no debe dar por mala la instalación.
& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $Proyecto 'scripts\instalar-control.ps1') | ForEach-Object { "    $_" } | Write-Host
if ($LASTEXITCODE -ne 0) { Write-Host "    No se creó. Después abre «Crear accesos directos.cmd» en $Proyecto." -ForegroundColor Yellow }
Write-Host "    Si usas otra cuenta de Windows, abre en ella «Crear accesos directos.cmd», en $Proyecto."

# --- 11. Copias de seguridad ------------------------------------------------------------------------------
Paso '11. Copias de seguridad'
if ($SinCopias) {
    Write-Host '    Omitidas (-SinCopias). Instálalas después ejecutando de nuevo este script sin -SinCopias.' -ForegroundColor Yellow
} elseif (-not $instalarCopias) {
    Write-Host '    Ya estaban instaladas (tarea InventarioRespaldo).'
} else {
    if (-not $DestinoCopias) {
        # Solo un disco interno (tipo 3): D: puede ser la memoria USB del kit o un lector de discos.
        if (Get-CimInstance Win32_LogicalDisk -Filter "DeviceID='D:' AND DriveType=3") { $DestinoCopias = 'D:\Respaldos\Inventario' }
        else {
            $DestinoCopias = 'C:\Respaldos\Inventario'
            Write-Host '    Aviso: no hay un segundo disco interno (D:). Las copias irán a C:, el mismo disco del sistema: no protegen ante un fallo del disco.' -ForegroundColor Yellow
        }
    }
    $segura = ConvertTo-SecureString $claveBackup -AsPlainText -Force
    $claveBackup = $null
    & (Join-Path $Proyecto 'scripts\instalar-respaldo.ps1') -Destino $DestinoCopias -ClaveMysqlBackup $segura
    if ($LASTEXITCODE -ne 0) { Write-Host '    Las copias no quedaron bien. Revisa el mensaje anterior y vuelve a ejecutar este script.' -ForegroundColor Red; exit 1 }
}

Write-Host ''
$contenidoEnv = [IO.File]::ReadAllText($archivoEnv, $utf8SinBom)
Write-Host "Instalación terminada. Entra en $(Leer-Env $contenidoEnv 'APP_URL')" -ForegroundColor Green
Write-Host 'Para abrirlo: doble clic en «Inventario», en el escritorio, y pulsa «Abrir el inventario».'
Write-Host "Antes de usarlo en serio (se explica en $Proyecto\docs\INSTALACION.md, sección 4):"
Write-Host '  - Reinicia la PC y comprueba que el inventario vuelve solo.'
Write-Host '  - Instala Tailscale en la tablet con la misma cuenta, y activa «Disable key expiry» para esta PC en su web.'
Write-Host '  - Guarda la contraseña de cifrado de las copias fuera de esta PC.'
exit 0
