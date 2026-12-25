#!/usr/bin/env bash
# ==============================================================================
# Devliopay — Interactive One-Command Production Installer (Ubuntu / Debian)
# Usage:
#   curl -fsSL https://raw.githubusercontent.com/Bebonaiem/devpay/master/install.sh | sudo bash
#
# Optional environment overrides:
#   DEVLIOPAY_REPO=https://github.com/Bebonaiem/devpay.git
#   DEVLIOPAY_REF=master   (or a release tag like v1.0.0)
# ==============================================================================

set -euo pipefail

REPO_URL="${DEVLIOPAY_REPO:-https://github.com/Bebonaiem/devpay.git}"
REPO_REF="${DEVLIOPAY_REF:-master}"
PHP_VERSION="8.3"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
BOLD='\033[1m'
NC='\033[0m'

info()    { echo -e "${CYAN}[INFO]${NC} $*"; }
success() { echo -e "${GREEN}[OK]${NC} $*"; }
warn()    { echo -e "${YELLOW}[WARN]${NC} $*"; }
error()   { echo -e "${RED}[ERROR]${NC} $*" >&2; exit 1; }

banner() {
    echo -e "${YELLOW}${BOLD}"
    echo "  ____             _ _                         "
    echo " |  _ \\  _____   _| (_) ___  _ __   __ _ _   _ "
    echo " | | | |/ _ \\ \\ / / | |/ _ \\| '_ \\ / _\` | | | |"
    echo " | |_| |  __/\\ V /| | | (_) | |_) | (_| | |_| |"
    echo " |____/ \\___| \\_/ |_|_|\\___/| .__/ \\__,_|\\__, |"
    echo "                            |_|          |___/ "
    echo -e "${NC}${BLUE}        Automated Billing & Pterodactyl Installer${NC}\n"
}

# Read from /dev/tty so `curl ... | sudo bash` remains interactive.
ask() {
    local prompt="$1"
    local default="${2:-}"
    local var_name="$3"
    local input=""

    if [[ -n "$default" ]]; then
        printf "%b" "${BOLD}${prompt}${NC} [${CYAN}${default}${NC}]: " >/dev/tty
    else
        printf "%b" "${BOLD}${prompt}${NC}: " >/dev/tty
    fi

    IFS= read -r input </dev/tty || true
    if [[ -z "$input" ]]; then
        input="$default"
    fi
    printf -v "$var_name" '%s' "$input"
}

ask_secret() {
    local prompt="$1"
    local var_name="$2"
    local input=""

    printf "%b" "${BOLD}${prompt}${NC}: " >/dev/tty
    IFS= read -r -s input </dev/tty || true
    echo >/dev/tty
    printf -v "$var_name" '%s' "$input"
}

ask_yes_no() {
    local prompt="$1"
    local default="${2:-n}"
    local hint="y/N"
    local ans=""
    [[ "$default" == "y" ]] && hint="Y/n"

    while true; do
        printf "%b" "${BOLD}${prompt}${NC} [${CYAN}${hint}${NC}]: " >/dev/tty
        IFS= read -r ans </dev/tty || true
        ans="${ans:-$default}"
        case "${ans,,}" in
            y|yes) return 0 ;;
            n|no)  return 1 ;;
            *) warn "Please enter y or n." ;;
        esac
    done
}

# Properly quote values for Laravel .env files.
env_quote() {
    local val="$1"
    val="${val//\\/\\\\}"
    val="${val//\"/\\\"}"
    val="${val//\$/\\\$}"
    printf '"%s"' "$val"
}

random_secret() {
    local len="${1:-24}"
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c "$len"
    else
        tr -dc 'A-Za-z0-9' </dev/urandom | head -c "$len"
    fi
}

detect_public_ip() {
    local ip=""
    ip="$(curl -fsS --max-time 4 https://api.ipify.org 2>/dev/null || true)"
    if [[ -z "$ip" ]]; then
        ip="$(hostname -I 2>/dev/null | awk '{print $1}' || echo "127.0.0.1")"
    fi
    echo "$ip"
}

