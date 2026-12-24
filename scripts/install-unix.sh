#!/usr/bin/env bash
#
# OldPipe Installation Script for Linux/macOS
# Idempotent: safe to run multiple times
# Requires: bash, curl, sudo (for system-level changes)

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
        log_warn "Docker is required. Please install it manually and re-run this script."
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
    NEW_ENTRIES="127.0.0.1 localhost"
    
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
        printf "%s\n%s\n%s\n%s\n" "$HOSTS_CONTENT" "$BEGIN_MARKER" "$NEW_ENTRIES" "$END_MARKER" >> "$HOSTS_FILE"
        log_info "Added OldPipe markers to /etc/hosts"
    else
        log_info "OldPipe markers already present in /etc/hosts, skipping."
    fi
    
    # Remove duplicates - ensure only one set of markers exists
    # Keep first occurrence, remove subsequent ones
    TMP_FILE=$(mktemp)
    awk -v begin="$BEGIN_MARKER" -v end="$END_MARKER '{
        if ($0 ~ "^" begin) { in_block=1; print; next }
        if ($0 ~ "^" end) { in_block=0; print; next }
        if (in_block) next
        print
    }' "$HOSTS_FILE" > "$TMP_FILE"
    mv "$TMP_FILE" "$HOSTS_FILE"
    
    # Add markers if they were removed by dedup
    if ! grep -q "$BEGIN_MARKER" "$HOSTS_FILE"; then
        echo -e "$BEGIN_MARKER\n$NEW_ENTRIES\n$END_MARKER" >> "$HOSTS_FILE"
    fi
    
    # Flush DNS cache based on OS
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
            if command -v dscacheutil &> /dev/null; then
                dscacheutil -flushcache 2>/dev/null || true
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