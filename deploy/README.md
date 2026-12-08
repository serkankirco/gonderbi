# Sunucu kurulumu

Hedef: Ubuntu 22.04 / 24.04 VPS (Contabo). Aynı sunucuda mevcut Gönderbi sitesi varsa ona dokunulmaz:
ayrı kullanıcı (`gonderbi`), ayrı PHP-FPM pool, ayrı nginx site dosyası, ayrı veritabanı. Firewall'a dokunulmaz.

## 0. Ön kontrol (sunucuda)

```bash
lsb_release -ds; php -v; nginx -v; psql --version; redis-cli ping
```

- Mevcut site **PHP 8.3** kullanıyorsa ve PPA eklemek istemiyorsan kurulumu `PHP_VERSION=8.3` ile çalıştır.
- Domain için DNS kaydını aç (Cloudflare'de A kaydı → sunucu IP).

## 1. Kodu sunucuya at

Bilgisayarından:

```bash
scp gonderbi-commerce.tar.gz root@SUNUCU_IP:/root/
```

Sunucuda:

```bash
mkdir -p /root/gonderbi-commerce && tar -xzf /root/gonderbi-commerce.tar.gz -C /root/gonderbi-commerce
```

(GitHub reposu açıldığında: `git clone ... /var/www/gonderbi-commerce` ve aşağıdaki komutu oradan çalıştır.)

## 2. Kurulum (tek komut)

```bash
cd /root/gonderbi-commerce
sudo bash deploy/provision.sh magaza.gonderbi.com
```

PHP 8.3 ile (PPA'sız):

```bash
sudo PHP_VERSION=8.3 bash deploy/provision.sh magaza.gonderbi.com
```

Script tekrar çalıştırılabilir; `.env` ve veritabanı şifresi korunur.

## 3. Panel kullanıcısı

```bash
sudo -u gonderbi php8.4 /var/www/gonderbi-commerce/api/artisan app:create-admin
```

(Prod'da sabit şifreli demo admin **oluşturulmaz**.)

## 4. SSL

`.env` içinde `SESSION_SECURE_COOKIE=true` — site HTTPS olmadan **giriş yapılamaz**. İki yol:

**A) Cloudflare proxy (önerilen):** DNS kaydı turuncu bulut. SSL/TLS modu **Full (strict)** için
Cloudflare → SSL/TLS → Origin Server → sertifika oluştur, sunucuya koy ve nginx'e 443 bloğu ekle.
Hızlı başlangıç için **Full** modu + certbot da olur:

**B) Let's Encrypt:**

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d magaza.gonderbi.com
```

## 5. Güncelleme

**Provision'ı tekrar çalıştırma** — nginx config'ini yeniden yazar, certbot'un SSL ayarı gider.

Tarball ile:

```bash
rm -rf /root/gonderbi-commerce && mkdir -p /root/gonderbi-commerce && tar -xzf /root/gonderbi-commerce.tar.gz -C /root/gonderbi-commerce
sudo bash /root/gonderbi-commerce/deploy/deploy.sh --from /root/gonderbi-commerce
```

Git reposu varsa:

```bash
sudo bash /var/www/gonderbi-commerce/deploy/deploy.sh
```

Deploy: bakım modu → composer → migrate → cache → PHP-FPM reload → Horizon restart.

## Kontrol listesi

```bash
curl -I https://magaza.gonderbi.com/up                     # 200
supervisorctl status gonderbi-horizon                       # RUNNING
tail -f /var/www/gonderbi-commerce/api/storage/logs/laravel-*.log
```

| Ne | Nerede |
|---|---|
| Uygulama | `/var/www/gonderbi-commerce/api` |
| Ortam / DB şifresi | `/var/www/gonderbi-commerce/api/.env` (600) |
| Nginx | `/etc/nginx/sites-available/gonderbi-commerce` |
| PHP-FPM pool | `/etc/php/8.x/fpm/pool.d/gonderbi.conf` |
| Horizon | `/etc/supervisor/conf.d/gonderbi-horizon.conf` |
| Scheduler | `/etc/cron.d/gonderbi-scheduler` |
| Panel | `https://magaza.gonderbi.com/admin` |
| Kuyruk paneli | `https://magaza.gonderbi.com/horizon` (yalnız admin) |

## Yedek (öneri)

```bash
# /etc/cron.d/gonderbi-backup — her gece 02:30
30 2 * * * postgres pg_dump -Fc gonderbi_commerce > /var/backups/gonderbi_commerce_$(date +\%F).dump && find /var/backups -name 'gonderbi_commerce_*.dump' -mtime +14 -delete
```
