#!/usr/bin/env bash
#
# OldPipe Start Script for Linux/macOS
# Checks Docker, starts containers
# Make executable: chmod +x scripts/start-unix.sh scripts/stop-unix.sh

set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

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

# Node.js proxy (optional, port 3000)
log_info "Want the extra Node.js proxy running?"
log_info "It'll be available at http://localhost:3000/api/youtube/proxy"
log_info "Make sure the 'node' service is in docker-compose.yml"
log_info "Set PROXY_TYPE=socks5 in .env if using SOCKS5"
log_info "Otherwise, the main nginx proxy handles everything by default"

# Wait and verify
sleep 3
docker compose ps