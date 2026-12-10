# Vitrin (Sprint 4) — Tasarım

- Tarih: 2026-12-10
- Durum: Onay bekliyor

## Niyet

Gönderbi mağazasının müşteriye görünen yüzü. Ziyaretçi ürünü bulmalı, güvenmeli, sepete atmalı.
Kullanıcının tarifi: **"Trendyol tarzı ama daha sade, şık."** Renkler: **turuncu, beyaz, siyah.**
Tanıdık e-ticaret iskeleti (arama odaklı üst bar, solda filtre, ürün ızgarası), kalabalık değil.

## Hedefler

- Anasayfa, kategori (filtre + sıralama), arama, ürün sayfası — sunucu taraflı render, SEO hazır.
- Sepet (misafir; üyelik Faz B'de).
- Schema.org (Product, Offer, BreadcrumbList), sitemap, robots, meta.
- Mobilde birinci sınıf (trafiğin çoğu mobil olacak).

## Hedef dışı (bu sprint)

- Ödeme, sipariş, kargo, fatura (Sprint 5; sağlayıcı kararı bekliyor).
- Favoriler, yorumlar, kampanya motoru, kupon.
- Üye hesabı / giriş (Faz B, aynı sprintin ikinci yarısı).

## Anti-hedefler (çalışsa bile başarısızlık sayılır)

- Afiş yağmuru, yanıp sönen kampanya, geri sayım, pop-up. "Ucuz pazar" hissi.
- Satılamayan ürünü satılabilir göstermek (bayat/eşik altı stok, taslak ürün).
- Maliyet fiyatı, tedarikçi adı/kodu gibi iç verinin API'den sızması.
- Trendyol'un birebir kopyası (renk tonu, logo dili, yerleşim birebir değil).

## Yaklaşımlar

| | Yaklaşım | Artı | Eksi |
|---|---|---|---|
| **A (seçildi)** | Next.js SSR → Laravel `/api/v1` → Meilisearch/DB | İş kuralları tek yerde, iç veri sızmaz, SEO sağlam | Ara katman (+~50 ms, cache ile kapanır) |
| B | Tarayıcı Meilisearch'e direkt, geri kalanı Laravel | Anlık arama | Index dışa açık, fiyat/stok mantığı ikiye bölünür |
| C | Laravel Blade/Livewire vitrin | Node yok, kolay deploy | CLAUDE.md'deki Next.js kararıyla çelişir |

Kullanıcı tasarım/teknik kararı bana bıraktı; A ile ilerleniyor. B ileride yalnızca arama
önerisi (autocomplete) için eklenebilir.

## Kısıtlar

- Yığın sabit (CLAUDE.md §2): Next.js 16 App Router + Tailwind v4, Laravel 13 API, Sanctum, Meilisearch.
- Domain: `magaza.gonderbi.com` (admin zaten burada). Nginx: `/admin`, `/api`, `/livewire*`,
  `/filament`, `/css/filament`, `/js/filament`, `/fonts/filament`, `/storage` → Laravel; geri kalan her şey → Next (PM2, 127.0.0.1:3000).
  ADR-001 kesinleşince host değiştirmek yeter (kodda sabit domain yok; `NEXT_PUBLIC_SITE_URL`, `API_URL` env).
- Sunucu: `provision.sh` yeniden çalıştırılmaz (certbot'u ezer). Node/PM2 kurulumu ayrı `deploy/web.sh`.
- Görseller R2'de (`img.gonderbi.com`), zaten WebP ve boyutlu (main 1200, thumb 400) → `next/image` `unoptimized`; sunucu CPU'su harcanmaz.
- Para: API fiyatları string decimal döner (`"1249.90"`), vitrin yalnızca biçimler (`1.249,90 TL`).

## API (`/api/v1`, Laravel, salt okunur + sepet)

Yalnızca `status = active` ürünler. Satılabilirlik = en az bir aktif varyant, `stock_cached > 0`.
Yanıtlarda tedarikçi, maliyet, `content_source`, iç id'ler (offer) yok.

- `GET /home` → `{ categories: [kök kategoriler + görsel], sections: [{key:'new', title:'Yeni gelenler', products:[...12]}, {key:'deals', title:'İndirimdekiler', ...}] }`
- `GET /categories` → aktif ağaç `{id, name, slug, url, children}`; ürünü olmayan dallar gizli.
- `GET /products?q=&category=&brand[]=&color[]=&size[]=&price_min=&price_max=&in_stock=1&sort=relevance|price_asc|price_desc|newest&page=&per_page=24`
  → Meilisearch. `{ data:[ProductCard], facets:{brands:[{id,name,count}], colors, sizes, price:{min,max}}, meta:{total,page,last_page} }`.
  Kategori filtresi alt kategorileri kapsar (`category_ids`).
- `GET /products/{id}` → ProductDetail: `title, slug, url, brand, breadcrumb[], description(html), images[{main,thumb}], attributes{}, options{renk:[...], beden:[...]}, variants[{id, sku, options, price, compare_at_price, in_stock, low_stock(≤3)}], price_min, in_stock, shipping:{free:bool, threshold}, dispatch_days, seo{title, description}, related[ProductCard ×8]`.
  Taslak/pasif/yok → 404. Tükendi → 200 + `in_stock:false` (sayfa kalır, "Tükendi" + benzerler).
  Slug yanlışsa vitrin doğru URL'ye 301.
- `GET /search/suggest?q=` → `{ products:[5 kart], categories:[3] }` (üst bar açılır listesi).
- `GET /sitemap/products?page=` ve `/sitemap/categories` → Next sitemap için id/slug/updated_at.
- Sepet (misafir, token): `POST /cart` → `{token}`; `GET /cart/{token}`; `POST /cart/{token}/items {variant_id, qty}`; `PATCH|DELETE /cart/{token}/items/{id}`.
  Sepet yanıtı fiyatı **her okumada yeniden hesaplar** (varyant fiyatı + stok); stok düştüyse kalem işaretlenir.
  Özet: `subtotal, shipping_fee (eşik altı: config pricing.customer_shipping_fee), total, free_shipping_remaining`.
  Tablolar: `carts(id, token uuid unique, customer_id null, expires_at)`, `cart_items(cart_id, variant_id, qty)`.

ProductCard: `{id, title, brand, url, image(thumb), price_min, compare_at_price, in_stock, low_stock, free_shipping, colors_count}`.

Cache: `Cache-Control: public, s-maxage=60` (listeler 30). Next tarafında `fetch(..., { next: { revalidate: 60 } })`.

## URL'ler

- Ürün: `/{kategori-slug}/{urun-slug}-p-{id}` (CLAUDE.md §10)
- Kategori: `/{kategori-slug}-c-{id}` (slug yalnız ebeveyn içinde tekil, id şart)
- Arama: `/ara?q=…`; marka: `/marka/{slug}` (Faz B)
- Sepet: `/sepet`
- Filtreli URL'ler (`?brand=…`) `noindex,follow`; sayfalama `?page=2` index, canonical kendi sayfası.

## Görsel dil

Ton: temiz, güven veren, hızlı. Trendyol iskeleti, butik nefes.

- **Renk:** Turuncu `#FF6B00` (vurgu: ana buton, fiyat değil — fiyat siyah), hover `#E55F00`, açık turuncu zemin `#FFF3EA`.
  Siyah `#111111` (metin, logo, ikincil buton), gri skala `#F6F6F6` sayfa zemini / `#E8E8E8` çizgi / `#6B6B6B` ikincil metin. Beyaz kartlar.
  Kırmızı yalnızca indirim yüzdesi ve hata; yeşil yalnızca "Kargo bedava".
- **Tipografi:** Inter (next/font, latin-ext — Türkçe karakter). Başlık 600, gövde 400, fiyat 700 tabular.
- **Biçim:** köşe 12px (kart), 10px (buton/input), gölge yok — 1px çizgi; hover'da hafif gölge + görsel %3 büyür.
- **Logo:** "gönderbi" küçük harf, siyah, ö'nün noktaları turuncu. (Gerçek logo gelince değişir.)
- **İkon:** Lucide, 1.5 çizgi.

### Ekranlar

**Üst bar (her sayfa):** solda logo, ortada geniş arama (turuncu odak halkası, yazdıkça öneri), sağda Hesabım · Sepet (adet rozeti turuncu).
Altında tek satır kategori menüsü (kök kategoriler, hover'da mega menü: 2. ve 3. seviye sütunlar).
En üstte ince siyah şerit: "1.500 TL üzeri kargo bedava · 14 gün iade · Güvenli ödeme".

**Anasayfa:** tek sade hero (siyah zemin, turuncu vurgu, tek mesaj + "Alışverişe başla"), kategori kutucukları (yuvarlak görsel + ad, yatay kaydırma),
"Yeni gelenler" ve "İndirimdekiler" ürün rafları (yatay, okla kaydırma), altta güven şeridi (kargo / iade / ödeme ikonları). Rafların verisi yoksa raf gizlenir.

**Kategori / arama:** breadcrumb, başlık + ürün sayısı, sağda sıralama. Solda filtreler (alt kategori, marka (aranabilir), fiyat aralığı, renk, beden, "Sadece stoktakiler"),
üstte seçili filtre çipleri + "Temizle". Izgara: masaüstü 4, tablet 3, mobil 2 sütun. Sayfalama: "Daha fazla göster" (altında `?page=` linkleri, SEO için).
Mobil: "Filtrele" / "Sırala" yapışkan iki buton → alt sayfa (bottom sheet).

**Ürün kartı:** kare beyaz görsel (contain), sol üstte en fazla bir rozet ("%20" kırmızı ya da "Son 3 ürün"), marka kalın + başlık 2 satır,
fiyat (indirimde üstü çizili eski fiyat), altta yeşil "Kargo bedava" (eşik üstüyse). Tükendiyse görsel soluk + "Tükendi".

**Ürün sayfası:** breadcrumb; solda galeri (büyük görsel + küçük resim şeridi, mobilde kaydırmalı), sağda marka, başlık, fiyat bloğu,
renk çipleri, beden butonları (stoksuz beden üstü çizili, seçilemez), adet, büyük turuncu "Sepete ekle", altında teslimat kutusu
("Tahmini kargoya teslim: X iş günü", kargo bedava/ücreti), güven maddeleri. Altında sekmeler: Açıklama · Özellikler · İade koşulları. En altta "Benzer ürünler" rafı.
Mobil: "Sepete ekle" yapışkan alt bar. JSON-LD Product/Offer/BreadcrumbList.

**Sepet:** kalemler (görsel, başlık, seçenekler, adet +/−, sil), sağda özet kutusu (ara toplam, kargo, toplam, "X TL daha ekle, kargo bedava" ilerleme çubuğu),
"Siparişi tamamla" butonu → ödeme sağlayıcı gelene kadar "Yakında" bilgisi.

**Boş/hata durumları:** sonuç yok (öneri + popüler kategoriler), 404 (arama kutusu + kategoriler), API düşerse sade hata sayfası.

## Proje yapısı

```
web/
  app/(shop)/page.tsx                       anasayfa
  app/(shop)/[catSlug]/page.tsx             kategori ( -c-{id} ayrıştırma)
  app/(shop)/[catSlug]/[productSlug]/page.tsx  ürün ( -p-{id})
  app/(shop)/ara/page.tsx, sepet/page.tsx
  app/sitemap.ts, robots.ts, not-found.tsx
  components/  (Header, CategoryMenu, ProductCard, ProductRail, Filters, Gallery, VariantPicker, CartSummary …)
  lib/api/     (tipli fetch istemcisi, tipler), lib/format.ts (TL biçimi)
```

Sepet token'ı httpOnly olmayan cookie'de (`gb_cart`), sepet işlemleri Server Actions üzerinden API'ye.

## Test

- Laravel: her `/api/v1` ucu için feature test (yalnız aktif ürün, iç alan sızmıyor, filtre/facet, sepet fiyat yeniden hesaplama, kargo eşiği).
- Next: `tsc --noEmit`, `next build`, Playwright duman testi (anasayfa → kategori → ürün → sepete ekle) yerel API'ye karşı.

## Deploy

- `deploy/web.sh` (bir kez, root): Node 22 + PM2 kur, PM2 servis kaydı, nginx'e Next yönlendirmesi ekle (mevcut SSL bloğuna dokunmadan, yedekleyerek).
- `deploy.sh`: `web/` varsa `npm ci && npm run build && pm2 reload gonderbi-web`.

## Faz sırası

1. **Faz A:** API (home, categories, products, product, suggest, sitemap) + Next iskelet + anasayfa/kategori/arama/ürün + SEO.
2. **Faz B:** sepet (API + sayfa), sonra üyelik (Sanctum) — ayrı plan.

## Builder'a kalanlar (benim kararım olarak işaretli)

- Müşteriden alınan kargo ücreti: `pricing.customer_shipping_fee` config, varsayılan 89,90 TL (gerçek kargo anlaşmasıyla güncellenecek).
- `dispatch_days`: varyantın seçili teklifinin tedarikçi `sla_hours`'undan, iş günü olarak yukarı yuvarlanır; yoksa 2.
- "İndirimdekiler" rafı: `compare_at_price > price` olan ürünler; şu an böyle ürün yoksa raf gizlenir.
- Kategori görseli: kategoride görsel alanı yok → kategorideki stoklu ilk ürünün kapağı.
- Renk çipi rengi: renk adından basit sözlük (Siyah, Beyaz, Kırmızı…); tanınmazsa yazılı çip.
