@echo off
rem Lanzador del instalador .exe (lo arma scripts\empaquetar.ps1 con IExpress, que viene con Windows).
rem IExpress descomprime paquete.zip y este archivo en una carpeta temporal y lo ejecuta desde alli.
rem Pide permisos de administrador, descomprime el paquete, comprueba requisitos y ejecuta instalar.ps1.
setlocal
rem Las rutas van por variables de entorno para no tener que escapar comillas al pasarlas a PowerShell.
set "LANZADOR=%~f0"
set "PAQUETE=%~dp0paquete.zip"

rem IExpress es de 32 bits: se usa la PowerShell de 64 bits si existe.
set "PS=%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe"
if exist "%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe" set "PS=%SystemRoot%\Sysnative\WindowsPowerShell\v1.0\powershell.exe"

net session >nul 2>&1
if not errorlevel 1 goto administrador

rem Sin permisos: se vuelve a abrir como administrador y se espera, porque IExpress borra
rem la carpeta temporal en cuanto este proceso termina.
"%PS%" -NoProfile -Command "Start-Process -FilePath $env:ComSpec -ArgumentList '/c', ([char]34 + $env:LANZADOR + [char]34) -Verb RunAs -Wait" 2>nul
if errorlevel 1 (
    echo Hace falta aceptar el permiso de administrador para instalar.
    pause
)
exit /b

:administrador
title Instalador del inventario
set "DESTINO=%TEMP%\inventario-instalador"
if exist "%DESTINO%" rd /s /q "%DESTINO%"
echo Descomprimiendo el programa...
"%PS%" -NoProfile -ExecutionPolicy Bypass -Command "Expand-Archive -LiteralPath $env:PAQUETE -DestinationPath $env:DESTINO -Force"
if errorlevel 1 goto error

"%PS%" -NoProfile -ExecutionPolicy Bypass -File "%DESTINO%\inventario\scripts\instalar.ps1" -SoloComprobar
if errorlevel 1 goto fin

"%PS%" -NoProfile -ExecutionPolicy Bypass -File "%DESTINO%\inventario\scripts\instalar.ps1"
goto fin

:error
echo No se pudo descomprimir el programa.

:fin
echo.
pause
if exist "%DESTINO%" rd /s /q "%DESTINO%"
endlocal
