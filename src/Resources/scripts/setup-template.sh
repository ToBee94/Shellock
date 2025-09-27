#!/bin/bash

# SSH Key Manager Server Registration Script
# Auto-generated for registration code: {{REGISTRATION_CODE}}
# Backend URL: {{BACKEND_URL}}

set -e

REGISTRATION_CODE="{{REGISTRATION_CODE}}"
BACKEND_URL="{{BACKEND_URL}}"
{{HOSTNAME_CHECK}}
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONFIG_FILE="/etc/ssh-key-manager/config"
SSHD_CONFIG="/etc/ssh/sshd_config"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m'

log() {
    echo -e "${GREEN}[INFO]${NC} $1" >&2
}

warn() {
    echo -e "${YELLOW}[WARN]${NC} $1" >&2
}

error() {
    echo -e "${RED}[ERROR]${NC} $1" >&2
    exit 1
}

check_root() {
    if [[ $EUID -ne 0 ]]; then
        error "This script must be run as root (current user: $(whoami), EUID: $EUID)"
    fi
}

check_dependencies() {
    local deps=("curl" "jq")
    for dep in "${deps[@]}"; do
        if ! command -v "$dep" &> /dev/null; then
            error "Required dependency '$dep' not found. Please install it first. (PATH: $PATH)"
        fi
    done
    log "All dependencies found: curl=$(which curl), jq=$(which jq)"
}

check_hostname() {
    if [[ -n "$EXPECTED_HOSTNAME" ]]; then
        local current_hostname=$(hostname -f)
        if [[ "$current_hostname" != "$EXPECTED_HOSTNAME" ]]; then
            warn "Expected hostname '$EXPECTED_HOSTNAME' but got '$current_hostname'"
            read -p "Continue anyway? (y/N): " -n 1 -r
            echo
            if [[ ! $REPLY =~ ^[Yy]$ ]]; then
                error "Hostname mismatch. Registration aborted."
            fi
        fi
    fi
}

register_server() {
    log "DEBUG: Entering register_server function"
    local hostname=$(hostname -f)
    local data="{\"hostname\": \"$hostname\"}"

    log "Registering server with hostname: $hostname"
    log "Calling: $BACKEND_URL/api/server-setup/register/$REGISTRATION_CODE"
    log "Data: $data"

    local response=$(curl -s -X POST \
        -H "Content-Type: application/json" \
        -d "$data" \
        "$BACKEND_URL/api/server-setup/register/$REGISTRATION_CODE" \
        -w "HTTP_STATUS:%{http_code}" \
        --max-time 30)

    log "Raw response: $response"

    local http_status=$(echo "$response" | grep -o "HTTP_STATUS:[0-9]*" | cut -d: -f2)
    local response_body=$(echo "$response" | sed 's/HTTP_STATUS:[0-9]*$//')

    log "HTTP Status: $http_status"
    log "Response Body: $response_body"

    if [[ "$http_status" != "200" ]]; then
        local error_msg=$(echo "$response_body" | jq -r '.error // "Unknown error"' 2>/dev/null || echo "Failed to parse error")
        error "Registration failed (HTTP $http_status): $error_msg"
    fi

    local server_id=$(echo "$response_body" | tr -d '\0' | jq -r '.serverId' 2>/dev/null)
    if [[ -z "$server_id" || "$server_id" == "null" ]]; then
        error "Failed to extract server ID from response: $response_body"
    fi

    log "Server registered successfully with ID: $server_id"
    echo "$server_id"
}

create_config_dir() {
    mkdir -p "$(dirname "$CONFIG_FILE")"
    # Make sure the directory is readable by everyone
    chmod 755 "$(dirname "$CONFIG_FILE")"
}

save_config() {
    local server_id="$1"

    cat > "$CONFIG_FILE" << EOF
BACKEND_URL="$BACKEND_URL"
SERVER_ID="$server_id"
REGISTRATION_CODE="$REGISTRATION_CODE"
REGISTERED_AT="$(date -Iseconds)"
EOF

    chmod 600 "$CONFIG_FILE"
    log "Configuration saved to $CONFIG_FILE"
}

