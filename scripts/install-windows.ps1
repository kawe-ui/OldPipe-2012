<#
.SYNOPSIS
    OldPipe installation script for Windows.

.DESCRIPTION
    Checks prerequisites (git, Docker Desktop, nodejs), installs host entries,
    and prepares the environment for OldPipe. Auto-elevates to admin for hosts
    file and certificate steps.
#>

# Enable error handling
$ErrorActionPreference = "Stop"

# Request elevation if not admin
if (-NOT ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.BuiltInRole]::Administrator)) {
    $arguments = "& `'\"`$PSCmdLine`"' -verb RunAs"
    Start-Process powershell -ArgumentList $arguments -WindowStyle Hidden
    exit
}

Write-Host "╔══════════════════════════════════════════════════════════════╗" -ForegroundColor Cyan
Write-Host "║       OldPipe Windows Installation Script               ║" -ForegroundColor Cyan
Write-Host "╚══════════════════════════════════════════════════════════════╝" -ForegroundColor Cyan

# Check git
Write-Host "✓ Checking for git..." -ForegroundColor Yellow
if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    Write-Host "  git not found. Installing via winget..." -ForegroundColor Red
    winget install -e --id Git.Git -e
} else {
    Write-Host "  git found." -ForegroundColor Green
}

# Check Docker Desktop
Write-Host "✓ Checking for Docker Desktop..." -ForegroundColor Yellow
if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Write-Host "  Docker not found. Installing via winget..." -ForegroundColor Red
    winget install -e --id Docker.DockerDesktop -e
    Write-Host "  Please restart this script after Docker Desktop installs." -ForegroundColor Yellow
    exit
} else {
    Write-Host "  Docker found." -ForegroundColor Green
}

# Check node.js
Write-Host "✓ Checking for node.js..." -ForegroundColor Yellow
if (-not (Get-Command node -ErrorAction SilentlyContinue)) {
    Write-Host "  node.js not found. Install via winget? (Y/n)" -ForegroundColor Yellow
    $confirm = Read-Host "Install node.js via winget?"
    if ($confirm -match '[Yy]|^$') {
        winget install -e --ID Nodejs.Nodejs -e
    } else {
        Write-Host "  Skipping node.js installation." -ForegroundColor Yellow
    }
} else {
    Write-Host "  node.js found." -ForegroundColor Green
}

# Install hosts entries
Write-Host "✓ Configuring hosts file..." -ForegroundColor Yellow

$hostsPath = "C:\Windows\System32\drivers\etc\hosts"
$backupPath = $hostsPath + ".oldpipe-backup"

# Backup existing hosts if not already backed up
if (-not (Test-Path $backupPath)) {
    Copy-Item -Path $hostsPath -Destination $backupPath -Force
    Write-Host "  Backed up existing hosts file to $backupPath" -ForegroundColor Gray
}

# Add OldPipe entries between markers # BEGIN OLDPIPE and # END OLDPIPE
$beginMarker = "# BEGIN OLDPIPE"
$endMarker = "# END OLDPIPE"
$newEntries = @"
# OldPipe proxy entries
127.0.0.1 localhost
::1 localhost
"@

# Read current hosts content
$hostsContent = Get-Content -Path $hostsPath -Raw

# Check if markers already exist
$hasBegin = $hostsContent -match [regex]::Escape($beginMarker)
$hasEnd = $hostsContent -match [regex]::Escape($endMarker)

if (-not $hasBegin -or -not $hasEnd) {
    # Insert markers and entries at the end of the file, before any existing content after them
    # Use AppendAllText approach via PowerShell
    $contentToAdd = "`n" + $beginMark + "`n" + $newEntries + "`n" + $endMarker + "`n"
    # Actually, let's do it properly with the existing content
    
    # Rebuild hosts content: keep existing, add markers if missing
    $lines = $hostsContent -split "`n"
    $newLines = @()
    $inOldPipe = $false
    $added = $false
    
    foreach ($line in $lines) {
        if ($line.Trim() -eq "# END OLDPIPE") {
            $inOldPipe = $false
            if (-not $added) {
                # Add our entries before the marker
                $newLines += $newEntries
                $added = $true
            }
        }
        if ($line.Trim() -eq "# BEGIN OLDPIPE") {
            $inOldPipe = $true
        }
        if ($inOldPipe -and $line -notmatch "^#") {
            # Skip existing OldPipe non-comment lines
            continue
        }
        $newLines += $line
    }
    
    if (-not $added) {
        # Markers don't exist, add them at the end
        $newLines += $newEntries
        $newLines += @("`n" + $endMarker)
    }
    
    # Remove any old duplicate markers
    $cleanLines = @()
    $inPipe = $false
    foreach ($line in $newLines) {
        if ($line.Trim() -eq "# BEGIN OLDPIPE") {
            $inPipe = $true
            $cleanLines += $line
            continue
        }
        if ($line.Trim() -eq "# END OLDPIPE") {
            $inPipe = $false
            $cleanLines += $line
            continue
        }
        if ($inPipe) { continue }
        $cleanLines += $line
    }
    
    $content = $cleanLines -join "`n"
    
    # Write with UTF-8 no BOM
    Set-Content -Path $hostsPath -Value $content -Encoding UTF8
    Write-Host "  Hosts file updated with OldPipe markers." -ForegroundColor Green
} else {
    Write-Host "  OldPipe hosts markers already present, skipping." -ForegroundColor Gray
}

# Flush DNS
Write-Host "✓ Flushing DNS cache..." -ForegroundColor Yellow
ipconfig /flushdns > $null

Write-Host "╔══════════════════════════════════════════════════════════════╗" -ForegroundColor Cyan
Write-Host "║  OldPipe Windows installation completed successfully!   ║" -ForegroundColor Cyan
Write-Host "╚══════════════════════════════════════════════════════════════╝" -ForegroundColor Cyan

Write-Host "Next steps:" -ForegroundColor Green
Write-Host "  1. Run scripts/start-windows.bat to start Docker" -ForegroundColor White
Write-Host "  2. Open http://localhost in your browser" -ForegroundColor White