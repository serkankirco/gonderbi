# Vitrin Faz A Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ziyaretçinin ürünü bulup inceleyebildiği SSR vitrin: Laravel `/api/v1` katalog uçları + Next.js anasayfa, kategori, arama, ürün sayfası, SEO.

**Architecture:** Next.js 16 (App Router, Server Components) yalnızca Laravel `/api/v1`'i çağırır. Laravel liste/aramayı `ProductSearch` arayüzü üzerinden yapar: üretimde Meilisearch, test/geliştirmede veritabanı. Ürün detayı doğrudan DB'den.

**Tech Stack:** Laravel 13, Scout + meilisearch-php, PHPUnit; Next.js 16, React 19, TypeScript, Tailwind v4, lucide-react, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-10-vitrin-design.md` (görsel referans: `docs/superpowers/specs/vitrin-mockup.html`)

## Global Constraints

- Yalnız `status = active` ürün API'de görünür; taslak/pasif → 404.
- API yanıtında asla: `cost_price`, tedarikçi adı/id, `supplier_sku`, `content_source`, `rewrite*`, offer id.
- Para string decimal (`"1249.90"`); vitrin `1.249,90 TL` biçimler (`Intl.NumberFormat('tr-TR', {minimumFractionDigits:2})` + `' TL'`).
- `in_stock` = aktif varyant ve `stock_cached > 0`; `low_stock` = toplam aktif stok 1..3.
- `free_shipping` = `price_min >= config('pricing.free_shipping_threshold')` (1500.00).
- URL: ürün `/{kategori-slug}/{urun-slug}-p-{id}`, kategori `/{kategori-slug}-c-{id}`, arama `/ara?q=`.
- Renk tokenları: `--orange #FF6B00`, `--orange-h #E55F00`, `--orange-soft #FFF3EA`, `--ink #111111`, `--muted #6B6B6B`, `--line #E8E8E8`, `--bg #F6F6F6`, `--green #0A8A3E`, `--red #D92D20`. Font Inter (latin-ext). Kart köşe 12px, buton/input 10px, gölge yok (hover hariç).
- Arayüz metni Türkçe, kod İngilizce. Favoriler yok (hedef dışı).
- Env: `API_URL` (sunucu tarafı, ör. `http://127.0.0.1/api/v1`), `NEXT_PUBLIC_SITE_URL`. Kodda sabit domain yok.
- Görseller `next/image` `unoptimized` (R2'de hazır WebP).
- API cache başlığı: liste/arama `public, s-maxage=30`, detay/home/categories `public, s-maxage=60`. Next fetch `revalidate: 60`.

## Review Focus

1. Ürünün kategorisi silinmiş/null → URL `/urun/{slug}-p-{id}`; sayfa açılmalı, breadcrumb sadece "Anasayfa".
2. Görseli olmayan ürün → kartta ve galeride nötr yer tutucu, kırık `<img>` yok.
3. Tüm varyantları stoksuz ürün → sayfa 200, "Tükendi", Sepete ekle pasif, JSON-LD `OutOfStock`.
4. Arama `q` içinde Meili filtre sözdizimi (`"`, `AND`, `=`) ya da filtre parametresi dizi yerine string/çöp (`brand[]=abc`) → 422 değil, yok sayılır; filtre enjeksiyonu yok.
5. Yanlış slug'lı ürün/kategori URL'si (`/eski-ad-p-12`) → doğru URL'ye 301; id'si olmayan yol → 404.

Her maddenin testi ilgili görevde (Task 1: 4; Task 2: 1, 2, 3; Task 6/7: 5).

---

### Task 1: Ürün arama API'si (`GET /api/v1/products`)

**Files:**
- Create: `api/routes/api_v1.php` (route group `prefix('v1')`, `bootstrap/app.php`'deki api route dosyasından `require`)
- Create: `api/app/Http/Api/V1/ProductController.php`
- Create: `api/app/Http/Api/V1/Resources/ProductCardResource.php`
- Create: `api/app/Domain/Catalog/Search/ProductSearch.php` (interface), `SearchQuery.php` (DTO), `SearchResult.php`, `DatabaseProductSearch.php`, `MeiliProductSearch.php`
- Modify: `api/app/Domain/Catalog/Models/Product.php` (`toSearchableArray`), `api/config/scout.php` (index ayarları), `api/app/Providers/AppServiceProvider.php` (binding)
- Test: `api/tests/Feature/Api/ProductSearchApiTest.php`, `api/tests/Unit/Search/MeiliFilterTest.php`

**Interfaces:**
- Produces:
  - `SearchQuery::fromRequest(Request $r): SearchQuery` — alanlar `?string $q, ?int $categoryId, list<int> $brandIds, list<string> $colors, list<string> $sizes, ?string $priceMin, ?string $priceMax, bool $inStock, string $sort ('relevance'|'price_asc'|'price_desc'|'newest'), int $page, int $perPage (1..48, varsayılan 24)`. Geçersiz değerler sessizce düşer.
  - `ProductSearch::search(SearchQuery $q): SearchResult`
  - `SearchResult { Collection<Product> $products; array $facets ['brands'=>[['id','name','count']], 'colors'=>[['value','count']], 'sizes'=>[...], 'price'=>['min','max']]; int $total; int $page; int $lastPage }`
  - `MeiliProductSearch::filter(SearchQuery $q): array` (static, Meili filtre dizisi; değerler `json_encode` ile tırnaklanır)
  - `ProductCardResource` alanları: `id, title, brand, url, image, price_min, compare_at_price, in_stock, low_stock, free_shipping, colors_count`
  - Search dokümanına eklenen alanlar: `compare_at_price` (aktif varyantlarda price_min'e ait, yoksa null), `low_stock` (bool), `has_discount` (bool). `filterableAttributes`'a `has_discount` eklenir.

- [ ] **Step 1: Failing feature test'leri yaz** (`ProductSearchApiTest`, `SCOUT_DRIVER=collection` → `DatabaseProductSearch` bağlı)
  - `test_lists_only_active_products` — 1 active + 1 draft + 1 passive → `data` uzunluğu 1.
  - `test_card_has_no_internal_fields` — JSON string'inde `cost_price`, `supplier`, `content_source` geçmez; `price_min === "1249.90"`.
  - `test_category_filter_includes_descendants` — `?category={root}` alt kategorideki ürünü döner.
  - `test_brand_price_stock_filters_and_sort` — `brand[]`, `price_min/max`, `in_stock=1`, `sort=price_asc` sonucu sıralı.
  - `test_facets_and_meta` — `facets.brands[0] == ['id'=>..,'name'=>..,'count'=>2]`, `meta.total`, `meta.last_page`.
  - `test_garbage_params_are_ignored` — `?brand[]=abc&price_min=x&sort=drop&per_page=999` → 200, `meta.per_page == 48`.
  - `test_free_shipping_and_low_stock_flags` — price 1500.00 → `free_shipping true`; toplam stok 2 → `low_stock true`.
- [ ] **Step 2: Unit test** `MeiliFilterTest::test_values_are_quoted` — `q` yok, `colors=['Siyah" OR status = "draft']` → filtre elemanı `'colors IN ["Siyah\" OR status = \"draft"]'`; her zaman `'status = "active"'` içerir.
- [ ] **Step 3: Çalıştır, fail gör** — `php artisan test tests/Feature/Api/ProductSearchApiTest.php tests/Unit/Search` → route/sınıf yok.
- [ ] **Step 4: Uygula.** `DatabaseProductSearch`: Eloquent, `variants` alt sorgusuyla price_min; `q` için `title ilike`. Facet'ler aynı filtrelerle (kendi boyutu hariç değil, basit) DB'den gruplanır. `MeiliProductSearch`: `Product::search($q)->options(...)` yerine Meilisearch client `index('products')->search($q, ['filter'=>..., 'facets'=>['brand_id','brand','colors','sizes'], 'sort'=>..., 'page'=>, 'hitsPerPage'=>])`; hit id'leriyle `Product::whereIn(...)->with(brand, variants, productImages)` yükle, sırayı koru; `facetStats.price_min` → price facet. Binding: `config('scout.driver') === 'meilisearch'` ise Meili, değilse DB.
- [ ] **Step 5: Testler geçsin** — aynı komut → PASS. `php artisan test` tamamı yeşil.
- [ ] **Step 6: Commit** — `feat(api): v1 ürün arama ve filtre ucu`

### Task 2: Ürün detayı (`GET /api/v1/products/{id}`)

**Files:**
- Create: `api/app/Http/Api/V1/Resources/ProductDetailResource.php`
- Modify: `api/app/Http/Api/V1/ProductController.php` (`show`), `api/routes/api_v1.php`
- Test: `api/tests/Feature/Api/ProductDetailApiTest.php`

**Interfaces:**
- Consumes: `ProductCardResource` (related), `Product::urlPath()`, `Product::coverUrl()`, `ProductImage::url('main'|'thumb')`.
- Produces: JSON `data`: `id, title, slug, url, brand{ id,name } | null, breadcrumb[{name, url}]` (kökten yaprağa, kategori URL'si `/{slug}-c-{id}`), `description` (html), `images[{main, thumb}]` (yalnız `status=done`), `attributes{}`, `options{ renk: string[], beden: string[] }` (aktif varyantlardan), `variants[{id, sku, options, price, compare_at_price, in_stock, low_stock}]` (yalnız aktif), `price_min, compare_at_price, in_stock, shipping{free:bool, threshold:"1500.00"}, dispatch_days:int, seo{title, description}, related: ProductCard[]` (aynı kategori, aktif, stoklu, en fazla 8, kendisi hariç).
  - `dispatch_days` = varyantların aktif tekliflerinin tedarikçi `sla_hours` minimumu → `ceil(h/24)`, yoksa 2.
  - `seo.title` = `seo_title ?? title`; `seo.description` = `seo_description ?? strip_tags(description)` ilk 160 karakter.

- [ ] **Step 1: Failing test'ler**
  - `test_draft_and_missing_return_404` — taslak id → 404, olmayan id → 404.
  - `test_detail_shape_and_no_internal_fields` — `breadcrumb` 2 eleman, `variants[0].price === "1249.90"`, JSON'da `supplier_sku`/`cost_price` yok.
  - `test_out_of_stock_product_is_200` — tüm varyant stok 0 → 200, `in_stock false`.
  - `test_product_without_category_or_images` — `category_id null` → `url` `/urun/...`, `breadcrumb []`, `images []`.
  - `test_dispatch_days_from_supplier_sla` — sla_hours 30 → 2; 24 → 1.
  - `test_related_excludes_self_and_inactive`.
- [ ] **Step 2: Fail gör** — `php artisan test tests/Feature/Api/ProductDetailApiTest.php`.
- [ ] **Step 3: Uygula** — `show(int $id)`: `Product::where('status', active)->with(...)->findOrFail($id)`.
- [ ] **Step 4: PASS** + tüm suite.
- [ ] **Step 5: Commit** — `feat(api): v1 ürün detay ucu`

### Task 3: Kategori, anasayfa, öneri, sitemap uçları

**Files:**
- Create: `api/app/Http/Api/V1/CategoryController.php`, `HomeController.php`, `SuggestController.php`, `SitemapController.php`
- Modify: `api/routes/api_v1.php`, `api/config/pricing.php` (`customer_shipping_fee` env `PRICING_CUSTOMER_SHIPPING`, varsayılan `'89.90'` — Faz B kullanacak, şimdi eklenir)
- Test: `api/tests/Feature/Api/CatalogEndpointsTest.php`

**Interfaces:**
- Produces:
  - `GET /categories` → `data: [{id, name, slug, url, image|null, children:[...]}]` — yalnız `is_active` ve altında aktif ürün olan dallar. `image` = dalın stoklu ilk ürününün `coverUrl()`.
  - `GET /categories/{id}` → `{id, name, slug, url, breadcrumb[], children[]}`; pasif/yok → 404.
  - `GET /home` → `{categories: (kök kategoriler, /categories ile aynı şekil, children olmadan), sections:[{key:'new', title:'Yeni gelenler', products: Card[12]}, {key:'deals', title:'İndirimdekiler', products: Card[12]}]}` — boş bölüm listeden çıkarılır. 'new' = stoklu, `created_at desc`; 'deals' = `compare_at_price > price` olan aktif varyantı olan.
  - `GET /search/suggest?q=` (q < 2 karakter → boş) → `{products: Card[≤5], categories:[{name, url}≤3]}`; `ProductSearch` kullanır.
  - `GET /sitemap/products?page=` → `{data:[{url, updated_at}], meta:{last_page}}` (5000/sayfa); `GET /sitemap/categories` → `{data:[{url}]}`.

- [ ] **Step 1: Failing test'ler** — `test_category_tree_hides_empty_branches`, `test_category_show_404_for_inactive`, `test_home_sections_skip_empty_deals`, `test_suggest_min_length_and_shape`, `test_sitemap_lists_only_active`.
- [ ] **Step 2: Fail gör.**
- [ ] **Step 3: Uygula** (ağaç: tek sorguda aktif kategoriler + aktif ürünlü `category_id` kümesi, `path` üzerinden ata dalları işaretle).
- [ ] **Step 4: PASS** + tüm suite + `vendor/bin/pint --dirty`.
- [ ] **Step 5: Commit** — `feat(api): v1 kategori, anasayfa, öneri ve sitemap uçları`

### Task 4: Next.js iskeleti, tema, API istemcisi, üst bar/alt bilgi

**Files:**
- Create: `web/` (`create-next-app@16 --ts --tailwind --app --eslint --no-src-dir --import-alias "@/*"`), `web/.env.example` (`API_URL=http://127.0.0.1:8000/api/v1`, `NEXT_PUBLIC_SITE_URL=http://localhost:3000`)
- Create: `web/app/globals.css` (Global Constraints'teki tokenlar `@theme` içinde: `--color-orange`, `--color-ink` …), `web/app/layout.tsx` (Inter latin-ext, `<html lang="tr">`, TopStrip+Header+Footer)
- Create: `web/lib/api/client.ts`, `web/lib/api/types.ts`, `web/lib/format.ts`, `web/lib/urls.ts`
- Create: `web/components/layout/{TopStrip,Header,SearchBox,CategoryNav,Footer,Logo}.tsx`

**Interfaces:**
- Produces:
  - `apiGet<T>(path: string, init?: {revalidate?: number; searchParams?: URLSearchParams}): Promise<T>` — 404'te `ApiNotFound` fırlatır, diğer hatalarda `ApiError`.
  - Tipler (`types.ts`): `ProductCard`, `ProductDetail`, `CategoryNode`, `SearchResponse {data: ProductCard[]; facets: Facets; meta: {total; page; last_page; per_page}}`, `HomeResponse`, `SuggestResponse` — Task 1–3 JSON'u birebir.
  - `formatTL(v: string | number): string` → `"1.249,90 TL"`.
  - `parseIdFromSlug(seg: string, kind: 'p' | 'c'): number | null` — `"kulaklik-c-12"` → 12, eşleşmezse null.
  - `categoryUrl(c: {slug: string; id: number}): string` → `/${slug}-c-${id}`.
  - `<SearchBox>` client: debounce 200 ms `/search/suggest` çağrısı Next route handler `web/app/api/suggest/route.ts` üzerinden (API_URL tarayıcıya açılmaz); Enter → `/ara?q=`.
- [ ] **Step 1: Unit test** (`web/lib/__tests__/format.test.ts`, `node:test` + `tsx`): `formatTL("1249.9") === "1.249,90 TL"`, `parseIdFromSlug("kulaklik-c-12","c") === 12`, `parseIdFromSlug("kulaklik","c") === null`, `parseIdFromSlug("a-p-7","c") === null`.
- [ ] **Step 2: Fail gör** — `npm test`.
- [ ] **Step 3: Uygula** — header mockup'taki gibi: masaüstü tek satır (logo · arama · Hesabım · Sepetim rozet 0), mobilde arama ikinci satır. CategoryNav kök kategoriler `/categories`'ten (revalidate 300). Logo: "g**ö**nderbi" ö noktaları turuncu (span + CSS).
- [ ] **Step 4: Doğrula** — `npm test` PASS; `npx tsc --noEmit` temiz; `npm run build` başarılı (API kapalıyken layout hata vermemeli: kategori nav boş liste ile render).
- [ ] **Step 5: Commit** — `feat(web): Next.js iskeleti, tema ve üst bar`

### Task 5: Anasayfa ve ürün kartı

**Files:**
- Create: `web/app/page.tsx`, `web/components/product/{ProductCard,ProductRail,PriceTag,ProductImage}.tsx`, `web/components/home/{Hero,CategoryTiles,TrustBar}.tsx`

**Interfaces:**
- Consumes: `HomeResponse`, `formatTL`, `categoryUrl`.
- Produces: `<ProductCard p={ProductCard} />`, `<ProductRail title href? products />`, `<ProductImage src alt size>` (src null → gri kutu + lucide `Package` ikonu), `<PriceTag price compareAt size='sm'|'lg' />` (indirimde üstü çizili + `%n` rozeti).
- [ ] **Step 1: Uygula** — kart: kare görsel `object-contain`, tek rozet önceliği: indirim `%n` > "Son 3 ürün"; `in_stock false` → görsel %45 opak + "Tükendi"; `free_shipping` → yeşil "Kargo bedava" (yoksa yükseklik korunur). Raf: masaüstü 5, mobil yatay kaydırma (snap). Hero/TrustBar metinleri mockup'tan birebir.
- [ ] **Step 2: Doğrula** — yerel API ayakta (`php artisan serve`), seed'li en az 3 aktif ürün; `npm run dev`, Playwright ile `/` ekran görüntüsü 1366 ve 390 genişlikte; mockup'la görsel karşılaştır (renk, köşe, boşluk). Boş `sections` → raf render edilmez.
- [ ] **Step 3: Commit** — `feat(web): anasayfa ve ürün kartı`

### Task 6: Kategori ve arama sayfaları

**Files:**
- Create: `web/app/[catSlug]/page.tsx`, `web/app/ara/page.tsx`, `web/components/listing/{ListingView,Filters,FilterSheet,ActiveChips,SortSelect,LoadMore,Breadcrumb}.tsx`, `web/lib/listing.ts`

**Interfaces:**
- Consumes: `SearchResponse`, `parseIdFromSlug`, `/categories/{id}`.
- Produces: `listingParams(sp: Record<string,string|string[]>): URLSearchParams` (yalnız bilinen anahtarlar: `q, brand, color, size, price_min, price_max, in_stock, sort, page`; dizi anahtarları `brand[]` vb. olarak API'ye), `isFiltered(sp): boolean`.
- [ ] **Step 1: Unit test** `listing.test.ts`: `listingParams({brand:['3','x'], foo:'1', page:'2'})` → `brand[]=3&brand[]=x&page=2`, `foo` yok; `isFiltered({page:'2'}) === false`, `isFiltered({brand:'3'}) === true`.
- [ ] **Step 2: Uygula** — `[catSlug]`: `parseIdFromSlug(...,'c')` null → `notFound()`; kategori slug'ı uyuşmazsa `permanentRedirect(categoryUrl(cat) + query)`. Filtre değişimi URL query'yi günceller (`router.replace`, scroll korunur). "Daha fazla göster" `?page=n+1` linki (JS ile ekleme, JS'siz normal link). `generateMetadata`: filtreli → `robots: {index:false, follow:true}`; canonical = kategori URL'si (+ `?page=n` varsa). Arama `/ara` her zaman `noindex`. Sonuç yok → "Sonuç bulunamadı" + kök kategori kutucukları.
- [ ] **Step 3: Doğrula** — `npm test`, `tsc`, Playwright: `/elektronik-c-1` render, marka işaretlenince URL'ye `brand=` eklenir ve sonuç sayısı değişir; `/yanlis-ad-c-1` → 308/301 doğru slug'a; `/kulaklik` (id yok) → 404; mobil 390px'te filtre paneli gizli, "Filtrele" butonu sheet açar.
- [ ] **Step 4: Commit** — `feat(web): kategori ve arama sayfaları`

### Task 7: Ürün sayfası

**Files:**
- Create: `web/app/[catSlug]/[productSlug]/page.tsx`, `web/components/pdp/{Gallery,VariantPicker,BuyBox,DeliveryInfo,ProductTabs,JsonLd}.tsx`, `web/lib/variants.ts`

**Interfaces:**
- Consumes: `ProductDetail`, `ProductRail`, `PriceTag`, `ProductImage`.
- Produces: `pickVariant(variants, selected: Record<string,string>): Variant | null`, `isOptionAvailable(variants, selected, key, value): boolean` (o seçenekle eşleşen stoklu varyant var mı).
- [ ] **Step 1: Unit test** `variants.test.ts`: 2 renk × 2 beden, (Siyah, L) stoksuz → `isOptionAvailable(v, {renk:'Siyah'}, 'beden', 'L') === false`; `pickVariant(v, {renk:'Beyaz', beden:'M'}).id` doğru; seçeneksiz tek varyant → `pickVariant(v, {})` o varyant.
- [ ] **Step 2: Uygula** — `parseIdFromSlug(productSlug,'p')` null → 404; API 404 → `notFound()`; `data.url !== pathname` → `permanentRedirect(data.url)`. Varsayılan seçim: ilk stoklu varyant. Stoksuz seçenek üstü çizili, tıklanamaz. "Sepete ekle" Faz B'ye kadar `disabled` değil; tıklayınca "Sepet yakında" toast (Faz B bağlar) — tükendi ise disabled + "Tükendi". Teslimat kutusu: `Tahmini kargoya teslim: {dispatch_days} iş günü` + `free_shipping ? 'Kargo bedava' : 'Kargo: X TL'` (X = Faz B'ye kadar gösterilmez, sadece "1.500 TL üzeri kargo bedava"). Mobil: yapışkan alt bar (fiyat + buton). JSON-LD: `Product{name, image[], brand, sku, offers: AggregateOffer|Offer{priceCurrency:'TRY', price, availability: InStock|OutOfStock, url}}` + `BreadcrumbList`. `generateMetadata`: `seo.title`, `seo.description`, OG görseli ilk görsel, canonical `data.url`.
- [ ] **Step 3: Doğrula** — `npm test`, `tsc`; Playwright: ürün sayfası açılır, renk değişince fiyat güncellenir; yanlış slug → doğru URL'ye yönlenir; stoksuz ürün "Tükendi"; görselsiz ürün yer tutucu; JSON-LD `<script type="application/ld+json">` parse edilir ve `offers.availability` doğru.
- [ ] **Step 4: Commit** — `feat(web): ürün sayfası`

### Task 8: SEO dosyaları, hata sayfaları, duman testi

**Files:**
- Create: `web/app/sitemap.ts` (`generateSitemaps` → `/sitemap/products` sayfaları + kategoriler), `web/app/robots.ts` (`/ara`, `/sepet`, `/*?*brand=` disallow değil — noindex meta yeter; sadece `sitemap:` satırı ve `/api/` disallow), `web/app/not-found.tsx` (arama kutusu + kök kategoriler), `web/app/error.tsx`, `web/e2e/smoke.spec.ts`, `web/playwright.config.ts`
- [ ] **Step 1: Duman testi yaz** — `smoke.spec.ts`: `/` → ilk ürün kartına tıkla → ürün sayfası başlığı görünür → breadcrumb kategorisine tıkla → kategori sayfası listesi ≥1 kart; `/olmayan-sayfa-p-999999` → 404 metni.
- [ ] **Step 2: Uygula** sitemap/robots/not-found/error.
- [ ] **Step 3: Doğrula** — API seed'li ayakta; `npm run build && npm start` + `npx playwright test --trace off` PASS; `curl /sitemap.xml` geçerli XML, ürün URL'leri içerir.
- [ ] **Step 4: Commit** — `feat(web): sitemap, robots, hata sayfaları ve duman testi`

### Task 9: Sunucu kurulumu ve deploy

**Files:**
- Create: `deploy/web.sh` (root, bir kez): Node 22 (NodeSource) + `pm2` global yoksa kur; `web/.env.production` yoksa `API_URL=http://127.0.0.1/api/v1` ve `NEXT_PUBLIC_SITE_URL=https://$DOMAIN` ile oluştur; `pm2 start npm --name gonderbi-web -- start` (`gonderbi` kullanıcısı, `PORT=3000`), `pm2 save`, `pm2 startup systemd -u gonderbi`; nginx: mevcut site dosyasını `.bak` yedekle, `location /` bloğunu Laravel'e giden yollar dışında `proxy_pass http://127.0.0.1:3000` olacak şekilde değiştir (SSL/certbot satırlarına dokunmadan); `nginx -t` başarısızsa yedeği geri koy.
- Modify: `deploy/deploy.sh` — `web/` ve `pm2` varsa: `sudo -u gonderbi npm ci && npm run build && pm2 reload gonderbi-web`.
- Modify: `deploy/templates/nginx.conf` — yeni kurulumlar için aynı yönlendirme.
- Modify: `deploy/README.md` — web.sh adımları.

Laravel'e kalan yollar: `/admin`, `/api`, `/livewire`, `/filament`, `/css/filament`, `/js/filament`, `/fonts/filament`, `/storage`, `/vendor`, `/up`.

- [ ] **Step 1:** `bash -n deploy/web.sh deploy/deploy.sh` sözdizimi temiz; `shellcheck` varsa uyarısız.
- [ ] **Step 2:** Yerelde nginx ile `nginx -t -c` üzerinden şablon testi (container'da nginx yoksa atla, sebebi raporda).
- [ ] **Step 3: Commit** — `feat(deploy): vitrin için Node/PM2 ve nginx yönlendirmesi`
- [ ] **Step 4:** Kullanıcıya sunucu komutlarını ver (web.sh bir kez, sonra deploy.sh); en az birkaç ürünü yayına almasını hatırlat.