create_authorized_keys_script() {
    local script_path="/usr/local/bin/ssh-key-manager-keys"

    cat > "$script_path" << 'EOF'
#!/bin/bash

# SSH Key Manager - AuthorizedKeysCommand Script
CONFIG_FILE="/etc/ssh-key-manager/config"

if [[ ! -f "$CONFIG_FILE" ]]; then
    echo "Error: Configuration file not found" >&2
    exit 1
fi

source "$CONFIG_FILE"

USERNAME="$1"
if [[ -z "$USERNAME" ]]; then
    echo "Error: Username not provided" >&2
    exit 1
fi

# Fetch SSH keys from backend
curl -s "$BACKEND_URL/api/ssh-keys/$SERVER_ID/$USERNAME" | jq -r '.keys[]?' 2>/dev/null || true
EOF

    chmod 755 "$script_path"
    log "Created AuthorizedKeysCommand script at $script_path"
}

configure_sshd() {
    local backup_file="${SSHD_CONFIG}.backup.$(date +%Y%m%d_%H%M%S)"

    # Backup original sshd_config
    cp "$SSHD_CONFIG" "$backup_file"
    log "Backed up sshd_config to $backup_file"

    # Remove existing AuthorizedKeysCommand settings
    sed -i '/^AuthorizedKeysCommand/d' "$SSHD_CONFIG"
    sed -i '/^AuthorizedKeysCommandUser/d' "$SSHD_CONFIG"

    # Add new settings
    cat >> "$SSHD_CONFIG" << EOF

# SSH Key Manager Configuration
AuthorizedKeysCommand /usr/local/bin/ssh-key-manager-keys %u
AuthorizedKeysCommandUser root
EOF

    log "Updated sshd_config"
}

test_sshd_config() {
    # Create privilege separation directory if it doesn't exist
    mkdir -p /run/sshd /var/run/sshd
    chmod 755 /run/sshd /var/run/sshd 2>/dev/null || true

    if ! sshd -t; then
        error "SSH configuration test failed. Please check sshd_config"
    fi
    log "SSH configuration test passed"
}

restart_sshd() {
    if systemctl is-active --quiet sshd; then
        systemctl restart sshd
        log "SSH daemon restarted"
    elif systemctl is-active --quiet ssh; then
        systemctl restart ssh
        log "SSH daemon restarted"
    else
        warn "Could not determine SSH service name. Please restart manually."
    fi
}

create_systemd_service() {
    cat > /etc/systemd/system/ssh-key-manager.service << EOF
[Unit]
Description=SSH Key Manager Health Check
After=network.target

[Service]
Type=oneshot
ExecStart=/usr/local/bin/ssh-key-manager-healthcheck
User=root

[Install]
WantedBy=multi-user.target
EOF

    cat > /etc/systemd/system/ssh-key-manager.timer << EOF
[Unit]
Description=SSH Key Manager Health Check Timer
Requires=ssh-key-manager.service

[Timer]
OnCalendar=*:0/5
Persistent=true

[Install]
WantedBy=timers.target
EOF

    cat > /usr/local/bin/ssh-key-manager-healthcheck << 'EOF'
#!/bin/bash
CONFIG_FILE="/etc/ssh-key-manager/config"

if [[ -f "$CONFIG_FILE" ]]; then
    source "$CONFIG_FILE"
    curl -s -X GET "$BACKEND_URL/api/ssh-keys/$SERVER_ID/healthcheck" > /dev/null 2>&1
fi
EOF

    chmod 755 /usr/local/bin/ssh-key-manager-healthcheck

    systemctl daemon-reload
    systemctl enable ssh-key-manager.timer
    systemctl start ssh-key-manager.timer

    log "Created and enabled health check service"
}

main() {
    log "Starting SSH Key Manager server registration"
    log "Registration code: $REGISTRATION_CODE"
    log "Backend URL: $BACKEND_URL"

    # Pre-flight checks
    check_root
    check_dependencies
    check_hostname

    # Main installation steps
    log "Step 1/7: Registering server with backend"
    server_id=$(register_server)

    log "Step 2/7: Creating configuration directory"
    create_config_dir

    log "Step 3/7: Saving configuration"
    save_config "$server_id"

    log "Step 4/7: Creating AuthorizedKeysCommand script"
    create_authorized_keys_script

    log "Step 5/7: Configuring SSH daemon"
    configure_sshd

    log "Step 6/7: Testing SSH configuration"
    test_sshd_config

    log "Step 7/7: Creating health check service"
    create_systemd_service

    log "Restarting SSH daemon"
    restart_sshd

    echo ""
    log "✓ SSH Key Manager installation completed successfully!"
    log "Server ID: $server_id"
    log "Configuration: $CONFIG_FILE"
    warn "Remember to configure users and SSH key access in the web interface"
}

main "$@"
