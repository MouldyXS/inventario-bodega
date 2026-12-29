<#
.SYNOPSIS
    Ventana «Inventario»: muestra si el programa está encendido y permite encenderlo o apagarlo desde un icono junto al reloj.

.DESCRIPTION
    Se abre con los accesos directos que crea scripts\instalar-control.ps1. A mano:

        powershell -Sta -ExecutionPolicy Bypass -WindowStyle Hidden -File C:\inventario\scripts\control\control.ps1

    La ventana corre sin privilegios. Encender y apagar los servicios lo hace scripts\pausar-programa.ps1, que se
    lanza como administrador (Windows pide permiso cada vez). Conectar la tablet («tailscale up») no necesita permiso.
    Vive en los iconos ocultos (la flecha ^ junto al reloj): un clic en la caja la abre. La X y el botón de
    minimizar la esconden; «Salir» la cierra sin apagar nada.

    Opciones:
      -Minimizado          empieza escondida, solo con el icono (inicio de Windows). Si ya hay una abierta, no hace nada.
      -Simulacion <json>   para pruebas: lee el estado de ese archivo y nunca toca servicios ni Tailscale.

    Compatible con Windows PowerShell 5.1.
#>
[CmdletBinding()]
param(
    [switch]$Minimizado,
    [string]$Simulacion = ''
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName PresentationFramework, PresentationCore, WindowsBase, System.Windows.Forms, System.Drawing

$raiz = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$scriptServicios = Join-Path $raiz 'scripts\pausar-programa.ps1'
$tailscale = Join-Path $env:ProgramFiles 'Tailscale\tailscale.exe'
$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$direccionLocal = 'http://127.0.0.1:8080'

# --- Una sola ventana: la segunda vez solo se muestra la que ya está abierta ---------------------------------------
$nombre = if ($Simulacion) { 'InventarioControlPrueba' } else { 'InventarioControl' }
$senal = New-Object Threading.EventWaitHandle($false, [Threading.EventResetMode]::AutoReset, "Local\$nombre-mostrar")
$unica = $false
$candado = New-Object Threading.Mutex($true, "Local\$nombre", [ref]$unica)
if (-not $unica) {
    if (-not $Minimizado) { [void]$senal.Set() }
    exit 0
}

# Identidad propia para Windows, para que no la trate como una ventana de PowerShell.
Add-Type -Namespace Inventario -Name Barra -MemberDefinition '[DllImport("shell32.dll", CharSet = CharSet.Unicode)] public static extern int SetCurrentProcessExplicitAppUserModelID(string id);'
[void][Inventario.Barra]::SetCurrentProcessExplicitAppUserModelID("Inventario.$nombre")

# --- Lectura del estado en segundo plano, para que la ventana no se congele ----------------------------------------
$datos = [hashtable]::Synchronized(@{
    db = $false; app = $false; tablet = ''; copia = ''; lectura = 0; error = ''
    rapido = $true; seguir = $true; simulacion = $Simulacion; tailscale = $tailscale
    estadoCopia = Join-Path $raiz 'storage\app\respaldo-estado.json'
})
$lector = [PowerShell]::Create()
[void]$lector.AddScript({
    param($datos)
    while ($datos.seguir) {
        try {
            if ($datos.simulacion) {
                $s = Get-Content -LiteralPath $datos.simulacion -Raw | ConvertFrom-Json
                $db = [bool]$s.db; $app = [bool]$s.app; $tablet = [string]$s.tablet; $copia = [string]$s.copia
            } else {
                $db = (Get-Service -Name 'MySQL84' -ErrorAction SilentlyContinue).Status -eq 'Running'
                $app = $false
                if ((Get-Service -Name 'Apache2.4' -ErrorAction SilentlyContinue).Status -eq 'Running') {
                    # El servicio puede figurar iniciado antes de que Apache acepte conexiones.
                    $cliente = New-Object Net.Sockets.TcpClient
                    try { $app = $cliente.ConnectAsync('127.0.0.1', 8080).Wait(1500) } catch { $app = $false } finally { $cliente.Close() }
                }
                $tablet = 'Apagado'
                if ((Get-Service -Name 'Tailscale' -ErrorAction SilentlyContinue).Status -eq 'Running') {
                    $tablet = 'Iniciando'
                    $texto = (& $datos.tailscale status --json --peers=false 2>$null) -join "`n"
                    if ($texto) { $tablet = [string]($texto | ConvertFrom-Json).BackendState }
                }
                # Fecha de la última copia correcta; la escribe respaldo.ps1.
                $copia = ''
                if (Test-Path -LiteralPath $datos.estadoCopia) { $copia = [string](Get-Content -LiteralPath $datos.estadoCopia -Raw | ConvertFrom-Json).ultimo_ok }
            }
            $datos.db = $db; $datos.app = $app; $datos.tablet = $tablet; $datos.copia = $copia; $datos.error = ''
            $datos.lectura++
        } catch { $datos.error = $_.Exception.Message }
        # Escondida y en reposo basta con mirar cada 10 segundos.
        $espera = if ($datos.rapido) { 5 } else { 50 }
        for ($i = 0; $i -lt $espera -and $datos.seguir; $i++) {
            if ($datos.rapido -and $i -ge 5) { break }
            Start-Sleep -Milliseconds 200
        }
    }
}).AddArgument($datos)
$espacio = [RunspaceFactory]::CreateRunspace(); $espacio.Open(); $lector.Runspace = $espacio
[void]$lector.BeginInvoke()

# --- Ventana -------------------------------------------------------------------------------------------------------
$oscuro = $false
try { $oscuro = (Get-ItemProperty 'HKCU:\SOFTWARE\Microsoft\Windows\CurrentVersion\Themes\Personalize' -Name AppsUseLightTheme).AppsUseLightTheme -eq 0 } catch { }
$c = if ($oscuro) {
    @{ fondo = '#1F2426'; tinta = '#E6EFF0'; suave = '#A5B6BA'; linea = '#3A4B50'; boton = '#2A373B'; accion = '#0F7F8D'; ok = '#6FD99C'; medio = '#FFC163'; apagado = '#AAB6BB' }
} else {
    @{ fondo = '#FFFFFF'; tinta = '#142023'; suave = '#4D5C60'; linea = '#CFD9DB'; boton = '#E8F1F1'; accion = '#0B6470'; ok = '#0F6B3A'; medio = '#8A4B00'; apagado = '#56636A' }
}

[xml]$xaml = @"
<Window xmlns="http://schemas.microsoft.com/winfx/2006/xaml/presentation" xmlns:x="http://schemas.microsoft.com/winfx/2006/xaml"
        Title="Inventario" Width="410" Height="540" ResizeMode="CanMinimize" ShowInTaskbar="False" WindowStartupLocation="Manual"
        Background="$($c.fondo)" Foreground="$($c.tinta)" FontFamily="Segoe UI" FontSize="15" UseLayoutRounding="True">
  <Window.Resources>
    <Style TargetType="Button">
      <Setter Property="Background" Value="$($c.boton)"/><Setter Property="Foreground" Value="$($c.tinta)"/>
      <Setter Property="BorderBrush" Value="$($c.linea)"/><Setter Property="FontWeight" Value="SemiBold"/><Setter Property="Height" Value="48"/>
      <Setter Property="Template"><Setter.Value>
        <ControlTemplate TargetType="Button">
          <Border x:Name="b" Background="{TemplateBinding Background}" BorderBrush="{TemplateBinding BorderBrush}" BorderThickness="1" CornerRadius="2">
            <ContentPresenter HorizontalAlignment="Center" VerticalAlignment="Center"/>
          </Border>
          <ControlTemplate.Triggers>
            <Trigger Property="IsMouseOver" Value="True"><Setter TargetName="b" Property="BorderBrush" Value="$($c.tinta)"/></Trigger>
            <Trigger Property="IsKeyboardFocused" Value="True"><Setter TargetName="b" Property="BorderBrush" Value="$($c.tinta)"/><Setter TargetName="b" Property="BorderThickness" Value="2"/></Trigger>
            <Trigger Property="IsPressed" Value="True"><Setter Property="Opacity" Value="0.8"/></Trigger>
            <Trigger Property="IsEnabled" Value="False"><Setter Property="Opacity" Value="0.45"/></Trigger>
          </ControlTemplate.Triggers>
        </ControlTemplate>
      </Setter.Value></Setter>
    </Style>
  </Window.Resources>
  <DockPanel Margin="20,14,20,14" LastChildFill="True">
    <DockPanel DockPanel.Dock="Top" Margin="0,0,0,14">
      <Grid Width="36" Height="36" Margin="0,0,13,0"><Ellipse x:Name="luz"/><TextBlock x:Name="signo" FontWeight="Bold" FontSize="19" HorizontalAlignment="Center" VerticalAlignment="Center"/></Grid>
      <StackPanel><TextBlock x:Name="titulo" FontSize="22" FontWeight="SemiBold" AutomationProperties.LiveSetting="Polite"/><TextBlock x:Name="detalle" FontSize="13" Foreground="$($c.suave)" TextWrapping="Wrap"/></StackPanel>
    </DockPanel>
    <StackPanel DockPanel.Dock="Top">
      <Border BorderBrush="$($c.linea)" BorderThickness="0,1"><DockPanel Margin="2,10"><TextBlock x:Name="v_db" DockPanel.Dock="Right" FontWeight="SemiBold"/><TextBlock Text="Datos"/></DockPanel></Border>
      <Border BorderBrush="$($c.linea)" BorderThickness="0,0,0,1"><DockPanel Margin="2,10"><TextBlock x:Name="v_app" DockPanel.Dock="Right" FontWeight="SemiBold"/><TextBlock Text="Programa"/></DockPanel></Border>
      <Border BorderBrush="$($c.linea)" BorderThickness="0,0,0,1"><DockPanel Margin="2,10"><TextBlock x:Name="v_tab" DockPanel.Dock="Right" FontWeight="SemiBold"/><TextBlock Text="Tablet"/></DockPanel></Border>
      <Border BorderBrush="$($c.linea)" BorderThickness="0,0,0,1"><DockPanel Margin="2,10"><TextBlock x:Name="v_copia" DockPanel.Dock="Right" FontWeight="SemiBold"/><TextBlock Text="Última copia"/></DockPanel></Border>
      <Grid Margin="0,14,0,8"><Grid.ColumnDefinitions><ColumnDefinition/><ColumnDefinition Width="8"/><ColumnDefinition/></Grid.ColumnDefinitions>
        <Button x:Name="encender" Content="Encender todo"/><Button x:Name="apagar" Grid.Column="2" Content="Apagar todo"/></Grid>
      <Button x:Name="abrir" Content="Abrir el inventario"/>
    </StackPanel>
    <Button x:Name="salir" DockPanel.Dock="Bottom" Content="Salir" Width="64" Height="30" FontSize="13" FontWeight="Normal" HorizontalAlignment="Left" Background="Transparent" ToolTip="Cierra esta ventana. No apaga el programa."/>
    <TextBlock x:Name="mensaje" Margin="0,12,0,8" FontSize="13.5" Foreground="$($c.suave)" TextWrapping="Wrap" AutomationProperties.LiveSetting="Polite"/>
  </DockPanel>
</Window>
"@
$w = [Windows.Markup.XamlReader]::Load((New-Object Xml.XmlNodeReader $xaml))
$ui = @{}
foreach ($n in 'luz', 'signo', 'titulo', 'detalle', 'v_db', 'v_app', 'v_tab', 'v_copia', 'encender', 'apagar', 'abrir', 'salir', 'mensaje') { $ui[$n] = $w.FindName($n) }
$zona = [Windows.SystemParameters]::WorkArea
$w.Left = $zona.Right - $w.Width - 12
$w.Top = $zona.Bottom - $w.Height - 12

$pinceles = @{}
function Obtener-Pincel([string]$color) {
    if (-not $pinceles[$color]) { $pinceles[$color] = [Windows.Media.BrushConverter]::new().ConvertFromString($color); $pinceles[$color].Freeze() }
    $pinceles[$color]
}

# Icono: la caja con un punto verde, amarillo o gris según el estado.
$caja = [Windows.Media.Imaging.BitmapDecoder]::Create([Uri](Join-Path $PSScriptRoot 'inventario.ico'), 'None', 'OnLoad').Frames | Where-Object PixelWidth -EQ 64 | Select-Object -First 1
function Crear-Icono([string]$color) {
    $dibujo = New-Object Windows.Media.DrawingVisual
    $lienzo = $dibujo.RenderOpen()
    $lienzo.DrawImage($caja, [Windows.Rect]::new(0, 0, 64, 64))
    $lienzo.DrawEllipse((Obtener-Pincel $color), [Windows.Media.Pen]::new((Obtener-Pincel '#101A1D'), 5), [Windows.Point]::new(46, 46), 15, 15)
    $lienzo.Close()
    $mapa = [Windows.Media.Imaging.RenderTargetBitmap]::new(64, 64, 96, 96, [Windows.Media.PixelFormats]::Pbgra32)
    $mapa.Render($dibujo)
    [Windows.Media.Imaging.BitmapFrame]::Create($mapa)
}
$iconos = @{ ok = Crear-Icono '#3DDC84'; medio = Crear-Icono '#FFB02E'; apagado = Crear-Icono '#8B999E' }

# El icono junto al reloj es de Windows Forms y necesita los mismos dibujos en su propio formato.
$iconosReloj = @{}
foreach ($n in @($iconos.Keys)) {
    $png = New-Object Windows.Media.Imaging.PngBitmapEncoder
    $png.Frames.Add($iconos[$n])
    $memoria = New-Object IO.MemoryStream
    $png.Save($memoria)
    $iconosReloj[$n] = [Drawing.Icon]::FromHandle(([Drawing.Bitmap]::new($memoria)).GetHicon())
}
$bandeja = New-Object Windows.Forms.NotifyIcon

# --- Operaciones ---------------------------------------------------------------------------------------------------
# fase: '' (reposo), 'servicios' (espera a pausar-programa.ps1), 'tablet' (espera la conexión), 'fin' (última lectura).
$op = @{ fase = ''; accion = ''; proceso = $null; desde = 0; limite = [datetime]::MinValue; intentado = $false; mensaje = ''; inicio = ''; copiaFallida = $false; sinCopia = $false }
$salida = @{ cerrar = $false }

function Iniciar-Proceso([string]$programa, [string]$argumentos, [switch]$Administrador) {
    $info = New-Object Diagnostics.ProcessStartInfo($programa, $argumentos)
    if ($Administrador) { $info.UseShellExecute = $true; $info.Verb = 'runas'; $info.WindowStyle = 'Hidden' }
    else { $info.UseShellExecute = $false; $info.CreateNoWindow = $true }
    [Diagnostics.Process]::Start($info)
}

function Iniciar-Servicios([string]$accion) {
    if ($Simulacion) {
        return Iniciar-Proceso $powershell ('-NoProfile -ExecutionPolicy Bypass -File "{0}" {1}' -f "$Simulacion.ps1", $(if ($op.sinCopia) { 'apagar-sin-copia' } else { $accion }))
    }
    $extra = if ($accion -eq 'encender') { ' -Reanudar' } elseif ($op.sinCopia) { ' -SinCopia' } else { '' }
    Iniciar-Proceso $powershell ('-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "{0}"{1}' -f $scriptServicios, $extra) -Administrador
}

function Conectar-Tablet {
    if ($Simulacion) { return Iniciar-Proceso $powershell ('-NoProfile -ExecutionPolicy Bypass -File "{0}" tablet' -f "$Simulacion.ps1") }
    # Sin opciones, «up» conserva la configuración que ya tenía y solo conecta. Con cualquier opción (también --timeout) la rechaza si hay
    # ajustes propios, como «ejecutar sin sesión iniciada». El límite de tiempo lo pone la fase «tablet».
    Iniciar-Proceso $tailscale 'up'
}

function Pasar-A([string]$fase, [int]$segundos, [string]$mensaje) {
    $op.fase = $fase; $op.desde = $datos.lectura; $op.limite = (Get-Date).AddSeconds($segundos); $op.proceso = $null; $op.intentado = $false
    $op.mensaje = $mensaje
}

function Obtener-Firma { "$($datos.db)|$($datos.app)|$($datos.tablet)" }

function Empezar([string]$accion, [switch]$SinCopia) {
    if ($op.fase) { return }
    $op.accion = $accion; $op.sinCopia = [bool]$SinCopia; $op.copiaFallida = $false; $op.inicio = Obtener-Firma
    $datos.rapido = $true
    # Si solo falta la tablet, no hace falta permiso de administrador.
    if ($accion -eq 'encender' -and $datos.db -and $datos.app -and $datos.tablet -ne 'Apagado') {
        Pasar-A 'tablet' 45 ''
        Actualizar
        return
    }
    try {
        $proceso = Iniciar-Servicios $accion
        Pasar-A 'servicios' 600 ''
        $op.proceso = $proceso
    } catch {
        $causa = $_.Exception; while ($causa.InnerException) { $causa = $causa.InnerException }
        $op.fase = ''
        # 1223: se contestó «No» en el permiso de Windows.
        $op.mensaje = if ($causa.NativeErrorCode -eq 1223) { 'No diste permiso, así que no se cambió nada.' } else { "No se pudo empezar: $($causa.Message)" }
    }
    Actualizar
}

function Avanzar {
    if (-not $op.fase) { return }
    $vencido = (Get-Date) -gt $op.limite
    $leido = $datos.lectura -ge $op.desde + 2   # la lectura en curso pudo empezar antes del cambio

    if ($op.fase -eq 'servicios') {
        if (-not $op.proceso.HasExited) {
            if ($vencido) { Pasar-A 'fin' 15 'Está tardando más de lo normal. Mira el estado de arriba y, si algo falta, reinicia la PC.' }
            return
        }
        $codigo = $op.proceso.ExitCode
        if ($codigo -eq 2) { Pasar-A 'fin' 15 'Hay una copia de seguridad en curso. Espera a que termine para apagar.' }
        elseif ($codigo -eq 3) {
            Pasar-A 'fin' 15 'No se pudo guardar la copia de seguridad, así que no se apagó nada. Reinténtalo, o pulsa «Apagar igual» para apagar sin copia.'
            $op.copiaFallida = $true
        }
        elseif ($codigo -ne 0) { Pasar-A 'fin' 15 "No se pudo $($op.accion) todo. Vuelve a intentarlo; si sigue igual, reinicia la PC." }
        elseif ($op.accion -eq 'encender') { Pasar-A 'tablet' 45 '' }
        elseif ($op.sinCopia) { Pasar-A 'fin' 15 'Apagado sin copia nueva. Nada se borró; vuelve solo al reiniciar la PC.' }
        else { Pasar-A 'fin' 15 'Listo. Nada se borró; vuelve solo al reiniciar la PC.' }
        return
    }
    if (-not $leido -and -not $vencido) { return }

    if ($op.fase -eq 'tablet') {
        if ($datos.tablet -eq 'Running') { Pasar-A 'fin' 15 'Listo. Ya puedes usar el inventario aquí y en la tablet.' }
        elseif ($datos.tablet -in 'NeedsLogin', 'NeedsMachineAuth') { Pasar-A 'fin' 15 'El programa está encendido, pero Tailscale pide iniciar sesión. Ábrelo junto al reloj e inicia sesión.' }
        elseif ($vencido) { Pasar-A 'fin' 15 'El programa está encendido, pero la tablet no se pudo conectar. Comprueba Internet y vuelve a intentarlo.' }
        elseif ($datos.tablet -eq 'Stopped' -and -not $op.intentado) {
            $op.intentado = $true
            try { $op.proceso = Conectar-Tablet } catch { Pasar-A 'fin' 15 "La tablet no se pudo conectar: $($_.Exception.Message)" }
        }
        return
    }
    $op.fase = ''
    $vista.estado = Obtener-Firma
}

# «hoy 13:00», «ayer 23:30» o «26 dic. 13:00», y si hay que preocuparse (el mismo límite que Configuración: 36 horas).
function Leer-Copia {
    if (-not $datos.copia) { return 'Ninguna', $true }
    $fecha = [datetime]$datos.copia
    $dia = if ($fecha.Date -eq (Get-Date).Date) { 'hoy' } elseif ($fecha.Date -eq (Get-Date).Date.AddDays(-1)) { 'ayer' } else { $fecha.ToString('d MMM', [Globalization.CultureInfo]'es-EC') }
    "$dia $($fecha.ToString('HH:mm'))", ($fecha -lt (Get-Date).AddHours(-36))
}

$vista = @{ firma = ''; estado = '' }
function Actualizar {
    $db = $datos.db; $app = $datos.app; $tab = $datos.tablet -eq 'Running'
    # El resultado de la última operación deja de valer si después algo cambió por su cuenta.
    if (-not $op.fase -and $vista.estado -and $vista.estado -ne (Obtener-Firma)) { $vista.estado = ''; $op.mensaje = ''; $op.copiaFallida = $false }
    $copia, $copiaVieja = Leer-Copia
    $firma = "$copia|$copiaVieja|$($op.copiaFallida)|$db|$app|$($datos.tablet)|$($op.fase)|$($op.accion)|$($op.mensaje)|$($datos.lectura -gt 0)"
    if ($firma -eq $vista.firma) { return }
    $vista.firma = $firma

    $nada = -not ($db -or $app -or $datos.tablet -ne 'Apagado')
    $todo = $db -and $app -and $tab
    $aviso = $op.mensaje
    # El apagado guarda primero la copia: mientras nada haya cambiado, es lo que está haciendo.
    $copiando = $op.fase -eq 'servicios' -and $op.accion -eq 'apagar' -and -not $op.sinCopia -and $db -and $op.inicio -eq (Obtener-Firma)
    if ($datos.lectura -eq 0) { $e = 'apagado', '…', 'Comprobando…', 'Espera un momento' }
    elseif ($copiando) { $e = 'medio', '…', 'Guardando copia…', 'Cuando termine se apaga solo' }
    elseif ($op.fase) { $e = 'medio', '…', $(if ($op.accion -eq 'encender') { 'Encendiendo…' } else { 'Apagando…' }), 'Espera unos segundos' }
    elseif ($todo) { $e = 'ok', '✓', 'Encendido', 'Se puede usar aquí y en la tablet' }
    elseif ($db -and $app) {
        $e = 'medio', '!', 'Encendido, sin tablet', 'Funciona en esta PC, pero la tablet no entra'
        if (-not $aviso) { $aviso = '«Encender todo» conecta la tablet.' }
    }
    elseif ($nada) { $e = 'apagado', '–', 'Apagado', 'La PC queda libre para otras cosas' }
    else {
        $e = 'medio', '!', 'Encendido a medias', 'Falta una parte y el inventario no funciona'
        if (-not $aviso) { $aviso = '«Encender todo» enciende lo que falta.' }
    }

    $w.Icon = $iconos[$e[0]]
    $bandeja.Icon = $iconosReloj[$e[0]]
    $w.Title = if ($e[0] -eq 'ok') { 'Inventario' } else { "Inventario: $($e[2].ToLower())" }
    $bandeja.Text = $w.Title
    $ui.luz.Fill = Obtener-Pincel @{ ok = '#17814A'; medio = '#FFB02E'; apagado = '#687980' }[$e[0]]
    $ui.signo.Foreground = Obtener-Pincel $(if ($e[0] -eq 'medio') { '#2B1A00' } else { '#FFFFFF' })
    $ui.signo.Text = $e[1]; $ui.titulo.Text = $e[2]; $ui.detalle.Text = $e[3]
    $ui.mensaje.Text = if ($op.fase) { '' } else { $aviso }

    foreach ($fila in @(@('v_db', $db, '✓ Encendido', 'Apagado', 'Encendiendo…', 'Apagando…'), @('v_app', $app, '✓ Encendido', 'Apagado', 'Encendiendo…', 'Apagando…'), @('v_tab', $tab, '✓ Conectada', 'Desconectada', 'Conectando…', 'Desconectando…'))) {
        $control, $activo, $si, $no, $subiendo, $bajando = $fila
        $texto = if ($activo) { $si } else { $no }; $color = if ($activo) { $c.ok } else { $c.apagado }
        if ($op.fase -in 'servicios', 'tablet' -and -not $copiando) {
            if ($op.accion -eq 'encender' -and -not $activo) { $texto = $subiendo; $color = $c.medio }
            if ($op.accion -eq 'apagar' -and $activo) { $texto = $bajando; $color = $c.medio }
        }
        if ($datos.lectura -eq 0) { $texto = '…'; $color = $c.apagado }
        $ui[$control].Text = $texto; $ui[$control].Foreground = Obtener-Pincel $color
    }

    $ui.v_copia.Text = if ($datos.lectura -eq 0) { '…' } elseif ($copiaVieja) { "! $copia" } else { $copia }
    $ui.v_copia.Foreground = Obtener-Pincel $(if ($datos.lectura -eq 0) { $c.apagado } elseif ($copiaVieja) { $c.medio } else { $c.ok })

    $libre = -not $op.fase -and $datos.lectura -gt 0
    # Con la copia fallida, los dos botones de arriba pasan a ser las dos salidas posibles.
    $fallida = $libre -and $op.copiaFallida
    $ui.encender.Content = if ($fallida) { 'Reintentar' } else { 'Encender todo' }
    $ui.apagar.Content = if ($fallida) { 'Apagar igual' } else { 'Apagar todo' }
    $ui.encender.IsEnabled = $fallida -or ($libre -and -not $todo)
    $ui.apagar.IsEnabled = $libre -and -not $nada
    $ui.abrir.IsEnabled = $db -and $app -and $op.accion -ne 'apagar' -or ($libre -and $db -and $app)
    $principal = if ($todo -and -not $fallida) { 'abrir' } else { 'encender' }
    foreach ($b in 'encender', 'abrir') {
        $destacado = $b -eq $principal
        $ui[$b].Background = Obtener-Pincel $(if ($destacado) { $c.accion } else { $c.boton })
        $ui[$b].BorderBrush = Obtener-Pincel $(if ($destacado) { $c.accion } else { $c.linea })
        $ui[$b].Foreground = Obtener-Pincel $(if ($destacado) { '#FFFFFF' } else { $c.tinta })
    }
}

function Obtener-Direccion {
    # Con Tailscale conectado se entra por la dirección de siempre (APP_URL); si no, por la de esta PC.
    if ($datos.tablet -eq 'Running') {
        $linea = Select-String -LiteralPath (Join-Path $raiz '.env') -Pattern '^APP_URL=\s*"?(https?://[^\s"]+)' -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($linea) { return $linea.Matches[0].Groups[1].Value }
    }
    $direccionLocal
}

function Abrir-Inventario {
    try { $direccion = Obtener-Direccion; if ($Simulacion) { $op.mensaje = "Abriría $direccion" } else { [void](Start-Process $direccion) } } catch { $op.mensaje = "No se pudo abrir el navegador: $($_.Exception.Message)" }
    Actualizar
}

function Mostrar-Ventana {
    $w.Show(); $w.WindowState = 'Normal'   # en este orden: solo se restaura bien ya visible
    $w.Topmost = $true; [void]$w.Activate(); $w.Topmost = $false   # Windows no siempre deja pasar al frente con Activate
}

$aplicacion = New-Object Windows.Application
$aplicacion.ShutdownMode = 'OnExplicitShutdown'   # esconder la ventana no termina el programa
# Al cerrar sesión o apagar Windows, la X no debe frenar el cierre.
$aplicacion.Add_SessionEnding({ $salida.cerrar = $true })
function Salir-DeTodo { $salida.cerrar = $true; $aplicacion.Shutdown() }

function Esconder-Ventana {
    $w.Hide()
    # Al esconderla se olvida la copia fallida y vuelven los botones de siempre.
    if (-not $op.fase -and $op.copiaFallida) { $op.copiaFallida = $false; $op.mensaje = '' }
}

$ui.encender.Add_Click({ if ($op.copiaFallida) { Empezar 'apagar' } else { Empezar 'encender' } })
$ui.apagar.Add_Click({ if ($op.copiaFallida) { Empezar 'apagar' -SinCopia } else { Empezar 'apagar' } })
$ui.abrir.Add_Click({ Abrir-Inventario })
$ui.salir.Add_Click({ Salir-DeTodo })
$w.Add_Closing({ if (-not $salida.cerrar) { $_.Cancel = $true; Esconder-Ventana } })
# No se restaura aquí: WPF la daría por normal estando escondida y al volver saldría colapsada en una esquina.
$w.Add_StateChanged({ if ($w.WindowState -eq 'Minimized') { Esconder-Ventana } })

$menu = New-Object Windows.Forms.ContextMenuStrip
[void]$menu.Items.Add('Encender o apagar', $null, { Mostrar-Ventana })
$menuAbrir = $menu.Items.Add('Abrir el inventario', $null, { Abrir-Inventario })
[void]$menu.Items.Add('-')
[void]$menu.Items.Add('Salir', $null, { Salir-DeTodo })
$menu.Add_Opening({ $menuAbrir.Enabled = $ui.abrir.IsEnabled })
$bandeja.ContextMenuStrip = $menu
$bandeja.Add_MouseClick({ if ($_.Button -eq 'Left') { Mostrar-Ventana } })

$reloj = New-Object Windows.Threading.DispatcherTimer
$reloj.Interval = [TimeSpan]::FromMilliseconds(400)
$reloj.Add_Tick({
    try {
        if ($senal.WaitOne(0)) { Mostrar-Ventana }
        Avanzar
        $datos.rapido = [bool]$op.fase -or $w.IsVisible
        Actualizar
    } catch { $op.fase = ''; $ui.mensaje.Text = "Error: $($_.Exception.Message)" }
})
$reloj.Start()
Actualizar
$bandeja.Visible = $true
if (-not $Minimizado) { Mostrar-Ventana }

try { [void]$aplicacion.Run() }
finally {
    $bandeja.Visible = $false   # sin esto el icono se queda hasta pasar el ratón por encima
    $bandeja.Dispose()
    $datos.seguir = $false
    $reloj.Stop()
    $candado.ReleaseMutex()
}
exit 0
