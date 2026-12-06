@echo off
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\build-deploy.ps1"
echo.
pause