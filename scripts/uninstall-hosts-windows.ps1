<#
.SYNOPSIS
    Uninstall OldPipe hosts entries.
#

$hostsPath = "C:\Windows\System32\drivers\etc\hosts"
$backupPath = $hostsPath + ".oldpipe-backup"

if (-not (Test-Path $hostsPath)) {
    Write-Host "Hosts file not found." -ForegroundColor Red
    exit
}

# Restore from backup if exists
if (Test-Path $backupPath) {
    Copy-Item -Path $backupPath -Destination $hostsPath -Force
    Write-Host "Restored hosts file from backup." -ForegroundColor Green
} else {
    # Try to remove markers only
    $content = Get-Content -Path $hostsPath -Raw
    $beginMarker = "# BEGIN OLDPIPE"
    $endMarker = "# END OLDPIPE"
    
    if ($content -match [regex]::Escape($beginMarker)) {
        # Remove between markers inclusive
        $content = $content -replace [regex]::Escape("`n?$beginMarker`n.*?$endMarker`n?"), "`n"
        Set-Content -Path $hostsPath -Value $content -Encoding UTF8 noBOM
        Write-Host "Removed OldPipe markers from hosts file." -ForegroundColor Green
    } else {
        Write-Host "No OldPipe markers found in hosts file." -ForegroundColor Yellow
    }
}

# Flush DNS
ipconfig /flushdns > $null
Write-Host "Hosts uninstall complete." -ForegroundColor Cyan