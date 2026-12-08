# CLAUDE.md — Gönderbi E-Ticaret (gonderbi.com)

> Bu dosya projenin kök dizinine konur. Claude Code ve ekipteki herkes işe buradan başlar.
> Kaynak: Danışma Kurulu Raporu (23 Kasım 2026). Karar: **Revize et ve başla.**

---

## 1. Proje özeti

Gönderbi; elektronikten giyime geniş katalog taşıyabilen, **çok tedarikçili XML motoru** üzerine kurulu bir e-ticaret sitesidir.

- **Çekirdek varlık site değil, XML motorudur.** Tedarikçi feed'lerini toplar, normalize eder, eşleştirir, fiyatlar ve yayınlar.
- **Bir ürün, çok teklif:** Aynı barkod birden çok tedarikçiden gelebilir. Vitrin stokta olan en iyi teklifi gösterir.
- **Açılış:** Katalog teknik olarak her kategoriyi taşır, pazarlama 1-2 niş dikeyle başlar (Faz 0'da seçilecek).
- **Kanallar:** Kendi vitrin + (Faz 3) aynı motordan Trendyol / Hepsiburada / n11 çıkışı.
- **Model:** XML dropshipping (stoksuz) + seçili ürünlerde stoklu satış.

### Açık karar (Faz 0'da kapanmalı)

- [ ] Marka: Gönderbi mevcut usta/hizmet pazaryeri. E-ticaret aynı domainde mi (ör. `/magaza` veya alt alan adı), yoksa domain tamamen e-ticarete mi dönüyor?
- [ ] Açılış dikeyi (ör. elektronik aksesuar + ev/yaşam)
- [ ] Ödeme sağlayıcı: iyzico mu PayTR mi
- [ ] Kargo firması / kargo entegratörü
- [ ] E-fatura entegratörü

---

## 2. Teknoloji yığını

| Katman | Seçim | Not |
|---|---|---|
| Backend + API | Laravel 13, PHP 8.4 | Mevcut Gönderbi kod tabanıyla aynı sürüm |
| Admin panel | Filament | Ürün, tedarikçi, eşleştirme, sipariş ekranları |
| Vitrin | Next.js 16 (App Router, SSR) + Tailwind v4 | SEO için sunucu taraflı render |
| Veritabanı | PostgreSQL 16+ | Özellikler için JSONB |
| Kuyruk / cache | Redis + Laravel Horizon | XML işleri, görsel indirme, senkron |
| Arama | Meilisearch (Laravel Scout) | Facet filtre: marka, fiyat, beden, renk, özellik |
| Dosya | Cloudflare R2 (S3 uyumlu) | Ürün görselleri, XML arşivi |
| Auth (API) | Laravel Sanctum | Vitrin ↔ API |
| Deploy | Contabo VPS, Nginx, PM2 (Next), Supervisor (Horizon), Cloudflare | |

**Paketler (başlangıç):** `filament/filament`, `laravel/horizon`, `laravel/scout`, `meilisearch/meilisearch-php`, `spatie/laravel-medialibrary`, `spatie/laravel-permission`, `spatie/laravel-sitemap`, `spatie/laravel-activitylog`, `spatie/laravel-data`.

**Hazır paket mi?** Sıfırdan kendi alan modelimiz. Bagisto/Lunar şema fikirleri için referans. Faz 1'in ilk 2 gününde Bagisto ile "çok tedarikçili teklif" denemesi yapılabilir; temiz oturursa karar yeniden değerlendirilir.

---

## 3. Repo yapısı

```
gonderbi-commerce/
├── api/                      # Laravel 13
│   ├── app/
│   │   ├── Domain/
│   │   │   ├── Catalog/      # Product, Variant, Category, Attribute, Brand
│   │   │   ├── Supply/       # Supplier, SupplierFeed, SupplierOffer, mappings
│   │   │   ├── Import/       # XML motoru: adapters, parsers, pipeline, jobs
│   │   │   ├── Pricing/      # PriceRule, PriceCalculator
│   │   │   ├── Sales/        # Cart, Order, Payment, Shipment, Return
│   │   │   ├── Customer/     # Customer, Address
│   │   │   └── Channel/      # (Faz 3) pazaryeri çıkışları
│   │   ├── Filament/         # Admin kaynakları
│   │   └── Http/Api/V1/      # Vitrin API controller'ları
│   ├── database/migrations/
│   └── tests/
├── web/                      # Next.js 16 vitrin
│   ├── app/
│   ├── components/
│   └── lib/api/
└── docs/
    ├── CLAUDE.md
    └── adr/                  # Mimari karar kayıtları
```

---

## 4. Veri modeli (çekirdek)

```
brands                id, name, slug
categories            id, parent_id, name, slug, path, position, is_active
products              id, brand_id, category_id, title, slug, description,
                      gtin (barkod, nullable, index), model_code, attributes (jsonb),
                      status [draft|active|passive], seo_title, seo_description,
                      content_source [supplier|ai|manual], timestamps
product_variants      id, product_id, sku (bizim), gtin, options (jsonb: {beden, renk}),
                      price, compare_at_price, stock_cached, is_active
suppliers             id, name, contact, order_channel [email|panel|api],
                      payment_term_days, sla_hours, is_active
supplier_feeds        id, supplier_id, url, format [xml|json|csv|xlsx], encoding,
                      mapping (jsonb), full_sync_cron, stock_sync_cron,
                      last_run_at, last_success_at, is_active
supplier_offers       id, supplier_id, variant_id, supplier_sku, cost_price,
                      currency, vat_rate, stock, last_seen_at, is_active
                      UNIQUE(supplier_id, supplier_sku)
category_maps         id, supplier_id, source_path, category_id, confirmed_by, confirmed_at,
                      suggested_category_id, suggested_path, suggestion_confidence (AI önerisi)
attribute_maps        id, supplier_id, source_key, source_value, target_key, target_value
price_rules           id, scope [global|category|brand|supplier], scope_id,
                      margin_percent, min_margin_amount, rounding [x.90|x.99|none],
                      priority, is_active
import_runs           id, supplier_feed_id, type [full|stock], status,
                      started_at, finished_at, stats (jsonb: created, updated,
                      deactivated, errors, skipped), archive_path
import_errors         id, import_run_id, supplier_sku, code, message, payload (jsonb)
media                 (spatie medialibrary) + source_url, checksum (dedupe)
customers, addresses, carts, cart_items
orders                id, number, customer_id, status, totals..., payment_status
order_items           id, order_id, variant_id, supplier_offer_id (sipariş anındaki),
                      cost_price_snapshot, price, qty
supplier_orders       id, order_id, supplier_id, status [pending|sent|accepted|shipped|cancelled],
                      sent_at, tracking_no
payments, shipments, returns
```

**Kural:** Vitrin fiyatı ve stoğu `product_variants` üzerinde cache'lenir; kaynak her zaman `supplier_offers`'tır. Teklif değişince `RecalculateVariant` job'ı çalışır.

---

## 5. XML motoru (projenin kalbi)

### 5.1 Pipeline

```
Feed indir → Arşivle (R2) → Akışlı parse → Normalize → Doğrula
→ Eşleştir (ürün/varyant/kategori/özellik) → Teklif upsert
→ Fiyat hesapla → Görsel kuyruğu → Arama indexi → Rapor
```

1. **İndir:** HTTP ile çek, ETag/Last-Modified destekle, ham dosyayı `feeds/{supplier}/{date}/` altına arşivle.
2. **Parse:** `XMLReader` ile akışlı okuma. `SimpleXML` ile tüm dosyayı belleğe alma **yasak**. Ürünleri 500'lük chunk'lar halinde kuyruğa at.
3. **Normalize:** Her tedarikçi için bir adapter → ortak `NormalizedOfferData` DTO'su.
4. **Doğrula:** Zorunlu alanlar (supplier_sku, başlık, fiyat, stok). Hatalıları `import_errors`'a yaz, durma.
5. **Eşleştir:**
   - GTIN varsa → mevcut `product_variants.gtin` ile eşleştir.
   - Yoksa → `supplier_id + supplier_sku`.
   - Varyant gruplama: `model_code` + renk → ürün, beden → varyant.
   - Kategori: `category_maps`; eşleşme yoksa ürün `draft` kalır ve admin'de "eşleşme bekliyor" listesine düşer.
6. **Teklif upsert:** `supplier_offers` güncelle, `last_seen_at = now()`.
7. **Deaktivasyon:** Full sync sonunda bu run'da görülmeyen teklifler `is_active = false`.
8. **Fiyat:** `PriceCalculator` → varyant fiyatı.
9. **Görsel:** URL'yi indir, checksum ile dedupe, R2'ye yükle, WebP üret.
10. **Index:** Değişen ürünleri Meilisearch'e gönder.

### 5.2 Mapping örneği (`supplier_feeds.mapping`)

```json
{
  "item_path": "/Urunler/Urun",
  "fields": {
    "supplier_sku": "StokKodu",
    "gtin": "Barkod",
    "title": "UrunAdi",
    "description": "Aciklama",
    "brand": "Marka",
    "category_path": "Kategori",
    "cost_price": "AlisFiyati",
    "currency": "ParaBirimi",
    "vat_rate": "KDV",
    "stock": "Stok",
    "model_code": "ModelKodu",
    "images": "Resimler/Resim[]"
  },
  "variants": {
    "path": "Varyantlar/Varyant",
    "options": { "beden": "Beden", "renk": "Renk" },
    "sku": "VaryantKodu",
    "gtin": "VaryantBarkod",
    "stock": "VaryantStok"
  },
  "transforms": {
    "cost_price": ["decimal_tr"],
    "vat_included": true
  }
}
```

### 5.3 Senkron sıklığı

| İş | Sıklık | İçerik |
|---|---|---|
| Stok + fiyat senkronu | 30 dakika | Sadece stok ve fiyat alanları |
| Full senkron | Günde 1 (gece 03:00) | Tüm alanlar, yeni ürün, deaktivasyon |
| Görsel kuyruğu | Sürekli (Horizon) | Yeni/değişen görseller |

### 5.4 Güvenlik kuralları (zorunlu)

- **Kill switch:** Bir full run'da aktif teklif sayısı bir önceki run'a göre **%30'dan fazla düşerse** deaktivasyon uygulanmaz, run `needs_review` olur, admin'e bildirim gider.
- **Fiyat sıçraması:** Maliyet fiyatı bir run'da %50'den fazla değişirse teklif yayından alınır ve incelemeye düşer.
- **Minimum stok eşiği:** `stock < 2` olan teklif satışa kapalı (hayalet stok koruması). Eşik tedarikçi bazında ayarlanabilir.
- **Bayat veri:** `last_seen_at` 2 saatten eskiyse teklif satılamaz.
- **Hedef:** Stok yok kaynaklı iptal oranı < %3.

---

## 6. Fiyatlandırma

```
satış_fiyatı = yuvarla( maliyet_kdv_dahil × (1 + marj%) )
kargo_bizden = satış_fiyatı ≥ ücretsiz_kargo_eşiği     # altında kargoyu müşteri öder
net = satış_fiyatı − maliyet − tahmini_pos − (kargo_bizden ? tahmini_kargo : 0)
eğer net < min_margin_amount
    → önce kargosuz taban: (maliyet + min_margin) / (1 − pos_oranı), yuvarla
    → bu eşiği aşarsa veya marj fiyatının altına inerse: (maliyet + kargo + min_margin) / (1 − pos_oranı), yuvarla
```

- Kural önceliği: tedarikçi > marka > kategori > global (`priority` alanı).
- Başlangıç marjları (tahmin, Faz 0'da gerçek veriyle güncellenecek): elektronik %8-12, giyim %25-40, ev/yaşam %20-30.
- Minimum marj tabanı: 60 TL.
- Ücretsiz kargo eşiği: ~1.500 TL (config). Eşik altında kargo ücreti sepette müşteriye yansır (karar: 8 Ara 2026).
- Birden çok teklif varsa: stoklu + bayat olmayanlar arasında **satış fiyatı en düşük** olan seçilir; eşitlikte SLA'sı kısa tedarikçi.

---

## 7. Sipariş akışı

```
Sepet → Ödeme (3D) → Sipariş "paid"
→ Kalemler tedarikçiye göre bölünür → supplier_orders oluşur
→ Tedarikçiye iletim (e-posta + tedarikçi paneli; Faz 4'te API)
→ Tedarikçi kargo no girer → müşteriye SMS/e-posta
→ Teslim → 14 gün cayma süresi → hakediş
```

- Sipariş anında `supplier_offer_id` ve `cost_price_snapshot` saklanır.
- Tedarikçi SLA'yı (varsayılan 24 saat) aşarsa admin'e alarm.
- Ödeme sonrası stok yoksa: alternatif tedarikçi teklifi varsa otomatik yönlendir, yoksa iptal + iade + müşteriye bilgilendirme.

---

## 8. Entegrasyonlar

| Alan | MVP | Sonra |
|---|---|---|
| Ödeme | iyzico **veya** PayTR (3D Secure) | İkinci sağlayıcı, taksit |
| Kargo | 1 firma veya entegratör | Çoklu kargo |
| Fatura | e-Arşiv / e-Fatura entegratörü | — |
| Bildirim | E-posta, SMS | WhatsApp |
| Feed çıkışı | Google Merchant, sitemap | Akakçe, Cimri |
| Pazaryeri | — | Trendyol, Hepsiburada, n11 (Faz 3) |

---

## 9. Yasal zorunluluklar (MVP'de olacak)

- [ ] ETBİS kaydı
- [ ] Mesafeli Satış Sözleşmesi + Ön Bilgilendirme Formu (ödeme adımında onay)
- [ ] KVKK aydınlatma metni, açık rıza, çerez yönetimi
- [ ] İade ve cayma koşulları (14 gün)
- [ ] e-Arşiv fatura
- [ ] Ürün sayfasında: KDV dahil fiyat, satıcı bilgileri, garanti bilgisi (elektronik)

---

## 10. SEO ve içerik

- Tedarikçi metni **olduğu gibi yayınlanmaz.** AI ile başlık + açıklama yeniden yazılır (`content_source = ai`), admin onayı opsiyonel.
- URL: `/{kategori-slug}/{urun-slug}-p-{id}`
- Her ürün: Product + Offer + BreadcrumbList schema (JSON-LD).
- Stokta olmayan ürün sayfası 404 olmaz; "tükendi" + benzer ürünler, `availability: OutOfStock`.
- Facet URL'leri `noindex`, ana kategori sayfaları index.

---

## 11. Kodlama kuralları

- Kod, tablo ve değişken isimleri İngilizce; arayüz metinleri Türkçe (`lang/tr`).
- Domain klasörleri (Bölüm 3). Controller ince, iş mantığı Action/Service sınıflarında.
- DTO için `spatie/laravel-data`.
- Para: `decimal(12,2)`, hesaplamada float kullanılmaz (brick/money veya integer kuruş).
- Uzun süren her iş kuyrukta; HTTP isteği içinde XML işlenmez.
- Her XML adapter'ı için örnek feed fixture'ı + feature test (`tests/Fixtures/feeds/`).
- Migration geri alınabilir olmalı. Seed: demo kategori ağacı + 1 sahte tedarikçi feed'i.
- API versiyonlu: `/api/v1/...`.
- Commit mesajları: `feat(import): ...`, `fix(pricing): ...`.

---

## 12. MVP kapsamı

**Var:** XML motoru (3 tedarikçi), eşleştirme paneli, fiyat kuralları, vitrin (anasayfa, kategori, filtre, arama, ürün, sepet), üye + misafir ödeme, 1 ödeme sağlayıcı, 1 kargo, sipariş → tedarikçi iletimi, e-arşiv, yasal sayfalar, sitemap, Merchant feed, admin raporları (sipariş, iptal oranı, import sağlığı).

**Yok (bilinçli olarak):** çoklu satıcı paneli, mobil uygulama, sadakat puanı, gelişmiş kampanya motoru, çoklu dil/döviz, B2B fiyat listesi, pazaryeri çıkışı (Faz 3).

---

## 13. Yol haritası

| Faz | Süre | Tarih (tahmini) | Çıktı |
|---|---|---|---|
| 0 · Doğrulama | Hafta 1-2 | 30 Kas – 13 Ara 2026 | Marka kararı, dikey, 3 tedarikçi XML'i, başvurular |
| 1 · Çekirdek + XML motoru | Hafta 3-8 | 14 Ara 2026 – 24 Oca 2027 | Veri modeli, admin, motor, fiyat, görsel, AI metin |
| 2 · Vitrin + MVP lansmanı | Hafta 9-12 | 25 Oca – 21 Şub 2027 | Next.js vitrin, ödeme, kargo, fatura, 50 test siparişi |
| 3 · Kanal büyümesi | Ay 4-6 | Mart – Mayıs 2027 | Pazaryeri çıkışı, Akakçe/Cimri, SEO, 10 tedarikçi |
| 4 · Ölçek | Ay 7+ | Haziran 2027 → | Çoklu satıcı, mobil, SaaS değerlendirmesi |

**Kapılar:**
- Kapı 1 (Faz 0 sonu): 3 tedarikçi, en az 5.000 ürün, dikey seçildi → yoksa kod yazılmaz.
- Kapı 2 (Faz 2 sonu): stok kaynaklı iptal < %3, test siparişleri 48 saatte kargoda → yoksa reklama para harcanmaz.
- Kapı 3 (Faz 3 sonu): ayda 470+ sipariş (reklamsız başa baş).

---

## 14. Sprint backlog (Faz 0 – Faz 2)

### Faz 0 — Doğrulama (iş tarafı)
- [ ] Marka/domain kararı ve ADR-001
- [ ] 10 XML tedarikçisiyle görüşme; 3'ünden XML linki + sipariş, iade, ödeme vadesi şartları
- [ ] XML'leri Akakçe/Trendyol fiyatlarıyla karşılaştır, dikeyi seç
- [ ] ETBİS, sanal POS, kargo, e-fatura başvuruları

### Faz 1 — Sprint 1 (Hafta 3-4): İskelet
- [ ] Laravel 13 kurulum, PostgreSQL, Redis, Horizon, Sanctum
- [ ] Filament kurulum, roller (admin, operasyon, içerik)
- [ ] Migration'lar: catalog + supply + import tabloları
- [ ] Kategori ağacı + marka CRUD
- [ ] Docker compose (pgsql, redis, meilisearch, mailpit)

### Faz 1 — Sprint 2 (Hafta 5-6): XML motoru
- [ ] `FeedDownloader` (+ R2 arşiv)
- [ ] `StreamingXmlParser` (XMLReader, chunk → job)
- [ ] `MappingAdapter` (JSON mapping'den DTO)
- [ ] Eşleştirme: GTIN / supplier_sku / varyant gruplama
- [ ] `supplier_offers` upsert + deaktivasyon + kill switch
- [ ] `import_runs` raporu, admin'de import geçmişi ve hata listesi
- [ ] 3 tedarikçinin gerçek feed'i ile fixture testleri

### Faz 1 — Sprint 3 (Hafta 7-8): Eşleştirme, fiyat, içerik
- [x] Kategori eşleştirme ekranı (AI öneri + onay)
- [x] Özellik eşleştirme ekranı
- [x] `PriceCalculator` + `price_rules` admin
- [x] Görsel kuyruğu (indir, dedupe, WebP; R2 geçişi IMAGE_DISK ile)
- [ ] AI başlık/açıklama yeniden yazım job'ı
- [x] Meilisearch index + facet ayarları (kurulum: deploy/meilisearch.sh)
- [x] 30 dk stok senkronu scheduler (feed bazlı cron, import:schedule-due)

### Faz 2 — Sprint 4 (Hafta 9-10): Vitrin
- [ ] Next.js 16 kurulum, API client, layout, tema
- [ ] Anasayfa, kategori (filtre + sıralama), arama, ürün sayfası
- [ ] Sepet (misafir + üye), adres
- [ ] Schema.org, sitemap, robots, meta

### Faz 2 — Sprint 5 (Hafta 11-12): Ödeme ve operasyon
- [ ] Ödeme (3D) + sözleşme onayları
- [ ] Sipariş bölme → `supplier_orders` → tedarikçiye e-posta/panel
- [ ] Kargo entegrasyonu + takip bildirimi
- [ ] e-Arşiv fatura
- [ ] İade talebi akışı
- [ ] Google Merchant feed
- [ ] 50 test siparişi, iptal oranı ölçümü → Kapı 2

---

## 15. Komutlar

```bash
# API
cd api
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
php artisan horizon
php artisan schedule:work

# Import (manuel)
php artisan import:run {feed_id} --type=full
php artisan import:run {feed_id} --type=stock
php artisan import:dry-run {feed_id}     # yazmadan rapor

# Vitrin
cd web
npm install
npm run dev
```

---

## 16. Başarı metrikleri

| Metrik | Hedef |
|---|---|
| Stok kaynaklı iptal oranı | < %3 |
| Siparişin kargoya verilme süresi | < 48 saat |
| Import başarı oranı | > %98 run başarılı |
| Sipariş başına katkı payı | ≥ 60-70 TL |
| Aylık sipariş (Faz 3 sonu) | 470+ |
