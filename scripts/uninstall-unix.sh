#!/usr/bin/env bash
#
# OldPipe Uninstallation Script for Linux/macOS
# Removes hosts entries and resets configuration
# Requires: bash, sudo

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
    }' "$HOSTS_FILE" > "$TMP_FILE")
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
        if command -v dscacheutil &> /dev/null; then
            dscacheutil -flushcache 2>/dev/null || true
        fi
        if command -v killall &> /dev/null; then
            killall mDNSResponder 2>/dev/null || true
        fi
        ;;
esac

log_info "DNS cache flushed."
log_info "OldPipe uninstallation complete."