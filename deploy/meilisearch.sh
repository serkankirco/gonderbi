#!/usr/bin/env bash
#
# Gönderbi Commerce — Meilisearch kurulumu (tek seferlik, tekrar koşmak güvenli)
#
#   sudo bash /var/www/gonderbi-commerce/deploy/meilisearch.sh
#
# - Sadece 127.0.0.1:7700'de dinler (dışarıya açık değil; nginx'e dokunmaz)
# - Ayrı sistem kullanıcısı + systemd servisi; diğer sitelere dokunmaz
# - Master key üretir, api/.env'e SCOUT/MEILISEARCH satırlarını yazar
# - Ürünleri indexler
#
set -euo pipefail

APP_DIR="/var/www/gonderbi-commerce"
APP_USER="gonderbi"
PHP_VERSION="${PHP_VERSION:-$(cat $APP_DIR/.php-version 2>/dev/null || echo 8.4)}"
VERSION="${MEILI_VERSION:-latest}"   # ör. MEILI_VERSION=v1.12.8
BIN=/usr/local/bin/meilisearch
CONF=/etc/meilisearch.toml
DATA=/var/lib/meilisearch
ENV_FILE="$APP_DIR/api/.env"

[[ $EUID -eq 0 ]] || { echo "root olarak çalıştır (sudo)"; exit 1; }

if [[ ! -x $BIN ]]; then
  echo "==> Meilisearch indiriliyor ($VERSION)"
  case "$(uname -m)" in x86_64) ARCH=amd64 ;; aarch64) ARCH=aarch64 ;; *) echo "Desteklenmeyen mimari"; exit 1 ;; esac
  if [[ $VERSION == latest ]]; then URL="https://github.com/meilisearch/meilisearch/releases/latest/download/meilisearch-linux-$ARCH"
  else URL="https://github.com/meilisearch/meilisearch/releases/download/$VERSION/meilisearch-linux-$ARCH"; fi
  curl -fsSL "$URL" -o "$BIN.tmp"
  chmod 755 "$BIN.tmp" && mv "$BIN.tmp" "$BIN"
fi
"$BIN" --version

id meilisearch &>/dev/null || useradd --system --home "$DATA" --shell /usr/sbin/nologin meilisearch
mkdir -p "$DATA"
chown -R meilisearch:meilisearch "$DATA"

if [[ ! -f $CONF ]]; then
  echo "==> Ayar dosyası + master key"
  KEY="$(openssl rand -hex 32)"
  cat > "$CONF" <<TOML
env = "production"
master_key = "$KEY"
http_addr = "127.0.0.1:7700"
db_path = "$DATA/data.ms"
dump_dir = "$DATA/dumps"
snapshot_dir = "$DATA/snapshots"
no_analytics = true
max_indexing_memory = "1 GiB"
TOML
  chown root:meilisearch "$CONF"
  chmod 640 "$CONF"
fi
KEY="$(sed -n 's/^master_key = "\(.*\)"/\1/p' "$CONF")"

cat > /etc/systemd/system/meilisearch.service <<UNIT
[Unit]
Description=Meilisearch (gonderbi-commerce)
After=network.target

[Service]
User=meilisearch
Group=meilisearch
ExecStart=$BIN --config-file-path $CONF
Restart=on-failure
LimitNOFILE=65535

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now meilisearch
systemctl restart meilisearch

echo "==> Sağlık kontrolü"
for i in {1..20}; do curl -fs http://127.0.0.1:7700/health >/dev/null && break; sleep 1; done
curl -fs http://127.0.0.1:7700/health && echo

echo "==> api/.env"
set_env() {  # anahtar varsa değiştir, yoksa ekle (değer loglanmaz)
  if grep -q "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$2|" "$ENV_FILE"; else echo "$1=$2" >> "$ENV_FILE"; fi
}
set_env SCOUT_DRIVER meilisearch
set_env SCOUT_QUEUE true
set_env MEILISEARCH_HOST http://127.0.0.1:7700
set_env MEILISEARCH_KEY "$KEY"

cd "$APP_DIR/api"
artisan() { sudo -u "$APP_USER" -H php${PHP_VERSION} artisan "$@"; }
artisan config:cache >/dev/null
artisan horizon:terminate || true

echo "==> Index ayarları + ürünleri indexle (birkaç dakika)"
artisan scout:sync-index-settings
artisan scout:import 'App\Domain\Catalog\Models\Product'

echo "==> Meilisearch hazır. Deneme: cd $APP_DIR/api && sudo -u $APP_USER php artisan catalog:search kılıf"
