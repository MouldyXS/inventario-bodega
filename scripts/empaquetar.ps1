<#
.SYNOPSIS
    Prepara un paquete .zip del inventario listo para instalar en otra computadora con scripts\instalar.ps1.

.DESCRIPTION
    Ejecutar en ESTE PC (el de desarrollo), sin necesidad de administrador:

        powershell -ExecutionPolicy Bypass -File C:\inventario\scripts\empaquetar.ps1

    Pasos:
      1. Exige que no haya cambios sin confirmar en Git: el paquete se arma con el último commit (HEAD).
      2. Exporta el código (git archive) a una carpeta temporal.
      3. Instala allí las dependencias de PHP sin las de desarrollo (composer install --no-dev) y compila
         los estilos y scripts (npm ci + npm run build). La computadora nueva no necesita Composer, Node ni Git.
      4. Comprime todo en inventario-paquete-AAAAMMDD-HHMM.zip (por defecto, en Documentos).
      5. Arma además inventario-instalador-AAAAMMDD-HHMM.exe con IExpress (viene con Windows): lleva el
         .zip y el lanzador scripts\plantillas\instalar-exe.cmd. Con doble clic pide permisos de administrador,
         descomprime el paquete y ejecuta instalar.ps1.

    El paquete NO lleva datos ni secretos: ni .env, ni base de datos, ni imágenes de productos, ni registros.
    Sirve para una instalación nueva y vacía, y también para actualizar una instalación hecha con él.

    -PermitirCambios arma el paquete aunque haya cambios sin confirmar (no se incluyen).
    -Salida <carpeta> cambia dónde se guardan el .zip y el .exe.
    -SinExe arma solo el .zip.
    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [string]$Proyecto = 'C:\inventario',
    [string]$Salida = [Environment]::GetFolderPath('MyDocuments'),
    [switch]$PermitirCambios,
    [switch]$SinExe
)

$ErrorActionPreference = 'Stop'

function Ejecutar([string]$exe, [string[]]$argumentos, [string]$descripcion) {
    # Composer y npm escriben avisos en stderr: no deben detener el script, solo el código de salida.
    $anterior = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try { & $exe @argumentos 2>&1 | ForEach-Object { "    $_" } | Write-Host } finally { $ErrorActionPreference = $anterior }
    if ($LASTEXITCODE -ne 0) { throw "$descripcion falló (código $LASTEXITCODE)." }
}

foreach ($herramienta in 'git', 'php', 'composer', 'npm') {
    if (-not (Get-Command $herramienta -ErrorAction SilentlyContinue)) { throw "No se encuentra $herramienta en el PATH." }
}

# El de Windows: con Git en el PATH, «tar» puede ser otro que no entiende C:\ ni crea .zip.
$tarWindows = Join-Path $env:SystemRoot 'System32\tar.exe'

$pendientes = & git -C $Proyecto status --porcelain
if ($pendientes -and -not $PermitirCambios) {
    Write-Host 'Hay cambios sin confirmar en Git; el paquete se arma con el último commit y no los incluiría:' -ForegroundColor Red
    $pendientes | ForEach-Object { Write-Host "  $_" }
    Write-Host 'Confírmalos (commit) o vuelve a ejecutar con -PermitirCambios.'
    exit 1
}

$commit = (& git -C $Proyecto rev-parse --short HEAD).Trim()
$marca = Get-Date -Format 'yyyyMMdd-HHmm'
$trabajo = Join-Path $env:TEMP "inventario-paquete-$marca"
$destino = Join-Path $trabajo 'inventario'
$zip = Join-Path $Salida "inventario-paquete-$marca.zip"
$exe = Join-Path $Salida "inventario-instalador-$marca.exe"
$pasos = if ($SinExe) { 4 } else { 5 }

