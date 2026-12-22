@echo off
chcp 65001 >nul
title Arranque con Windows - Pulperia Chebs
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0arranque_windows.ps1" %*
echo.
pause
