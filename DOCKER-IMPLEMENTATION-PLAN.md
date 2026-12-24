# Implementation Plan: OldPipe Cross-Platform Setup

## Overview
This plan covers the creation of Docker infrastructure, installation/scripts, and documentation for OldPipe (PHP + InnerTube API) across Windows, Linux, and macOS.

## Structure Overview

```
OldPipe-2012/
├── .dockerignore          # Docker build ignore file
├── .env.example           # Environment variables
├── docker-compose.yml     # Unified Docker stack
├── docker/
│   ├── php/              # PHP-FPM container
│   │   └── Dockerfile
│   ├── node/             # Optional Node.js service
│   │   └── Dockerfile
│   └── nginx/            # Nginx reverse proxy
│       ├── default.conf  # Nginx config
│       └── certs/        # Local certificates (mkcert)
├── scripts/
│   ├── install-windows.ps1
│   ├── install.bat
│   ├── uninstall-hosts-windows.ps1
│   ├── start-windows.bat
│   ├── stop-windows.bat
│   ├── install-unix.sh
│   ├── uninstall-unix.sh
│   ├── start-unix.sh
│   └── stop-unix.sh
├── .env                   # Generated from .env.example (gitignored)
└── README.md              # Documentation (structure updated)
```

---

## 1. Docker and Nginx Reverse Proxy

### docker-compose.yml
Unified stack with nginx reverse proxy, php-fpm, and optional node service.

```yaml
version: '3.8'

services:
  # Nginx Reverse Proxy
  proxy:
    build: docker/nginx
    image: oldpipe-proxy:latest
    container_name: oldpipe-proxy
    restart: unless-stopped
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./html:/var/www/html:ro
      - ./docker/nginx/certs:/etc/nginx/certs:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    environment:
      - PHP_UPSTREAM_ADDRESS=php-fpm:9000
      - PROXY_TYPE=nginx
    networks:
      - oldpipe-net

  # PHP-FPM
  php-fpm:
    build: docker/php
    image: oldpipe-php-fpm:latest
    container_name: oldpipe-php-fpm
    restart: unless-stopped
    working_dir: /var/www/html
    volumes:
      - ./:/var/www/html:delegated
      - ./composer.json:/var/www/html/composer.json:ro
      - ./composer.lock:/var/www/html/composer.lock:ro
    environment:
      - VENDOR_INSTALLED=1
    networks:
      - oldpipe-net

  # Optional Node.js service
  node:
    build: docker/node
    image: oldpipe-node:latest
    container_name: oldpipe-node
    restart: unless-stopped
    environment:
      - NODE_ENV=development
    networks:
      - oldpipe-net

networks:
  oldpipe-net:
    driver: bridge
```

### docker/php/Dockerfile
PHP-FPM image with required extensions and vendor autoupdate.

```dockerfile
FROM php:8.2-fpm-alpine

# Install system dependencies and PHP extensions
RUN apk add --no-cache \
    curl \
    git \
    vim \
    # PHP extensions
    && docker-php-ext-install pdo pdo_mysql \
    && pecl install redis \
    && docker-php-ext-enable redis

# Set working directory
WORKDIR /var/www/html

# Copy composer and install vendor
COPY composer.json composer.lock ./
RUN if [ ! -d vendor ]; then \
        composer install --no-dev --optimize-autoloader --no-interaction; \
    fi

# Copy application source
COPY . .

# Verify vendor exists
RUN if [ ! -d vendor ]; then \
        echo "ERROR: vendor directory not found!"; \
        exit 1; \
    fi

EXPOSE 9000
CMD ["php-fpm"]
```

### docker/node/Dockerfile (optional)
```dockerfile
FROM node:20-alpine

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm install --production

COPY . .

EXPOSE 3000
CMD ["node", "server.js"]
```

