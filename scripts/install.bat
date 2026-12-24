@echo off
:: OldPipe Windows Batch Installation
:: Launches PowerShell installation with auto-elevation

:: Check for admin rights
net session >nul 2>&1
if %errorLevel% neq 0 (
    echo Requesting administrator privileges...
    powershell -ExecutionPolicy Bypass -File scripts\install-windows.ps1
    exit /b
)

:: If already admin, run directly
echo Running installation...
scripts\install-windows.ps1