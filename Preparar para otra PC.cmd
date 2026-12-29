@echo off
rem Arma en Documentos lo necesario para instalar el inventario en otra PC. No lleva datos ni contrasenas.
title Preparar el inventario para otra PC
echo Que quieres preparar?
echo.
echo   1. Kit completo: el inventario y los programas que necesita
echo      (los instaladores deben estar en Descargas; si falta alguno, te dice cual)
echo   2. Solo el instalador del inventario
echo.
choice /c 12 /n /m "Pulsa 1 o 2: "
if errorlevel 2 (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\empaquetar.ps1"
) else (
    powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\preparar-kit.ps1"
)
echo.
pause
