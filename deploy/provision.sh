#!/usr/bin/env bash
#
# Gönderbi Commerce — sunucu ilk kurulum (Ubuntu 22.04 / 24.04)
#
# Kullanım (repo klasörünün içinden, root olarak):
#   sudo bash deploy/provision.sh magaza.gonderbi.com
#   sudo PHP_VERSION=8.3 bash deploy/provision.sh magaza.gonderbi.com   # PPA'sız, sistem PHP'si
#
# Ne yapar:
#   - PHP 8.4 (ondrej PPA), PostgreSQL, Redis, Nginx, Supervisor, Composer kurar (varsa atlar)
#   - "gonderbi" sistem kullanıcısı, /var/www/gonderbi-commerce dizini
#   - Ayrı PHP-FPM pool, ayrı nginx site, ayrı veritabanı + rastgele şifre
#   - Horizon (supervisor) + scheduler (cron)
#
# Ne YAPMAZ (aynı sunucudaki mevcut siteleri korumak için):
#   - Başka nginx sitelerine, PHP pool'larına, veritabanlarına dokunmaz
#   - Firewall (ufw) ayarlamaz
#   - SSL sertifikası almaz (README'deki adıma bak)
#
# Tekrar çalıştırmak güvenli: mevcut .env ve DB şifresi korunur.

set -euo pipefail

DOMAIN="${1:-}"
APP_DIR="/var/www/gonderbi-commerce"
APP_USER="gonderbi"
DB_NAME="gonderbi_commerce"
DB_USER="gonderbi_commerce"
PHP_VERSION="${PHP_VERSION:-8.4}"
PHP="php${PHP_VERSION}"
SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

log()  { printf '\n\033[1;32m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m[!] %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31m[x] %s\033[0m\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "root olarak çalıştır: sudo bash deploy/provision.sh <domain>"
[[ -n "$DOMAIN" ]] || die "Domain ver: sudo bash deploy/provision.sh magaza.gonderbi.com"
[[ "$DOMAIN" =~ ^[a-z0-9.-]+$ ]] || die "Geçersiz domain: $DOMAIN"
[[ -f "$SRC_DIR/api/artisan" ]] || die "Repo bulunamadı: $SRC_DIR/api/artisan yok"
. /etc/os-release
[[ "$ID" == "ubuntu" ]] || warn "Ubuntu dışı sistem ($ID). Devam ediliyor ama test edilmedi."

render() { # render <template> <hedef>
  sed -e "s#__DOMAIN__#${DOMAIN}#g" -e "s#__APP_DIR__#${APP_DIR}#g" -e "s#__PHP_VERSION__#${PHP_VERSION}#g" "$1" > "$2"
}

# ---------------------------------------------------------------- paketler
log "Paketler kuruluyor"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq --allow-releaseinfo-change-label
apt-get install -y -qq software-properties-common ca-certificates curl unzip git rsync acl openssl >/dev/null

# Ubuntu 24.04 kendi deposunda 8.3 var; başka sürüm için ondrej PPA
if ! apt-cache show "${PHP}-fpm" >/dev/null 2>&1 && ! apt-cache policy | grep -q "ondrej/php"; then
  add-apt-repository -y ppa:ondrej/php >/dev/null
  apt-get update -qq --allow-releaseinfo-change-label
fi

apt-get install -y -qq \
  ${PHP}-fpm ${PHP}-cli ${PHP}-pgsql ${PHP}-redis ${PHP}-intl ${PHP}-mbstring ${PHP}-xml \
  ${PHP}-zip ${PHP}-curl ${PHP}-gd ${PHP}-bcmath ${PHP}-opcache ${PHP}-igbinary \
  postgresql redis-server nginx supervisor >/dev/null

if ! command -v composer >/dev/null; then
  log "Composer kuruluyor"
  EXPECTED="$(curl -fsSL https://composer.github.io/installer.sig)"
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  ACTUAL="$(${PHP} -r "echo hash_file('sha384', '/tmp/composer-setup.php');")"
  [[ "$EXPECTED" == "$ACTUAL" ]] || die "Composer installer imzası tutmadı"
  ${PHP} /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi

systemctl enable --now postgresql redis-server nginx supervisor ${PHP}-fpm >/dev/null

for i in {1..10}; do redis-cli ping >/dev/null 2>&1 && break; sleep 1; done
redis-cli ping >/dev/null 2>&1 || die "Redis çalışmıyor (systemctl status redis-server)"
sudo -u postgres psql -qtAc 'SELECT 1' >/dev/null || die "PostgreSQL çalışmıyor (systemctl status postgresql)"

# ---------------------------------------------------------------- kullanıcı + kod
log "Kullanıcı ve dizin: $APP_USER → $APP_DIR"
id "$APP_USER" >/dev/null 2>&1 || useradd --system --create-home --shell /bin/bash "$APP_USER"
mkdir -p "$APP_DIR"

if [[ "$SRC_DIR" != "$APP_DIR" ]]; then
  rsync -a --delete \
    --exclude '.git' --exclude 'api/vendor' --exclude 'api/node_modules' \
    --exclude 'api/.env' --exclude 'api/storage' --exclude 'api/public/storage' \
    "$SRC_DIR"/ "$APP_DIR"/
  # storage iskeleti (ilk kurulumda)
  if [[ ! -d "$APP_DIR/api/storage/framework" ]]; then
    rsync -a "$SRC_DIR/api/storage/" "$APP_DIR/api/storage/" --exclude 'logs/*.log'
  fi
fi
echo "$PHP_VERSION" > "$APP_DIR/.php-version"
chown -R "$APP_USER:$APP_USER" "$APP_DIR"

# ---------------------------------------------------------------- veritabanı
log "PostgreSQL: $DB_NAME"
ENV_FILE="$APP_DIR/api/.env"
if [[ -f "$ENV_FILE" ]] && grep -q '^DB_PASSWORD=' "$ENV_FILE"; then
  DB_PASS="$(grep '^DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2-)"
else
  DB_PASS="$(openssl rand -hex 24)"
fi

sudo -u postgres psql -v ON_ERROR_STOP=1 -q <<SQL
DO \$\$
BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '${DB_USER}') THEN
    CREATE ROLE ${DB_USER} LOGIN PASSWORD '${DB_PASS}';
  ELSE
    ALTER ROLE ${DB_USER} WITH LOGIN PASSWORD '${DB_PASS}';
  END IF;
