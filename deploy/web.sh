#!/usr/bin/env bash
#
# Gönderbi Commerce — Next.js vitrin kurulumu (sunucuda BİR KEZ, root)
#
#   sudo bash /var/www/gonderbi-commerce/deploy/web.sh magaza.gonderbi.com
#   sudo WEB_PORT=3055 bash .../web.sh magaza.gonderbi.com   # portu elle seç
#
# Yapar: Node 22 + PM2 (yoksa), web/.env.production, build, PM2 (gonderbi kullanıcısı, boş port; .web-port dosyasında),
#        iç API sitesi (127.0.0.1:8081), mevcut nginx sitesinde "/" → vitrin yönlendirmesi.
# Dokunmaz: SSL/certbot satırları, başka nginx siteleri, mevcut Node kurulumu (eskiyse durur).
# Tekrar çalıştırılabilir. Sonraki güncellemeler: deploy.sh
#
set -euo pipefail

DOMAIN="${1:-}"
APP_DIR="/var/www/gonderbi-commerce"
APP_USER="gonderbi"
PORT_FILE="$APP_DIR/.web-port"
SITE="/etc/nginx/sites-available/gonderbi-commerce"
PHP_VERSION="${PHP_VERSION:-$(cat "$APP_DIR/.php-version" 2>/dev/null || echo 8.4)}"

