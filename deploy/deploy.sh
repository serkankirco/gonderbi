#!/usr/bin/env bash
#
# Gönderbi Commerce — güncelleme (her yeni sürümde)
#
#   sudo bash /var/www/gonderbi-commerce/deploy/deploy.sh            # git pull + güncelle
#   sudo bash /var/www/gonderbi-commerce/deploy/deploy.sh --no-pull  # kod zaten yerinde
#
set -euo pipefail

APP_DIR="/var/www/gonderbi-commerce"
APP_USER="gonderbi"
PHP_VERSION="${PHP_VERSION:-$(cat /var/www/gonderbi-commerce/.php-version 2>/dev/null || echo 8.4)}"
PHP="php${PHP_VERSION}"
PULL=1
[[ "${1:-}" == "--no-pull" ]] && PULL=0

[[ $EUID -eq 0 ]] || { echo "root olarak çalıştır (sudo)"; exit 1; }
cd "$APP_DIR/api"

as_app() { sudo -u "$APP_USER" -H "$@"; }
artisan() { as_app ${PHP} artisan "$@"; }

if [[ $PULL -eq 1 ]]; then
  if [[ -d "$APP_DIR/.git" ]]; then
    echo "==> git pull"
    as_app git -C "$APP_DIR" pull --ff-only
  else
    echo "[!] $APP_DIR git reposu değil, pull atlandı (yeni kodu rsync/scp ile at)."
  fi
fi

echo "==> Bakım modu"
artisan down --retry=15 || true
trap 'artisan up || true' EXIT

echo "==> composer install"
as_app composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress

echo "==> migrate"
artisan migrate --force

echo "==> cache / assets"
artisan storage:link 2>/dev/null || true
artisan filament:assets
artisan optimize:clear >/dev/null
artisan optimize
artisan filament:optimize

echo "==> PHP-FPM reload + Horizon restart"
systemctl reload php${PHP_VERSION}-fpm
artisan horizon:terminate || true   # supervisor yeniden başlatır

artisan up
trap - EXIT
echo "==> Deploy tamam"