### docker/nginx/default.conf
Nginx config with YouTube/InnerTube proxy, Range support, SSL, caching.

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name localhost 127.0.0.1;

    # Proxy to PHP-FPM for API routes
    location /api/ {
        proxy_pass http://php-fpm:9000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    # Proxy YouTube/InnerTube API
    location /proxy/ {
        proxy_pass http://www.youtube.com;
        proxy_set_header Host www.youtube.com;
        proxy_set_header Connection "";
        proxy_ssl_server_name on;
        proxy_ssl_name www.youtube.com;
        proxy_ssl_version TLSv1.2 TLSv1.3;
        proxy_ssl on;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_cache valid;
        proxy_cache_key $request_uri;
        proxy_cache_valid 200 302 60m;
        proxy_cache_valid any 1m;
    }

    # Range request support for video player
    location /video/ {
        proxy_pass http://www.youtube.com;
        proxy_set_header Range $http_range;
        proxy_set_header If-Range $http_if_range;
        proxy_set_header Host www.youtube.com;
        proxy_buffering on;
        proxy_request_buffering off;
        valid_range 200-65535;
        reset_timedout_on_timeout on;
    }

    # Default location
    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # PHP handling
    location ~ \.php$ {
        fastcgi_pass php-fpm:9000;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Cache control
    location ~* \.(?:ico|jpg|jpeg|png|gif|svg|webp|mp4|mov|avi|mp3|m4v|pdf)$ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        proxy_pass http://www.youtube.com;
    }
}
```

### .env.example
Environment variables with optional upstream proxy support.

```
# OldPipe Environment Variables
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost

# Docker Network
PHP_UPSTREAM_ADDRESS=php-fpm:9000

# Optional upstream proxy (SOCKS5/HTTP)
# Format: protocol://host:port
# Uncomment and set if needed:
# HTTP_PROXY=socks5://127.0.0.1:1080
# HTTPS_PROXY=socks5://127.0.0.1:1080

# YouTube proxy settings (if not using direct connection)
# PROXY_TYPE=direct|nginx|socks5
PROXY_TYPE=direct

# SSL Settings (for HTTPS via mkcert)
OLDPIPE_HTTPS=false

# Port settings
NGINX_PORT=80
NGINX_SSL_PORT=443
PHP_FPM_PORT=9000
```

### .dockerignore
```
# Ignore local files and directories
.git
.env
vendor
composer.json
composer.lock
.htmlcoverage
.DS_Store
node_modules
*.log

# But keep docker-related dirs
docker/
scripts/
nginx/certs/
```

---

## 2. Windows Scripts

### scripts/install-windows.ps1
PowerShell script with auto-elevation for hosts/cert steps.

```powershell
<#
.SYNOPSIS
    OldPipe installation script for Windows.

.DESCRIPTION
    Checks prerequisites (git, Docker Desktop, nodejs), installs host entries,
    and prepares the environment for OldPipe.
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

# Add OldPipe entries between markers
$hostsContent = Get-Content -Path $hostsPath
$beginMarker = "# BEGIN OLDPIPE"
$endMarker = "# END OLDPIPE"

$newEntries = @"
# OldPipe proxy entries
127.0.0.1 localhost
::1 localhost
"@

# Insert markers and entries if not present
if ($hostsContent -notmatch [regex]::Escape($beginMarker)) {
    # Insert begin marker after first line
    $hostsContent | ForEach-Object {
        $_
        if ($_.Trim() -eq "" -and -not $inserted) {
            $inserted = $true
            # Actually, let's insert at the end before any existing markers
        }
    }
    
    # More robust approach: find location and insert
    $content = Get-Content -Path $hostsPath -Raw
    
    # Check if markers exist
    $hasBegin = $content -match [regex]::Escape($beginMarker)
    $hasEnd = $content -match [regex]::Escape($endMarker)
    
    if (-not $hasBegin) {
        # Add markers and entries at the end
        $content = $content + "`n" + $beginMarker + "`n" + $newEntries + $endMarker + "`n"
    } else {
        # Markers exist, check for duplicate entries
        Write-Host "  Host markers already exist, skipping." -ForegroundColor Gray
    }
    
    Set-Content -Path $hostsPath -Value $content -Encoding UTF8 noBOM
    Write-Host "  Hosts file updated." -ForegroundColor Green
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
```

### scripts/install.bat
Batch file launcher that calls PowerShell script.

```batch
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
```

### scripts/uninstall-hosts-windows.ps1
PowerShell script to remove OldPipe hosts entries.

```powershell
<#
.SYNOPSIS
    Uninstall OldPipe hosts entries.
#>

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
```

### scripts/start-windows.bat
Batch file to start Docker and the application.

```batch
@echo off
:: OldPipe Windows Start Script

:: Check Docker Engine
echo Checking Docker Engine status...
docker info >nul 2>&1
if %errorLevel% neq 0 (
    echo Docker Engine is not running.
    echo Please start Docker Desktop first.
    pause
    exit /b
)
echo Docker Engine is running.

:: Copy .env.example to .env if .env doesn't exist
if not exist .env (
    if exist .env.example (
        copy .env.example .env
        echo Created .env from .env.example
    ) else (
        echo .env.example not found!
        pause
        exit /b
    )
)

echo Starting OldPipe containers...
docker compose up -d --build
echo OldPipe is starting. Open http://localhost in your browser.

:: Wait a moment and check
timeout /t 5 /nobreak >nul
docker compose ps
```

### scripts/stop-windows.bat
Batch file to stop Docker.

```batch
@echo off
:: OldPipe Windows Stop Script

echo Stopping OldPipe containers...
docker compose down

echo OldPipe containers stopped.
echo Run docker compose up -d to restart.
```

---

## 3. Linux/macOS Scripts

### scripts/install-unix.sh
Bash script for Linux and macOS.

```bash
#!/usr/bin/env bash
#
# OldPipe Installation Script for Linux/macOS
# Idempotent: safe to run multiple times

set -euo pipefail

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_warn() { echo -e "${YELLOW}[WARNING]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

# Detect OS
detect_os() {
    case "$(uname -s)" in
        Linux*)     OS="linux";;
        Darwin*)    OS="macos";;
        *)          OS="unknown";;
    esac
    log_info "Detected OS: $OS"
}

