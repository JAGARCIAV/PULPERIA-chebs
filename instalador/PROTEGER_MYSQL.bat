@echo off
chcp 65001 >nul
title Proteger MySQL - Pulperia Chebs
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0proteger_mysql.ps1" %*
echo.
pause