END
\$\$;
SQL
sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1 \
  || sudo -u postgres createdb -O "$DB_USER" -E UTF8 "$DB_NAME"

# ---------------------------------------------------------------- .env
if [[ ! -f "$ENV_FILE" ]]; then
  log ".env oluşturuluyor"
  sed -e "s#__DOMAIN__#${DOMAIN}#g" -e "s#__DB_PASSWORD__#${DB_PASS}#g" \
    "$APP_DIR/api/.env.production.example" > "$ENV_FILE"
  chown "$APP_USER:$APP_USER" "$ENV_FILE"
  chmod 600 "$ENV_FILE"
else
  log ".env mevcut, korunuyor"
fi

# ---------------------------------------------------------------- PHP-FPM pool
log "PHP-FPM pool"
render "$APP_DIR/deploy/templates/php-fpm-pool.conf" "/etc/php/${PHP_VERSION}/fpm/pool.d/gonderbi.conf"
php-fpm${PHP_VERSION} -t 2>/dev/null || die "php-fpm config hatalı"
systemctl reload ${PHP}-fpm

# ---------------------------------------------------------------- uygulama
log "Uygulama kuruluyor (composer, migrate)"
sudo -u "$APP_USER" -H bash -c "cd '$APP_DIR/api' && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress"
if grep -q '^APP_KEY=$' "$ENV_FILE"; then
  sudo -u "$APP_USER" ${PHP} "$APP_DIR/api/artisan" key:generate --force
fi
PHP_VERSION="$PHP_VERSION" bash "$APP_DIR/deploy/deploy.sh" --no-pull
sudo -u "$APP_USER" ${PHP} "$APP_DIR/api/artisan" db:seed --force

# ---------------------------------------------------------------- nginx
log "Nginx site: $DOMAIN"
render "$APP_DIR/deploy/templates/nginx.conf" /etc/nginx/sites-available/gonderbi-commerce
# IPv6 kapalı sunucuda [::]:80 nginx'i düşürür
[[ -s /proc/net/if_inet6 ]] || sed -i '/listen \[::\]/d' /etc/nginx/sites-available/gonderbi-commerce
ln -sf /etc/nginx/sites-available/gonderbi-commerce /etc/nginx/sites-enabled/gonderbi-commerce
mkdir -p /etc/nginx/snippets
sed "s#__WEB_PORT__#$(cat "$APP_DIR/.web-port" 2>/dev/null || echo 3010)#g" "$APP_DIR/deploy/templates/nginx-web-proxy.conf" > /etc/nginx/snippets/gonderbi-web-proxy.conf
render "$APP_DIR/deploy/templates/nginx-internal.conf" /etc/nginx/sites-available/gonderbi-commerce-internal
ln -sf /etc/nginx/sites-available/gonderbi-commerce-internal /etc/nginx/sites-enabled/gonderbi-commerce-internal
nginx -t
systemctl reload nginx

# ---------------------------------------------------------------- horizon + cron
log "Horizon (supervisor) + scheduler (cron)"
render "$APP_DIR/deploy/templates/supervisor-horizon.conf" /etc/supervisor/conf.d/gonderbi-horizon.conf
for i in {1..10}; do supervisorctl status >/dev/null 2>&1 && break; [[ $i -eq 1 ]] && systemctl restart supervisor; sleep 1; done
supervisorctl reread >/dev/null
supervisorctl update >/dev/null
render "$APP_DIR/deploy/templates/cron" /etc/cron.d/gonderbi-scheduler
chmod 644 /etc/cron.d/gonderbi-scheduler

# ---------------------------------------------------------------- bitti
log "Kurulum tamam"
cat <<EOF

  Site      : http://${DOMAIN}/admin   (SSL için README → "SSL")
  Dizin     : ${APP_DIR}
  DB        : ${DB_NAME} / ${DB_USER}   (şifre: ${APP_DIR}/api/.env)
  Horizon   : supervisorctl status gonderbi-horizon

  Sıradaki adım — panel kullanıcısı oluştur:
    sudo -u ${APP_USER} ${PHP} ${APP_DIR}/api/artisan app:create-admin

EOF