# Check prerequisites
check_prerequisites() {
    log_info "Checking prerequisites..."
    
    # Check git
    if ! command -v git &> /dev/null; then
        log_error "git not found."
        case $OS in
            linux)
                log_warn "Try: sudo apt install git | sudo dnf install git | sudo pacman -S git"
                ;;
            macos)
                log_warn "Try: brew install git"
                ;;
        esac
        read -p "Install git now? (y/n) " -n 1 -r
        if [[ $REPLY =~ ^[Yy]$ ]]; then
            case $OS in
                linux)
                    if [ -f /etc/debian_version ]; then sudo apt update && sudo apt install -y git ;;
                    elif [ -f /etc/fedora-release ]; then sudo dnf install -y git ;;
                    elif [ -f /etc/arch-release ]; then sudo pacman -S --noconfirm git ;;
                    ;;
                macos)
                    brew install git ;;
                    ;;
            esac
        else
            log_error "git is required. Exiting."
            exit 1
        fi
    else
        log_info "git found."
    fi
    
    # Check Docker
    if ! command -v docker &> /dev/null; then
        log_error "Docker not found."
        case $OS in
            linux)
                log_warn "Install Docker: https://docs.docker.com/engine/install/"
                log_warn "For apt: sudo apt install docker.io"
                ;;
            macos)
                log_warn "Install Docker Desktop or Colima/OrbStack"
                log_warn "Try: brew install --cask docker colima orb-stack"
                ;;
        esac
        read -p "Install Docker now? (y/n) " -n 1 -r
        if [[ $REPLY =~ ^[Yy]$ ]]; then
            # User declined - just warn and continue, they need to install manually
            log_warn "Docker is required. Please install it manually and re-run this script."
        fi
    else
        log_info "Docker found."
    fi
    
    # Check node (optional)
    if ! command -v node &> /dev/null; then
        log_warn "node.js not found (optional)."
    else
        log_info "node.js found."
    fi
}

