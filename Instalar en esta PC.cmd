@echo off
rem Instala el inventario en esta PC desde el paquete descomprimido. Pide permiso de administrador.
rem Los pasos estan en scripts\instalar.ps1 y se explican en docs\INSTALACION.md.
setlocal
set "LANZADOR=%~f0"
if exist "%~dp0.git" goto administrador
net session >nul 2>&1
if not errorlevel 1 goto administrador
powershell -NoProfile -Command "Start-Process -FilePath $env:ComSpec -ArgumentList '/c', ([char]34 + [char]34 + $env:LANZADOR + [char]34 + [char]34) -Verb RunAs" 2>nul
if errorlevel 1 (
    echo Hace falta aceptar el permiso de administrador para instalar.
    pause
)
exit /b

:administrador
title Instalador del inventario
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\instalar.ps1" -SoloComprobar
if errorlevel 1 goto fin
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\instalar.ps1"

:fin
echo.
pause
endlocal
