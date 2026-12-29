@echo off
rem Doble clic: pide permisos de administrador y ejecuta instalar-requisitos.ps1 (preparar-kit.ps1 lo copia al kit como INSTALAR.cmd).
setlocal
set "LANZADOR=%~f0"
net session >nul 2>&1
if not errorlevel 1 goto administrador
powershell -NoProfile -Command "Start-Process -FilePath $env:LANZADOR -Verb RunAs" 2>nul
if errorlevel 1 (
    echo Hace falta aceptar el permiso de administrador.
    pause
)
exit /b

:administrador
title Requisitos del inventario
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0instalar-requisitos.ps1"
echo.
pause
endlocal