# Idempotent hosts file update
update_hosts_unix() {
    log_info "Updating /etc/hosts for OldPipe..."
    
    HOSTS_FILE="/etc/hosts"
    BACKUP_FILE="/etc/hosts.oldpipe-backup"
    BEGIN_MARKER="# BEGIN OLDPIPE"
    END_MARKER="# END OLDPIPE"
    NEW_ENTRIES="127.0.0.1 localhost\n::1 localhost"
    
    # Backup if not already backed up
    if [ ! -f "$BACKUP_FILE" ]; then
        cp "$HOSTS_FILE" "$BACKUP_FILE"
        log_info "Backed up original hosts file to $BACKUP_FILE"
    fi
    
    # Read current hosts content
    if [ -f "$HOSTS_FILE" ]; then
        HOSTS_CONTENT=$(cat "$HOSTS_FILE")
    else
        HOSTS_CONTENT=""
    fi
    
    # Check if markers already exist
    HAS_BEGIN=$(echo "$HOSTS_CONTENT" | grep -c "$BEGIN_MARKER" || true)
    HAS_END=$(echo "$HOSTS_CONTENT" | grep -c "$END_MARKER" || true)
    
    if [ "$HAS_BEGIN" -eq 0 ] || [ "$HAS_END" -eq 0 ]; then
        # Add markers and entries at the end of the file
        echo -e "$HOSTS_CONTENT${NEW_ENTRIES}" > "$HOSTS_FILE"
        # Actually let's be smarter - insert between markers
        # If no markers, append at end
        printf "%s\n%s\n%s\n" "$HOSTS_CONTENT" "$BEGIN_MARKER" "$NEW_ENTRIES" "$END_MARKER" >> "$HOSTS_FILE"
        log_info "Added OldPipe markers to /etc/hosts"
    else
        log_info "OldPipe markers already present in /etc/hosts, skipping."
    fi
    
    # Remove duplicates - ensure only one set of markers exists
    # Keep first occurrence, remove subsequent ones
    TMP_FILE=$(mktemp)
    awk -v begin="$BEGIN_MARKER" -v end="$END_MARKER" '
    {
        if ($0 ~ "^" begin) { 
            in_block=1; 
            print; 
            next 
        }
        if ($0 ~ "^" end) { 
            in_block=0; 
            print; 
            next 
        }
        if (in_block) next
        print
    }' "$HOSTS_FILE" > "$TMP_FILE"
    mv "$TMP_FILE" "$HOSTS_FILE"
    
    # Add markers if they were removed by dedup
    if ! grep -q "$BEGIN_MARKER" "$HOSTS_FILE"; then
        echo -e "$BEGIN_MARKER\n$NEW_ENTRIES\n$END_MARKER" >> "$HOSTS_FILE"
    fi
    
    # Flush DNS cache
    log_info "Flushing DNS cache..."
    
    case $OS in
        linux)
            if command -v resolvectl &> /dev/null; then
                resolvectl flush-caches
            elif systemctl restart dnsmasq 2>/dev/null; then
                :
            else
                nscd -i hosts 2>/dev/null || true
            fi
            ;;
        macos)
            if command -v dscacheutil &> /dev/null; then
                dscacheutil -flushcache
            fi
            if command -v killall &> /dev/null; then
                killall mDNSResponder 2>/dev/null || true
            fi
            ;;
    esac
    
    log_info "DNS cache flushed."
}

# Main installation
main() {
    detect_os
    check_prerequisites
    update_hosts_unix
    
    log_info "╔═════════════════════════════════════════════════════════════╗"
    log_info "║  OldPipe Unix installation completed successfully!        ║"
    log_info "╚═════════════════════════════════════════════════════════════╝"
    log_info ""
    log_info "Next steps:"
    log_info "  1. Copy .env.example to .env: cp .env.example .env"
    log_info "  2. Run: scripts/start-unix.sh"
    log_info "  3. Open http://localhost in your browser"
}

main "$@"
```

### scripts/uninstall-unix.sh
```bash
#!/usr/bin/env bash
#
# OldPipe Uninstallation Script for Linux/macOS
# Removes hosts entries and resets configuration

set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_warn() { echo -e "${YELLOW}[WARNING]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

detect_os() {
    case "$(uname -s)" in
        Linux*)     OS="linux";;
        Darwin*)    OS="macos";;
        *)          OS="unknown";;
    esac
}

HOSTS_FILE="/etc/hosts"
BACKUP_FILE="/etc/hosts.oldpipe-backup"
BEGIN_MARKER="# BEGIN OLDPIPE"
END_MARKER="# END OLDPIPE"

log_info "Removing OldPipe hosts entries..."

if [ ! -f "$HOSTS_FILE" ]; then
    log_error "Hosts file not found at $HOSTS_FILE"
    exit 1
fi

# Restore from backup if exists
if [ -f "$BACKUP_FILE" ]; then
    cp "$BACKUP_FILE" "$HOSTS_FILE"
    log_info "Restored original hosts file from backup."
fi

# Remove OldPipe markers
if grep -q "$BEGIN_MARKER" "$HOSTS_FILE"; then
    # Remove lines between and including markers
    TMP_FILE=$(mktemp)
    awk -v begin="$BEGIN_MARKER" -v end="$END_MARKER '{
        if ($0 ~ "^" begin) { in_block=1; next }
        if ($0 ~ "^" end) { in_block=0; next }
        if (in_block) next
        print
    }' "$HOSTS_FILE" > "$TMP_FILE"
    mv "$TMP_FILE" "$HOSTS_FILE"
    log_info "Removed OldPipe markers from $HOSTS_FILE"
else
    log_info "No OldPipe markers found in $HOSTS_FILE"
fi

