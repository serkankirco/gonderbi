# gonderbi-commerce

Çok tedarikçili XML motoru üzerine kurulu e-ticaret. Proje rehberi: [CLAUDE.md](CLAUDE.md).

## Hızlı başlangıç

```bash
docker compose up -d          # pgsql, redis, meilisearch, mailpit
cd api
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed    # admin@gonderbi.test / password
php artisan serve             # http://localhost:8000/admin
php artisan test
```

Test veritabanı: `gonderbi_test` (phpunit.xml).
