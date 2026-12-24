#!/usr/bin/env bash
#
# OldPipe Stop Script for Linux/macOS
# Stops and removes containers

set -euo pipefail

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log_info() { echo -e "${GREEN}[INFO]${NC} $1"; }
log_error() { echo -e "${RED}[ERROR]${NC} $1"; }

log_info "Stopping OldPipe containers..."
docker compose down

log_info "OldPipe containers stopped."
log_info "Run: docker compose up -d to restart."