#!/usr/bin/env bash
#
# Gönderbi Commerce — güncelleme (her yeni sürümde)
#
#   sudo bash /var/www/gonderbi-commerce/deploy/deploy.sh            # git pull + güncelle
#   sudo bash /var/www/gonderbi-commerce/deploy/deploy.sh --no-pull  # kod zaten yerinde
#   sudo bash /root/gonderbi-commerce/deploy/deploy.sh --from /root/gonderbi-commerce  # tarball'dan
#
# --from: kodu verilen klasörden rsync'ler (.env, storage, vendor korunur).
# nginx / SSL ayarlarına dokunmaz (provision.sh'yi tekrar koşmak certbot ayarlarını ezer).
#
set -euo pipefail

APP_DIR="/var/www/gonderbi-commerce"
APP_USER="gonderbi"
PHP_VERSION="${PHP_VERSION:-$(cat /var/www/gonderbi-commerce/.php-version 2>/dev/null || echo 8.4)}"
PHP="php${PHP_VERSION}"
PULL=1
FROM=""
case "${1:-}" in
  --no-pull) PULL=0 ;;
  --from) PULL=0; FROM="${2:-}"; [[ -f "$FROM/api/artisan" ]] || { echo "Kaynak bulunamadı: $FROM/api/artisan"; exit 1; } ;;
esac

[[ $EUID -eq 0 ]] || { echo "root olarak çalıştır (sudo)"; exit 1; }
cd "$APP_DIR/api"

as_app() { sudo -u "$APP_USER" -H "$@"; }
artisan() { as_app ${PHP} artisan "$@"; }

if [[ -n "$FROM" && "$(cd "$FROM" && pwd)" != "$APP_DIR" ]]; then
  echo "==> Kod senkronu: $FROM → $APP_DIR"
  rsync -a --delete \
    --exclude '.git' --exclude '.php-version' --exclude '.web-port' --exclude 'api/vendor' --exclude 'api/node_modules' \
    --exclude 'api/.env' --exclude 'api/storage' --exclude 'api/public/storage' \
    --exclude 'web/node_modules' --exclude 'web/.next' --exclude 'web/.env.production' \
    "$FROM"/ "$APP_DIR"/
  chown -R "$APP_USER:$APP_USER" "$APP_DIR"
fi

if [[ $PULL -eq 1 ]]; then
  if [[ -d "$APP_DIR/.git" ]]; then
    echo "==> git pull"
    # Açık remote/dal: upstream ayarlı olmasa da çalışır
    as_app git -C "$APP_DIR" pull --ff-only origin main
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

if grep -q '^SCOUT_DRIVER=meilisearch' .env; then
  echo "==> Arama index ayarları"
  artisan scout:sync-index-settings || echo "UYARI: Meilisearch ayarları güncellenemedi"
fi

echo "==> PHP-FPM reload + Horizon restart"
systemctl reload php${PHP_VERSION}-fpm
artisan horizon:terminate || true   # supervisor yeniden başlatır

artisan up
trap - EXIT

# Vitrin build API ayaktayken (bakım modunda prerender boş/hatalı olur)
if [[ -f "$APP_DIR/web/package.json" ]] && command -v pm2 >/dev/null 2>&1 \
   && as_app pm2 describe gonderbi-web >/dev/null 2>&1; then
  echo "==> Vitrin: npm ci + build + pm2 reload"
  chown -R "$APP_USER:$APP_USER" "$APP_DIR/web"
  as_app bash -c "cd '$APP_DIR/web' && npm ci --no-audit --no-fund && npm run build"
  as_app pm2 reload gonderbi-web --update-env
else
  echo "[i] Vitrin kurulu değil (ilk kurulum: deploy/web.sh)"
fi

echo "==> Deploy tamam"
