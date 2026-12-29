@echo off
rem Crea Inventario.exe y sus accesos directos (escritorio e inicio de Windows). Sin administrador.
title Accesos directos del inventario
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\instalar-control.ps1"
echo.
pause