# Flush DNS cache
log_info "Flushing DNS cache..."
case $OS in
    linux)
        if command -v resolvectl &> /dev/null; then
            resolvectl flush-caches 2>/dev/null || true
        fi
        systemctl restart dnsmasq 2>/dev/null || true
        nscd -i hosts 2>/dev/null || true
        ;;
    macos)
        dscacheutil -flushcache 2>/dev/null || true
        killall mDNSResponder 2>/dev/null || true
        ;;
esac

log_info "DNS cache flushed."
log_info "OldPipe uninstallation complete."
```

### scripts/start-unix.sh
```bash
#!/usr/bin/env bash
#
# OldPipe Start Script for Linux/macOS
# Checks Docker, starts containers

set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

# Make executable: chmod +x scripts/start-unix.sh scripts/stop-unix.sh

# Check Docker daemon
log_info "Checking Docker daemon..."
if ! docker info > /dev/null 2>&1; then
    log_error "Docker daemon is not running!"
    log_error "Start Docker Desktop, Colima, or OrbStack first."
    exit 1
fi
log_info "Docker daemon is running."

# Copy .env.example to .env if .env doesn't exist
if [ ! -f .env ]; then
    if [ -f .env.example ]; then
        cp .env.example .env
        log_info "Created .env from .env.example"
    else
        log_error ".env.example not found!"
        exit 1
    fi
fi

# Source .env if available
if [ -f .env ]; then
    set -a
    source .env
    set +a
fi

log_info "Starting OldPipe containers..."
docker compose up -d --build

log_info "OldPipe is starting. Open http://localhost in your browser."

# Wait and verify
sleep 3
docker compose ps
```

### scripts/stop-unix.sh
```bash
#!/usr/bin/env bash
#
# OldPipe Stop Script for Linux/macOS
# Stops and removes containers

set -euo pipefail

RED='\033[0;31m'
GREEN='033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

log_info "Stopping OldPipe containers..."
docker compose down

log_info "OldPipe containers stopped."
log_info "Run: docker compose up -d to restart."
```

---

## 4. Local HTTPS and Checklist

### Certificate Setup (mkcert approach)

Create certificates in `docker/nginx/certs/`:

```
docker/nginx/certs/
├── localhost.pem
├── localhost-key.pem
└── README.md (mkcert instructions)
```

**mkcert fallback for HTTP/local port:**

If mkcert is not available, use self-signed certs:

```bash
# Generate self-signed certs openssl
openssl req -x509 -newkey rsa:2048 -keyout docker/nginx/certs/localhost-key.pem -out docker/nginx/certs/localhost.pem -days 365 -nodes -subj "/CN=localhost"
```

**Nginx config for HTTPS:**

Add to `docker/nginx/default.conf`:

```nginx
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name localhost 127.0.0.1;

    ssl_certificate /etc/nginx/certs/localhost.pem;
    ssl_certificate_key /etc/nginx/certs/localhost-key.pem;

    # ... rest of config
}
```

### Checklist for Verification

```
- [ ] docker compose up - running without errors
- [ ] nginx -t - configuration test passes
- [ ] curl -i -H "Range: bytes=0-1023" http://localhost/proxy/ - Range request returns 206
- [ ] curl -i http://localhost - Main page loads
- [ ] Browser opens at http://localhost or https://localhost (with mkcert)
- [ ] /etc/hosts or C:\Windows\System32\drivers\etc\hosts has # BEGIN OLDPIPE / # END OLDPIPE markers
- [ ] DNS cache flushed (ipconfig /flushdns or resolvectl flush-caches)
- [ ] vendor directory exists (composer install ran successfully)
- [ ] No duplicate hosts entries
```

---

## 5. README.md Structure (No Grammar Changes)

The README should be restructured with:
- Badges
- Table of ports/variables
- OS-specific blocks
- <details> for manual installation
- Tutorial-style getting started

Example front matter:
```
# OldPipe