log() { echo -e "\n==> $*"; }
die() { echo "HATA: $*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "root olarak çalıştır (sudo)"
[[ -n "$DOMAIN" ]] || die "Domain ver: sudo bash deploy/web.sh magaza.gonderbi.com"
[[ "$DOMAIN" =~ ^[a-z0-9.-]+$ ]] || die "Geçersiz domain: $DOMAIN"
[[ -f "$APP_DIR/web/package.json" ]] || die "$APP_DIR/web yok — önce deploy.sh ile kodu güncelle"
[[ -f "$SITE" ]] || die "$SITE yok — önce provision.sh"
APP_HOME="$(getent passwd "$APP_USER" | cut -d: -f6)"
[[ -n "$APP_HOME" ]] || die "$APP_USER kullanıcısı yok — önce provision.sh"

as_app() { sudo -u "$APP_USER" -H "$@"; }

# ---------------------------------------------------------------- Node + PM2
if command -v node >/dev/null 2>&1; then
  NODE_MAJOR="$(node -p 'process.versions.node.split(".")[0]')"
  [[ "$NODE_MAJOR" -ge 20 ]] || die "Sunucudaki Node $(node -v) eski (>=20 gerekli). Başka siteler kullanıyor olabilir; elle güncelle."
  log "Node $(node -v) mevcut"
else
  log "Node 22 kuruluyor (NodeSource)"
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash - >/dev/null
  apt-get install -y nodejs >/dev/null
fi
command -v pm2 >/dev/null 2>&1 || { log "PM2 kuruluyor"; npm install -g pm2 >/dev/null; }

# ---------------------------------------------------------------- port
port_busy() { ss -ltnH "sport = :$1" | grep -q .; }
WEB_RUNNING=0; as_app pm2 describe gonderbi-web >/dev/null 2>&1 && WEB_RUNNING=1
if [[ -n "${WEB_PORT:-}" ]]; then
  :
elif [[ -f "$PORT_FILE" ]]; then
  WEB_PORT="$(cat "$PORT_FILE")"
else
  WEB_PORT=""
  for p in $(seq 3010 3099); do port_busy "$p" || { WEB_PORT="$p"; break; }; done
  [[ -n "$WEB_PORT" ]] || die "3010-3099 arası boş port yok; WEB_PORT=... ile ver"
fi
[[ "$WEB_PORT" =~ ^[0-9]+$ ]] || die "Geçersiz port: $WEB_PORT"
if port_busy "$WEB_PORT" && [[ $WEB_RUNNING -eq 0 ]]; then
  die "Port $WEB_PORT başka bir uygulamada. Başka port: sudo WEB_PORT=3055 bash $0 $DOMAIN"
fi
echo "$WEB_PORT" > "$PORT_FILE"
log "Vitrin portu: $WEB_PORT"

# ---------------------------------------------------------------- iç API sitesi
render() {
  sed -e "s#__WEB_PORT__#${WEB_PORT}#g" -e "s#__DOMAIN__#${DOMAIN}#g" -e "s#__APP_DIR__#${APP_DIR}#g" -e "s#__PHP_VERSION__#${PHP_VERSION}#g" "$1" > "$2"
}
log "nginx: iç API (127.0.0.1:8081) + proxy snippet"
mkdir -p /etc/nginx/snippets
render "$APP_DIR/deploy/templates/nginx-web-proxy.conf" /etc/nginx/snippets/gonderbi-web-proxy.conf
render "$APP_DIR/deploy/templates/nginx-internal.conf" /etc/nginx/sites-available/gonderbi-commerce-internal
ln -sf /etc/nginx/sites-available/gonderbi-commerce-internal /etc/nginx/sites-enabled/gonderbi-commerce-internal
nginx -t || { rm -f /etc/nginx/sites-enabled/gonderbi-commerce-internal; die "nginx -t başarısız (iç site kaldırıldı)"; }
systemctl reload nginx
curl -fsS -o /dev/null "http://127.0.0.1:8081/api/v1/categories" || die "İç API cevap vermiyor: http://127.0.0.1:8081/api/v1/categories"

# ---------------------------------------------------------------- env + build
ENV_FILE="$APP_DIR/web/.env.production"
if [[ ! -f "$ENV_FILE" ]]; then
  log "web/.env.production oluşturuluyor"
  printf 'API_URL=http://127.0.0.1:8081/api/v1\nNEXT_PUBLIC_SITE_URL=https://%s\n' "$DOMAIN" > "$ENV_FILE"
  chown "$APP_USER:$APP_USER" "$ENV_FILE"
fi

log "npm ci + build"
chown -R "$APP_USER:$APP_USER" "$APP_DIR/web"
as_app bash -c "cd '$APP_DIR/web' && npm ci --no-audit --no-fund && npm run build"

# ---------------------------------------------------------------- PM2
log "PM2: gonderbi-web"
# Port, npm argümanı olarak PM2'ye kaydedilir (reload'da env'e bağlı kalmaz)
as_app pm2 delete gonderbi-web >/dev/null 2>&1 || true
as_app bash -c "cd '$APP_DIR/web' && pm2 start npm --name gonderbi-web -- start -- -p $WEB_PORT"
as_app pm2 save >/dev/null
pm2 startup systemd -u "$APP_USER" --hp "$APP_HOME" >/dev/null
for i in $(seq 1 30); do curl -fsS -o /dev/null "http://127.0.0.1:$WEB_PORT/" && break; sleep 1; done
curl -fsS -o /dev/null "http://127.0.0.1:$WEB_PORT/" || die "Vitrin açılmadı: sudo -u $APP_USER pm2 logs gonderbi-web"

# ---------------------------------------------------------------- public nginx: "/" → vitrin
# İdempotent: eksik parçaları ekler; değişiklik yoksa dosyaya dokunmaz.
cp -a "$SITE" "$SITE.bak-web.tmp"
set +e
python3 - "$SITE" <<'PY'
import re, sys
p = sys.argv[1]; s = open(p).read(); orig = s
old = """    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
"""
new = """    # gonderbi-web: Laravel'e kalan yollar; geri kalan her şey Next.js vitrini
    location ^~ /_next/      { include snippets/gonderbi-web-proxy.conf; }
    location = /api/suggest  { include snippets/gonderbi-web-proxy.conf; }
    location = /api/products { include snippets/gonderbi-web-proxy.conf; }
    location ~ ^/(admin|api|livewire|filament|css/filament|js/filament|fonts/filament|storage|vendor|up)(/|$) {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location / {
        include snippets/gonderbi-web-proxy.conf;
    }

    location @gonderbi_next {
        include snippets/gonderbi-web-proxy.conf;
    }
"""
if "gonderbi-web:" not in s:
    if old not in s:
        sys.exit("Beklenen 'location /' bloğu bulunamadı; site dosyası elle düzenlenmiş. Değişiklik yapılmadı.")
    s = s.replace(old, new)
# Next statikleri (CSS/JS) statik-dosya regex'ine düşmesin (eski kurulumlar)
if "location ^~ /_next/" not in s:
    s = s.replace("    location = /api/suggest ",
                  "    location ^~ /_next/      { include snippets/gonderbi-web-proxy.conf; }\n    location = /api/suggest ")
s = re.sub(r"\n[ \t]*location = /robots\.txt[^\n]*", "", s)
s = re.sub(r"try_files \$uri /index\.php\?\$query_string;[^\n]*",
           "try_files $uri @gonderbi_next;  # api/public'te yoksa vitrin", s)
if s == orig:
    sys.exit(3)
open(p, "w").write(s)
PY
rc=$?
set -e
if [[ $rc -eq 3 ]]; then
  rm -f "$SITE.bak-web.tmp"; log "nginx sitesi güncel"
elif [[ $rc -ne 0 ]]; then
  rm -f "$SITE.bak-web.tmp"; die "nginx sitesi güncellenemedi (dosya değişmedi)"
else
  mv "$SITE.bak-web.tmp" "$SITE.bak-web"
  log "nginx sitesi güncellendi (yedek: $SITE.bak-web)"
  if nginx -t; then
    systemctl reload nginx
  else
    cp -a "$SITE.bak-web" "$SITE"
    die "nginx -t başarısız — eski site dosyası geri kondu"
  fi
fi

log "Vitrin hazır: https://$DOMAIN  (panel: https://$DOMAIN/admin)"
echo "Sonraki güncellemeler: sudo bash $APP_DIR/deploy/deploy.sh"