try {
    New-Item -ItemType Directory -Path $destino -Force | Out-Null

    Write-Host "1/$pasos Exportando el código del commit $commit..." -ForegroundColor Cyan
    $tar = Join-Path $trabajo 'codigo.tar'
    Ejecutar 'git' @('-C', $Proyecto, 'archive', '--format=tar', '-o', $tar, 'HEAD') 'git archive'
    Ejecutar $tarWindows @('-x', '-f', $tar, '-C', $destino) 'Extraer el código'
    Remove-Item -LiteralPath $tar

    Write-Host "2/$pasos Dependencias de PHP (sin las de desarrollo)..." -ForegroundColor Cyan
    Push-Location $destino
    try {
        Ejecutar 'composer' @('install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress') 'composer install'

        Write-Host "3/$pasos Compilando estilos y scripts..." -ForegroundColor Cyan
        Ejecutar 'npm' @('ci', '--no-audit', '--no-fund') 'npm ci'
        Ejecutar 'npm' @('run', 'build') 'npm run build'
    } finally { Pop-Location }
    Remove-Item -LiteralPath (Join-Path $destino 'node_modules') -Recurse -Force
    if (-not (Test-Path -LiteralPath (Join-Path $destino 'public\build\manifest.json'))) { throw 'No se generó public\build\manifest.json.' }

    $informacion = @(
        "Paquete del inventario",
        "Commit: $commit",
        "Creado: $(Get-Date -Format 'yyyy-MM-dd HH:mm')",
        "Instalar: doble clic en «Instalar en esta PC.cmd» (detalles en docs\INSTALACION.md)"
    )
    [IO.File]::WriteAllLines((Join-Path $destino 'PAQUETE.txt'), $informacion, (New-Object Text.UTF8Encoding($false)))

    Write-Host "4/$pasos Comprimiendo..." -ForegroundColor Cyan
    if (-not (Test-Path -LiteralPath $Salida)) { New-Item -ItemType Directory -Path $Salida -Force | Out-Null }
    # tar de Windows crea un .zip estándar (-a lo elige por la extensión) y conserva archivos como .htaccess.
    Ejecutar $tarWindows @('-a', '-c', '-f', $zip, '-C', $trabajo, 'inventario') 'Comprimir'

    if (-not $SinExe) {
        Write-Host "5/$pasos Armando el instalador .exe (IExpress)..." -ForegroundColor Cyan
        $iexpress = Join-Path $env:SystemRoot 'System32\iexpress.exe'
        if (-not (Test-Path -LiteralPath $iexpress)) { throw "No existe $iexpress." }
        $fuentes = Join-Path $trabajo 'exe'
        New-Item -ItemType Directory -Path $fuentes -Force | Out-Null
        Copy-Item -LiteralPath $zip -Destination (Join-Path $fuentes 'paquete.zip')
        Copy-Item -LiteralPath (Join-Path $destino 'scripts\plantillas\instalar-exe.cmd') -Destination (Join-Path $fuentes 'instalar.cmd')
        if (Test-Path -LiteralPath $exe) { Remove-Item -LiteralPath $exe -Force }
        # IExpress no admite espacios ni comillas en las rutas: todo se arma en la carpeta temporal, con su nombre
        # corto (8.3), y el .exe se mueve después a la carpeta de salida.
        $corta = (New-Object -ComObject Scripting.FileSystemObject).GetFolder($trabajo).ShortPath
        if ($corta -match '\s') { throw "La carpeta temporal tiene espacios y no tiene nombre corto: $corta" }
        $fuentes = Join-Path $corta 'exe'
        $exeTemporal = Join-Path $corta 'instalador.exe'
        # Directivas de IExpress (archivo SED): sin preguntas ni mensajes propios; ejecuta instalar.cmd al descomprimir.
        $sed = @(
            '[Version]', 'Class=IEXPRESS', 'SEDVersion=3',
            '[Options]', 'PackagePurpose=InstallApp', 'ShowInstallProgramWindow=0', 'HideExtractAnimation=1',
            'UseLongFileName=1', 'InsideCompressed=0', 'CAB_FixedSize=0', 'CAB_ResvCodeSigning=0', 'RebootMode=N',
            'InstallPrompt=%InstallPrompt%', 'DisplayLicense=%DisplayLicense%', 'FinishMessage=%FinishMessage%',
            'TargetName=%TargetName%', 'FriendlyName=%FriendlyName%', 'AppLaunched=%AppLaunched%',
            'PostInstallCmd=%PostInstallCmd%', 'AdminQuietInstCmd=%AdminQuietInstCmd%', 'UserQuietInstCmd=%UserQuietInstCmd%',
            'SourceFiles=SourceFiles',
            '[Strings]', 'InstallPrompt=', 'DisplayLicense=', 'FinishMessage=', "TargetName=$exeTemporal",
            'FriendlyName=Instalador del inventario', 'AppLaunched=cmd /c instalar.cmd', 'PostInstallCmd=<None>',
            'AdminQuietInstCmd=', 'UserQuietInstCmd=', 'FILE0="paquete.zip"', 'FILE1="instalar.cmd"',
            '[SourceFiles]', "SourceFiles0=$fuentes\",
            '[SourceFiles0]', '%FILE0%=', '%FILE1%='
        )
        $archivoSed = Join-Path $corta 'instalador.sed'
        [IO.File]::WriteAllLines($archivoSed, $sed, [Text.Encoding]::Default)
        $proceso = Start-Process -FilePath $iexpress -ArgumentList '/N', '/Q', $archivoSed -Wait -PassThru -WindowStyle Hidden
        if ($proceso.ExitCode -ne 0 -or -not (Test-Path -LiteralPath $exeTemporal)) { throw "IExpress no generó el instalador (código $($proceso.ExitCode))." }
        Move-Item -LiteralPath $exeTemporal -Destination $exe
    }
} finally {
    if (Test-Path -LiteralPath $trabajo) { Remove-Item -LiteralPath $trabajo -Recurse -Force -ErrorAction SilentlyContinue }
}

$megas = [math]::Round((Get-Item -LiteralPath $zip).Length / 1MB, 1)
Write-Host ''
Write-Host "Paquete listo: $zip ($megas MB, commit $commit)" -ForegroundColor Green
if (-not $SinExe) { Write-Host "Instalador:    $exe ($([math]::Round((Get-Item -LiteralPath $exe).Length / 1MB, 1)) MB)" -ForegroundColor Green }
Write-Host 'Llévalo a la otra computadora y sigue docs\INSTALACION.md.'