![GitHub repo size](https://img.shields.io/github/repo-size/yukiscoffee/oldpipe?style=for-the-badge)
![PHP](https://img.shields.io/badge/PHP-8.2-blue?style=for-the-badge)
![Docker](https://img.shields.io/badge/Docker-20.10-green?style=for-the-badge)

## Table of Contents

1. [Quick Start](#quick-start)
2. [Docker Setup](#docker-setup)
3. [Windows Installation](#windows-installation)
4. [Linux/macOS Installation](#linuxmacos-installation)
5. [HTTPS Configuration](#https-configuration)
6. [Development](#development)
7. [Troubleshooting](#troubleshooting)

## Quick Start

### Using Docker (recommended)

```bash
# 1. Copy environment file
cp .env.example .env

# 2. Start the stack
docker compose up -d --build

# 3. Open your browser
open http://localhost
```

### Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `APP_URL` | `http://localhost` | Base application URL |
| `PHP_UPSTREAM_ADDRESS` | `php-fpm:9000` | PHP-FPM network address |
| `PROXY_TYPE` | `direct` | Proxy mode (direct|nginx|socks5) |
| `HTTP_PROXY` | _(empty)_ | Optional HTTP proxy URL |
| `HTTPS_PROXY` | _(empty)_ | Optional HTTPS proxy URL |

---

## Windows Installation

<details>
<summary>Click to expand Windows instructions</summary>

### Prerequisites
- Git (installed via winget or installer)
- Docker Desktop
- Node.js (optional, via winget)

### Installation Steps
1. Run `scripts\install-windows.ps1` (auto-elevates to admin for hosts file)
2. Run `scripts\start-windows.bat` to start Docker containers
3. Visit http://localhost in your browser

### Uninstalling Hosts
Run `scripts\uninstall-hosts-windows.ps1` to remove OldPipe hosts entries.

</details>

---

## Linux/macOS Installation

<details>
<summary>Click to expand Unix instructions</summary>

### Prerequisites
- Git
- Docker (Docker Desktop, Colima, or OrbStack)
- Node.js (optional)

### Installation Steps
1. Run `scripts/install-unix.sh` (idempotent, checks prerequisites)
2. Run `scripts/start-unix.sh` to start Docker containers
3. Visit http://localhost in your browser

### Uninstalling Hosts
Run `scripts/uninstall-unix.sh` to remove OldPipe hosts entries and restore original /etc/hosts.

</details>

---

## Manual Installation

<details>
<summary>Click to expand manual installation details</summary>

If you prefer not to use the automated scripts, here's what you need to do manually:

### Docker Manual Setup

1. Build and start containers:
   ```bash
   docker compose up -d --build
   ```

2. Manual hosts file update:
   Add to `/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts`:
   ```
   # BEGIN OLDPIPE
   127.0.0.1 localhost
   ::1 localhost
   # END OLDPIPE
   ```

3. Ensure vendor directory exists:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

4. Configure nginx proxy to YouTube/InnerTube API as specified in `docker/nginx/default.conf`.

### HTTPS with mkcert

1. Install mkcert: `brew install mkcert` (macOS) or download from https://github.com/FiloSottile/mkcert
2. Trust the local CA: `mkcert -install`
3. Generate certs: `mkcert localhost 127.0.0.1 ::1`
4. Place certs in `docker/nginx/certs/`
5. Restart nginx

</details>
```

# Tutoring Guide

## How to Install OldPipe Like a Living Person

OldPipe is a lightweight YouTube frontend that works by proxying requests through your server to YouTube's InnerTube API. Here's how to get it running step by step:

### Step 1: Ensure You Have the Basics

- **Git** - for version control and script operations
- **Docker & Docker Desktop/Colima/OrbStack** - to run the PHP-FPM and Nginx services
- **Optional**: Node.js if you need the optional Node.js service

### Step 2: Get the Code

```bash
git clone https://github.com/yukiscoffee/oldpipe.git
cd oldpipe
```

### Step 3: Environment Setup

```bash
# Copy the example environment file
cp .env.example .env

# Review and adjust .env if needed:
# - PHP_UPSTREAM_ADDRESS: Change if PHP-FPM is on a different network address
# - PROXY_TYPE: Set to 'socks5' if using a SOCKS5 proxy
# - HTTP_PROXY/HTTPS_PROXY: Set proxy URLs if needed
```

### Step 4: Run the Installation Script

**Windows:**
```powershell
# Right-click PowerShell → "Run as administrator"
.\scripts\install-windows.ps1
```

**Linux/macOS:**
```bash
chmod +x scripts/install-unix.sh
./scripts/install-unix.sh
```

### Step 5: Start the Application

**Windows:**
```batch
scripts\start-windows.bat
```

**Linux/macOS:**
```bash
chmod +x scripts/start-unix.sh
./scripts/start-unix.sh
```

### Step 6: Verify It Works

Open your browser and visit:
- `http://localhost` - Main OldPipe interface
- `http://localhost/api/` - API routes
- `http://localhost/proxy/` - YouTube proxy routes

Check the verification checklist in the README for DNS, hosts, and Range request testing.

### Step 7: Enjoy!

OldPipe should now be serving YouTube content through your local proxy. For issues, check the Troubleshooting section or run `docker compose logs` to see container output.
```