# Pre-flight checks
[[ "$EUID" -eq 0 ]] || error "Please run this installer as root (e.g., sudo bash install.sh)."
command -v apt-get >/dev/null 2>&1 || error "Only Ubuntu / Debian systems (with apt-get) are supported."
[[ -r /dev/tty ]] || error "No interactive terminal (/dev/tty) detected."

banner

# ==============================================================================
# 1. Interactive Configuration Wizard
# ==============================================================================
info "Step 1/6 — Collecting installation settings\n"

ask "Installation directory" "/var/www/devliopay" APP_DIR
APP_DIR="${APP_DIR%/}"
[[ "$APP_DIR" == /* ]] || error "Installation directory must be an absolute path."

ask "Site name (APP_NAME)" "Devliopay" SITE_NAME

echo -e "\n${BOLD}How will users access the site?${NC}"
echo "  1) Domain name (recommended, supports free HTTPS SSL)"
echo "  2) Server IP address (HTTP)"
ACCESS_MODE=""
while [[ "$ACCESS_MODE" != "1" && "$ACCESS_MODE" != "2" ]]; do
    ask "Choose option (1 or 2)" "1" ACCESS_MODE
done

ENABLE_SSL="n"
SSL_EMAIL=""
HTTP_PORT="80"

if [[ "$ACCESS_MODE" == "1" ]]; then
    DOMAIN=""
    while [[ -z "$DOMAIN" ]]; do
        ask "Domain name (e.g. billing.example.com)" "" DOMAIN
        DOMAIN="${DOMAIN#http://}"
        DOMAIN="${DOMAIN#https://}"
        DOMAIN="${DOMAIN%%/*}"
    done
    if ask_yes_no "Enable free HTTPS SSL with Let's Encrypt (Certbot)?" "y"; then
        ENABLE_SSL="y"
        while [[ ! "$SSL_EMAIL" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; do
            ask "Email for Let's Encrypt SSL notices" "" SSL_EMAIL
        done
        APP_URL="https://${DOMAIN}"
    else
        APP_URL="http://${DOMAIN}"
    fi
    SERVER_NAME="$DOMAIN"
else
    DETECTED_IP="$(detect_public_ip)"
    ask "Server IP address" "$DETECTED_IP" SERVER_IP
    ask "HTTP port" "80" HTTP_PORT
    [[ "$HTTP_PORT" =~ ^[0-9]+$ ]] || error "Invalid port number."
    SERVER_NAME="_"
    if [[ "$HTTP_PORT" == "80" ]]; then
        APP_URL="http://${SERVER_IP}"
    else
        APP_URL="http://${SERVER_IP}:${HTTP_PORT}"
    fi
fi

# Language & currency
ask "Default interface language (en / ar)" "en" APP_LOCALE
APP_LOCALE="${APP_LOCALE,,}"
[[ "$APP_LOCALE" == "ar" || "$APP_LOCALE" == "en" ]] || APP_LOCALE="en"

ask "Base currency (USD / EUR / EGP)" "USD" BASE_CURRENCY
BASE_CURRENCY="${BASE_CURRENCY^^}"
[[ "$BASE_CURRENCY" == "USD" || "$BASE_CURRENCY" == "EUR" || "$BASE_CURRENCY" == "EGP" ]] || BASE_CURRENCY="USD"

# Admin account
echo -e "\n${BOLD}Administrator account${NC}"
ADMIN_EMAIL=""
while [[ ! "$ADMIN_EMAIL" =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]]; do
    ask "Admin email" "" ADMIN_EMAIL
done

ADMIN_PASSWORD=""
ADMIN_PASSWORD_CONFIRM=""
while true; do
    ask_secret "Admin password (min 8 chars)" ADMIN_PASSWORD
    if [[ "${#ADMIN_PASSWORD}" -lt 8 ]]; then
        warn "Password must be at least 8 characters."
        continue
    fi
    if [[ "$ADMIN_PASSWORD" == "password" ]]; then
        warn "Please choose a stronger password than 'password'."
        continue
    fi
    ask_secret "Confirm admin password" ADMIN_PASSWORD_CONFIRM
    if [[ "$ADMIN_PASSWORD" != "$ADMIN_PASSWORD_CONFIRM" ]]; then
        warn "Passwords do not match. Try again."
        continue
    fi
    break
done

# Database
echo -e "\n${BOLD}Database engine${NC}"
echo "  1) MariaDB / MySQL (recommended for production)"
echo "  2) SQLite (simple single-file database)"
DB_CHOICE=""
while [[ "$DB_CHOICE" != "1" && "$DB_CHOICE" != "2" ]]; do
    ask "Choose option (1 or 2)" "1" DB_CHOICE
done

DB_CONNECTION="sqlite"
DB_HOST="127.0.0.1"
DB_PORT="3306"
DB_DATABASE="devliopay"
DB_USERNAME="devliopay"
DB_PASSWORD=""
INSTALL_MARIADB="n"

if [[ "$DB_CHOICE" == "1" ]]; then
    DB_CONNECTION="mysql"
    if ask_yes_no "Install & auto-configure local MariaDB on this server?" "y"; then
        INSTALL_MARIADB="y"
        ask "Database name" "devliopay" DB_DATABASE
        ask "Database username" "devliopay" DB_USERNAME
        DB_PASSWORD="$(random_secret 24)"
    else
        ask "MySQL/MariaDB host" "127.0.0.1" DB_HOST
        ask "MySQL/MariaDB port" "3306" DB_PORT
        ask "Database name" "devliopay" DB_DATABASE
        ask "Database username" "devliopay" DB_USERNAME
        ask_secret "Database password" DB_PASSWORD
    fi
fi

# Company & Storefront details (optional)
COMPANY_NAME=""
COMPANY_ADDRESS=""
COMPANY_PHONE=""
TAX_ID=""
META_TITLE="$SITE_NAME"
META_DESC=""
REFERRAL_PERCENT="10"

echo
if ask_yes_no "Configure company details, SEO & referral settings now?" "y"; then
    ask "Company name (shown on invoices)" "$SITE_NAME" COMPANY_NAME
    ask "Company address" "" COMPANY_ADDRESS
    ask "Company phone" "" COMPANY_PHONE
    ask "Tax / VAT ID" "" TAX_ID
    ask "SEO meta title" "$SITE_NAME" META_TITLE
    ask "SEO meta description" "" META_DESC
    ask "Referral reward percent (%)" "10" REFERRAL_PERCENT
fi

# SMTP (optional)
MAIL_DRIVER="log"
MAIL_HOST=""
MAIL_PORT="587"
MAIL_ENCRYPTION="tls"
MAIL_USERNAME=""
MAIL_PASSWORD=""
MAIL_FROM_ADDRESS="noreply@${DOMAIN:-example.com}"
MAIL_FROM_NAME="$SITE_NAME"

echo
if ask_yes_no "Configure SMTP email now? (Recommended for receipts & verification codes)" "n"; then
    MAIL_DRIVER="smtp"
    ask "SMTP host (e.g. smtp.gmail.com)" "" MAIL_HOST
    ask "SMTP port" "587" MAIL_PORT
    ask "SMTP encryption (tls / ssl / none)" "tls" MAIL_ENCRYPTION
    ask "SMTP username" "" MAIL_USERNAME
    ask_secret "SMTP password" MAIL_PASSWORD
    ask "From email address" "$MAIL_FROM_ADDRESS" MAIL_FROM_ADDRESS
    ask "From name" "$SITE_NAME" MAIL_FROM_NAME
fi

# Optional Pterodactyl integration
PTERO_URL=""
PTERO_KEY=""
PTERO_CLIENT_KEY=""
echo
if ask_yes_no "Configure Pterodactyl panel connection now?" "n"; then
    ask "Pterodactyl panel URL (e.g. https://panel.example.com)" "" PTERO_URL
    PTERO_URL="${PTERO_URL%/}"
    ask_secret "Pterodactyl Application API key (ptla_...)" PTERO_KEY
    ask_secret "Pterodactyl Client API key (ptlc_..., optional for power controls)" PTERO_CLIENT_KEY
fi

# Optional Stripe integration
STRIPE_PK=""
STRIPE_RK=""
echo
if ask_yes_no "Configure Stripe payment gateway now?" "n"; then
    ask "Stripe Publishable key (pk_...)" "" STRIPE_PK
    ask_secret "Stripe Restricted key (rk_...)" STRIPE_RK
fi

# Summary
echo -e "\n${BOLD}============================================${NC}"
echo -e "${BOLD}Installation Summary${NC}"
echo -e "  Directory   : ${CYAN}${APP_DIR}${NC}"
echo -e "  Site name   : ${CYAN}${SITE_NAME}${NC}"
echo -e "  URL         : ${CYAN}${APP_URL}${NC} (SSL: ${ENABLE_SSL})"
echo -e "  Language    : ${CYAN}${APP_LOCALE}${NC} | Currency: ${CYAN}${BASE_CURRENCY}${NC}"
echo -e "  Admin email : ${CYAN}${ADMIN_EMAIL}${NC}"
echo -e "  Database    : ${CYAN}${DB_CONNECTION}${NC}"
echo -e "  Mail driver : ${CYAN}${MAIL_DRIVER}${NC}"
echo -e "  Pterodactyl : ${CYAN}$([[ -n "$PTERO_URL" ]] && echo "$PTERO_URL" || echo "skipped")${NC}"
echo -e "  Stripe      : ${CYAN}$([[ -n "$STRIPE_RK" ]] && echo "configured" || echo "skipped")${NC}"
echo -e "  Git ref     : ${CYAN}${REPO_REF}${NC}"
echo -e "${BOLD}============================================${NC}\n"

ask_yes_no "Proceed with installation?" "y" || { warn "Installation cancelled."; exit 0; }

# ==============================================================================
# 2. Install System Dependencies
# ==============================================================================
info "Step 2/6 — Installing system packages (PHP ${PHP_VERSION}, Nginx, Supervisor, Cron)..."
export DEBIAN_FRONTEND=noninteractive

apt-get update -qq
apt-get install -y -qq curl git unzip ca-certificates apt-transport-https lsb-release gnupg \
    nginx supervisor cron software-properties-common >/dev/null

# Add PHP 8.3 repository if needed
if ! apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then
    . /etc/os-release
    if [[ "${ID:-}" == "ubuntu" ]]; then
        add-apt-repository -y ppa:ondrej/php >/dev/null
    else
        curl -fsSL https://packages.sury.org/php/apt.gpg -o /etc/apt/trusted.gpg.d/php.gpg
        echo "deb https://packages.sury.org/php/ ${VERSION_CODENAME} main" >/etc/apt/sources.list.d/php.list
    fi
    apt-get update -qq
fi

apt-get install -y -qq \
    "php${PHP_VERSION}" "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-common" \
    "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-sqlite3" "php${PHP_VERSION}-mbstring" \
    "php${PHP_VERSION}-xml" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-zip" \
    "php${PHP_VERSION}-gd" "php${PHP_VERSION}-intl" "php${PHP_VERSION}-bcmath" >/dev/null

update-alternatives --set php "/usr/bin/php${PHP_VERSION}" >/dev/null 2>&1 || true

# Composer 2
if ! command -v composer >/dev/null 2>&1; then
    info "Installing Composer..."
    curl -fsSL https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer --quiet
fi

# MariaDB
if [[ "$INSTALL_MARIADB" == "y" ]]; then
    info "Installing & configuring MariaDB..."
    apt-get install -y -qq mariadb-server >/dev/null
    systemctl enable --now mariadb >/dev/null

    # Ensure safe identifiers
    if [[ ! "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ || ! "$DB_USERNAME" =~ ^[A-Za-z0-9_]+$ ]]; then
        error "Database name and username may only contain letters, numbers, and underscores."
    fi

    mariadb -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USERNAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'localhost';
FLUSH PRIVILEGES;
SQL
    success "MariaDB database '${DB_DATABASE}' created."
fi

# Certbot
if [[ "$ENABLE_SSL" == "y" ]]; then
    info "Installing Certbot for HTTPS SSL..."
    apt-get install -y -qq certbot python3-certbot-nginx >/dev/null
fi

success "System dependencies ready."

# ==============================================================================
# 3. Download Devliopay & Install PHP Dependencies
# ==============================================================================
info "Step 3/6 — Downloading Devliopay (${REPO_REF}) to ${APP_DIR}..."

if [[ -d "$APP_DIR" && -n "$(ls -A "$APP_DIR" 2>/dev/null || true)" ]]; then
    warn "Directory ${APP_DIR} is not empty."
    ask_yes_no "Continue and overwrite existing repository files inside ${APP_DIR}?" "n" || exit 1
    if [[ -d "${APP_DIR}/.git" ]]; then
        git -C "$APP_DIR" fetch --all --tags --quiet
        git -C "$APP_DIR" checkout --force "$REPO_REF" --quiet
    else
        TMP_CLONE="$(mktemp -d)"
        git clone --branch "$REPO_REF" --depth 1 "$REPO_URL" "$TMP_CLONE" --quiet
        cp -a "${TMP_CLONE}/." "$APP_DIR/"
        rm -rf "$TMP_CLONE"
    fi
else
    mkdir -p "$(dirname "$APP_DIR")"
    git clone --branch "$REPO_REF" --depth 1 "$REPO_URL" "$APP_DIR" --quiet
fi

cd "$APP_DIR"
export COMPOSER_ALLOW_SUPERUSER=1
composer install --no-dev --optimize-autoloader --no-interaction --quiet
success "Application files and Composer dependencies installed."

# ==============================================================================
# 4. Write .env, Migrate, Seed & Apply Initial Settings
# ==============================================================================
info "Step 4/6 — Writing .env, migrating database, and applying settings..."

if [[ ! -f .env ]]; then
    cp .env.example .env
fi

cat > .env <<EOF
APP_NAME=$(env_quote "$SITE_NAME")
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=$(env_quote "$APP_URL")
APP_LOCALE=$(env_quote "$APP_LOCALE")
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file

DEVLIOPAY_CURRENCY=$(env_quote "$BASE_CURRENCY")

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=error

DB_CONNECTION=$(env_quote "$DB_CONNECTION")
$(if [[ "$DB_CONNECTION" == "mysql" ]]; then
cat <<MYSQL_ENV
DB_HOST=$(env_quote "$DB_HOST")
DB_PORT=$(env_quote "$DB_PORT")
DB_DATABASE=$(env_quote "$DB_DATABASE")
DB_USERNAME=$(env_quote "$DB_USERNAME")
DB_PASSWORD=$(env_quote "$DB_PASSWORD")
MYSQL_ENV
fi)

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database

MAIL_MAILER=$(env_quote "$MAIL_DRIVER")
MAIL_SCHEME=null
MAIL_HOST=$(env_quote "$MAIL_HOST")
MAIL_PORT=$(env_quote "$MAIL_PORT")
MAIL_USERNAME=$(env_quote "$MAIL_USERNAME")
MAIL_PASSWORD=$(env_quote "$MAIL_PASSWORD")
MAIL_FROM_ADDRESS=$(env_quote "$MAIL_FROM_ADDRESS")
MAIL_FROM_NAME=$(env_quote "$MAIL_FROM_NAME")
EOF

chmod 640 .env

if [[ "$DB_CONNECTION" == "sqlite" ]]; then
    mkdir -p database
    touch database/database.sqlite
fi

php artisan key:generate --force --no-interaction
php artisan migrate --force --no-interaction
ADMIN_EMAIL="$ADMIN_EMAIL" ADMIN_PASSWORD="$ADMIN_PASSWORD" php artisan db:seed --force --no-interaction

# Persist all collected settings into the settings table cleanly via PHP (no shell injection).
DP_SITE_NAME="$SITE_NAME" \
DP_CURRENCY="$BASE_CURRENCY" \
DP_COMPANY_NAME="$COMPANY_NAME" \
DP_COMPANY_ADDRESS="$COMPANY_ADDRESS" \
DP_COMPANY_PHONE="$COMPANY_PHONE" \
DP_TAX_ID="$TAX_ID" \
DP_META_TITLE="$META_TITLE" \
DP_META_DESC="$META_DESC" \
DP_REFERRAL_PERCENT="$REFERRAL_PERCENT" \
DP_MAIL_DRIVER="$MAIL_DRIVER" \
DP_MAIL_HOST="$MAIL_HOST" \
DP_MAIL_PORT="$MAIL_PORT" \
DP_MAIL_ENCRYPTION="$MAIL_ENCRYPTION" \
DP_MAIL_USERNAME="$MAIL_USERNAME" \
DP_MAIL_PASSWORD="$MAIL_PASSWORD" \
DP_MAIL_FROM_ADDRESS="$MAIL_FROM_ADDRESS" \
DP_MAIL_FROM_NAME="$MAIL_FROM_NAME" \
DP_PTERO_URL="$PTERO_URL" \
DP_PTERO_KEY="$PTERO_KEY" \
DP_PTERO_CLIENT_KEY="$PTERO_CLIENT_KEY" \
DP_STRIPE_PK="$STRIPE_PK" \
DP_STRIPE_RK="$STRIPE_RK" \
php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Currency;
use App\Models\Setting;

$map = [
    'site.name' => getenv('DP_SITE_NAME'),
    'site.currency' => getenv('DP_CURRENCY'),
    'site.company_name' => getenv('DP_COMPANY_NAME'),
    'site.company_address' => getenv('DP_COMPANY_ADDRESS'),
    'site.company_phone' => getenv('DP_COMPANY_PHONE'),
    'site.tax_id' => getenv('DP_TAX_ID'),
    'site.meta_title' => getenv('DP_META_TITLE'),
    'site.meta_description' => getenv('DP_META_DESC'),
    'referral.percent' => getenv('DP_REFERRAL_PERCENT'),
    'mail.driver' => getenv('DP_MAIL_DRIVER'),
    'mail.host' => getenv('DP_MAIL_HOST'),
    'mail.port' => getenv('DP_MAIL_PORT'),
    'mail.encryption' => getenv('DP_MAIL_ENCRYPTION'),
    'mail.username' => getenv('DP_MAIL_USERNAME'),
    'mail.password' => getenv('DP_MAIL_PASSWORD'),
    'mail.from_address' => getenv('DP_MAIL_FROM_ADDRESS'),
    'mail.from_name' => getenv('DP_MAIL_FROM_NAME'),
];

foreach ($map as $key => $val) {
    if ($val !== false && $val !== '') {
        Setting::set($key, $val);
    }
}

$cur = strtoupper((string) getenv('DP_CURRENCY'));
if ($cur !== '' && Currency::query()->where('code', $cur)->exists()) {
    Currency::query()->update(['is_default' => false]);
    Currency::query()->where('code', $cur)->update(['is_default' => true]);
}

$pteroUrl = (string) getenv('DP_PTERO_URL');
$pteroKey = (string) getenv('DP_PTERO_KEY');
if ($pteroUrl !== '' && $pteroKey !== '') {
    Setting::set('server.pterodactyl.url', $pteroUrl);
    Setting::set('server.pterodactyl.key', $pteroKey);
    Setting::set('server.pterodactyl.enabled', '1');
    $clientKey = (string) getenv('DP_PTERO_CLIENT_KEY');
    if ($clientKey !== '') {
        Setting::set('server.pterodactyl.client_key', $clientKey);
    }
}

$stripeRk = (string) getenv('DP_STRIPE_RK');
if ($stripeRk !== '') {
    Setting::set('gateway.stripe.restricted_key', $stripeRk);
    $stripePk = (string) getenv('DP_STRIPE_PK');
    if ($stripePk !== '') {
        Setting::set('gateway.stripe.publishable_key', $stripePk);
    }
    Setting::set('gateway.stripe.enabled', '1');
}

Setting::flushCache();
PHP

php artisan storage:link --force >/dev/null 2>&1 || true
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

# Permissions
chown -R www-data:www-data "$APP_DIR"
find "$APP_DIR" -type f -exec chmod 644 {} +
find "$APP_DIR" -type d -exec chmod 755 {} +
chmod 640 "$APP_DIR/.env"
chmod -R 775 "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
if [[ "$DB_CONNECTION" == "sqlite" ]]; then
    chmod 664 "$APP_DIR/database/database.sqlite"
    chmod 775 "$APP_DIR/database"
fi

success "Database seeded, settings saved, and permissions applied."

# ==============================================================================
# 5. Configure Nginx, SSL, Supervisor Queue Worker & Cron
# ==============================================================================
info "Step 5/6 — Configuring Nginx, queue worker, and scheduler..."

PHP_SOCK="/run/php/php${PHP_VERSION}-fpm.sock"
cat > /etc/nginx/sites-available/devliopay <<NGINX
server {
    listen ${HTTP_PORT};
    listen [::]:${HTTP_PORT};
    server_name ${SERVER_NAME};

    root ${APP_DIR}/public;
    index index.php;
    charset utf-8;
    client_max_body_size 25M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php\$ {
        fastcgi_pass unix:${PHP_SOCK};
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX

ln -sf /etc/nginx/sites-available/devliopay /etc/nginx/sites-enabled/devliopay
if [[ "$HTTP_PORT" == "80" ]]; then
    rm -f /etc/nginx/sites-enabled/default
fi

nginx -t >/dev/null
systemctl enable --now "php${PHP_VERSION}-fpm" nginx >/dev/null
systemctl reload nginx

if [[ "$ENABLE_SSL" == "y" ]]; then
    info "Requesting Let's Encrypt SSL certificate for ${DOMAIN}..."
    if certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos -m "$SSL_EMAIL" --redirect; then
        success "HTTPS SSL enabled for ${DOMAIN}."
    else
        warn "Certbot failed (make sure DNS A-record points to this server and port 80 is open)."
        warn "You can retry later with: sudo certbot --nginx -d ${DOMAIN}"
    fi
fi

# Supervisor queue worker
cat > /etc/supervisor/conf.d/devliopay-worker.conf <<SUPERVISOR
[program:devliopay-worker]
process_name=%(program_name)s_%(process_num)02d
command=/usr/bin/php${PHP_VERSION} ${APP_DIR}/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=${APP_DIR}/storage/logs/worker.log
stopwaitsecs=3600
SUPERVISOR

systemctl enable --now supervisor >/dev/null
supervisorctl reread >/dev/null
supervisorctl update >/dev/null
supervisorctl restart devliopay-worker >/dev/null 2>&1 || true

# Scheduler cron
cat > /etc/cron.d/devliopay <<CRON
* * * * * www-data cd ${APP_DIR} && /usr/bin/php${PHP_VERSION} artisan schedule:run >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/devliopay
systemctl enable --now cron >/dev/null

success "Nginx, Supervisor worker, and Cron scheduler configured."

# ==============================================================================
# 6. Health Check & Summary
# ==============================================================================
info "Step 6/6 — Running Devliopay doctor check...\n"
sudo -u www-data php "${APP_DIR}/artisan" billing:doctor || true

echo -e "\n${GREEN}${BOLD}============================================================${NC}"
echo -e "${GREEN}${BOLD}  Devliopay installation complete!${NC}"
echo -e "${GREEN}${BOLD}============================================================${NC}"
echo -e "  Site URL    : ${CYAN}${APP_URL}${NC}"
echo -e "  Admin Panel : ${CYAN}${APP_URL}/admin${NC}"
echo -e "  Admin Email : ${CYAN}${ADMIN_EMAIL}${NC}"
echo -e "  App Path    : ${CYAN}${APP_DIR}${NC}"
echo -e "  Queue Logs  : ${CYAN}${APP_DIR}/storage/logs/worker.log${NC}"
echo
echo -e "${BOLD}Next steps:${NC}"
echo "  1. Sign in to ${APP_URL}/admin and enable 2FA on your account."
echo "  2. In Admin -> Gateways -> Stripe, verify keys & click Auto-create webhook."
echo "  3. In Admin -> Servers -> Pterodactyl, verify URL + API keys (Save & test)."
echo "  4. In Admin -> Settings -> Email, send a test email to confirm SMTP."
echo "  5. Create your products & pricing in Admin -> Products."
echo -e "${GREEN}${BOLD}============================================================${NC}\n"
