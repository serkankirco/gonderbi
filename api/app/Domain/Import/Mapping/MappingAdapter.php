<?php

namespace App\Domain\Import\Mapping;

use App\Domain\Import\Data\NormalizedOfferData;
use App\Domain\Import\Data\NormalizedVariantData;
use App\Domain\Import\Exceptions\InvalidFeedItem;
use App\Domain\Import\Support\Gtin;
use App\Domain\Import\Support\Transforms;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use SimpleXMLElement;

/**
 * supplier_feeds.mapping (JSON) ile tek bir ürün düğümünü NormalizedOfferData'ya çevirir.
 *
 * Yol sözdizimi (ürün düğümüne göre):
 *   "Tag"             tek değer
 *   "A/B"             iç içe
 *   "A/B[]"           A altındaki tüm B'ler (liste)
 *   "image_*"         adı "image_" ile başlayan tüm alanlar, doğal sırada (liste)
 *
 * Örnekler: config/feed_presets.php
 */
class MappingAdapter
{
    private array $fields;

    private array $variants;

    private array $transforms;

    public function __construct(private readonly array $mapping)
    {
        $this->fields = $mapping['fields'] ?? [];
        $this->variants = $mapping['variants'] ?? [];
        $this->transforms = $mapping['transforms'] ?? [];
    }

    /** Ürün düğümünün etiket adı ("/products/product" → "product") */
    public function itemElement(): string
    {
        $path = trim((string) ($this->mapping['item_path'] ?? ''), '/');

        return $path === '' ? 'product' : Str::afterLast($path, '/');
    }

    public function adapt(SimpleXMLElement $item): NormalizedOfferData
    {
        $sku = $this->field($item, 'supplier_sku');
        if ($sku === null) {
            throw new InvalidFeedItem('missing_sku', 'Tedarikçi stok kodu yok');
        }

        $title = $this->field($item, 'title');
        if ($title === null) {
            throw new InvalidFeedItem('missing_title', 'Ürün adı yok', $sku);
        }

        $currencyRaw = $this->field($item, 'currency') ?? 'TRY';
        $currency = $this->transforms['currency_map'][$currencyRaw] ?? strtoupper($currencyRaw);
        if ($currency !== 'TRY') {
            throw new InvalidFeedItem('unsupported_currency', "Para birimi desteklenmiyor: {$currencyRaw}", $sku);
        }

        $vatRate = $this->field($item, 'vat_rate') ?? '20';
        if (! is_numeric($vatRate) || $vatRate < 0 || $vatRate > 100) {
            throw new InvalidFeedItem('invalid_vat', "Geçersiz KDV: {$vatRate}", $sku);
        }

        $parentCost = $this->cost($this->field($item, 'cost_price'), $vatRate);
        $parentStock = $this->stock($this->field($item, 'stock'));

        $variants = $this->buildVariants($item, $sku, $parentCost, $parentStock, $vatRate);

        foreach ($variants as $v) {
            if (BigDecimal::of($v->costPrice)->isLessThanOrEqualTo(0)) {
                throw new InvalidFeedItem('invalid_price', 'Fiyat yok veya sıfır', $sku);
            }
        }

        $brand = $this->field($item, 'brand');
        $ignored = array_map('mb_strtolower', $this->transforms['ignore_brands'] ?? []);
        if ($brand !== null && in_array(mb_strtolower($brand), $ignored, true)) {
            $brand = null;
        }

        $attributes = [];
        foreach ($this->mapping['attributes'] ?? [] as $key => $path) {
            $val = $this->value($item, $path);
            if ($val !== null) {
                $attributes[$key] = $val;
            }
        }

        return new NormalizedOfferData(
            parentSku: $sku,
            title: $title,
            description: $this->field($item, 'description'),
            brand: $brand,
            categoryPath: $this->categoryPath($this->field($item, 'category_path')),
            currency: $currency,
            vatRate: (string) BigDecimal::of($vatRate)->toScale(2),
            modelCode: $this->field($item, 'model_code'),
            gtin: Gtin::normalize($this->field($item, 'gtin')),
            images: array_values(array_unique(array_filter(
                $this->list($item, $this->fields['images'] ?? null),
                fn ($u) => (bool) filter_var($u, FILTER_VALIDATE_URL),
            ))),
            variants: $variants,
            attributes: $attributes,
        );
    }

    /** @return list<NormalizedVariantData> */
    private function buildVariants(SimpleXMLElement $item, string $sku, ?string $parentCost, ?int $parentStock, string $vat): array
    {
        $cfg = $this->variants;
        $nodes = ($cfg['path'] ?? null) ? $this->nodes($item, $cfg['path']) : [];

        if ($nodes === []) {
            if ($parentCost === null) {
                throw new InvalidFeedItem('invalid_price', 'Fiyat yok veya geçersiz', $sku);
            }
            if ($parentStock === null) {
                throw new InvalidFeedItem('invalid_stock', 'Stok yok veya geçersiz', $sku);
            }
            $rawBarcode = $this->field($item, 'gtin');

            return [new NormalizedVariantData(
                supplierSku: $sku,
                gtin: Gtin::normalize($rawBarcode),
                supplierBarcode: $rawBarcode,
                options: [],
                stock: $parentStock,
                costPrice: $parentCost,
            )];
        }

        $out = [];
        $seen = [];
        foreach ($nodes as $i => $node) {
            $options = $this->variantOptions($node);
            $rawBarcode = isset($cfg['gtin']) ? $this->value($node, $cfg['gtin']) : null;
            $explicitSku = isset($cfg['sku']) ? $this->value($node, $cfg['sku']) : null;

            $vSku = $explicitSku
                ?? ($rawBarcode ? "{$sku}-{$rawBarcode}" : null)
                ?? ($options ? $sku.'-'.Str::slug(implode('-', $options)) : "{$sku}-".($i + 1));
            if (isset($seen[$vSku])) {
                $vSku .= '-'.($i + 1);
            }
            $seen[$vSku] = true;

            $cost = isset($cfg['price'])
                ? ($this->cost($this->value($node, $cfg['price'], 'cost_price'), $vat) ?? $parentCost)
                : $parentCost;
            $stock = isset($cfg['stock']) ? ($this->stock($this->value($node, $cfg['stock'])) ?? $parentStock) : $parentStock;

            if ($cost === null) {
                throw new InvalidFeedItem('invalid_price', "Varyant fiyatı yok ({$vSku})", $sku);
            }
            if ($stock === null) {
                throw new InvalidFeedItem('invalid_stock', "Varyant stoğu yok ({$vSku})", $sku);
            }

            $out[] = new NormalizedVariantData(
                supplierSku: $vSku,
                gtin: Gtin::normalize($rawBarcode),
                supplierBarcode: $rawBarcode,
                options: $options,
                stock: $stock,
                costPrice: $cost,
            );
        }

        return $out;
    }

    /** @return array<string,string> */
    private function variantOptions(SimpleXMLElement $node): array
    {
        $cfg = $this->variants;
        $options = [];

        // Sabit alanlar: {"beden": "Beden", "renk": "Renk"}
        foreach ($cfg['options'] ?? [] as $key => $path) {
            $val = $this->value($node, $path);
            if ($val !== null) {
                $options[Transforms::optionKey($key)] = $val;
            }
        }

        // Ad/değer çifti: <name>Renk</name><value>Siyah</value>
        if (isset($cfg['option_pairs'])) {
            $name = $this->value($node, $cfg['option_pairs']['name']);
            $val = $this->value($node, $cfg['option_pairs']['value']);
            if ($name !== null && $val !== null) {
                $options[Transforms::optionKey($name)] = $val;
            }
        }

        return $options;
    }

    private function field(SimpleXMLElement $item, string $field): ?string
    {
        $path = $this->fields[$field] ?? null;

        return $path === null ? null : $this->value($item, $path, $field);
    }

    private function value(SimpleXMLElement $node, string $path, ?string $field = null): ?string
    {
        $nodes = $this->nodes($node, $path);
        $raw = $nodes === [] ? null : trim((string) $nodes[0]);
        $raw = $raw === '' ? null : $raw;

        return Transforms::apply($raw, $field ? ($this->transforms[$field] ?? []) : []);
    }

    /** @return list<string> */
    private function list(SimpleXMLElement $item, ?string $path): array
    {
        if ($path === null) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($n) => trim((string) $n), $this->nodes($item, $path))));
    }

    /** @return list<SimpleXMLElement> */
    private function nodes(SimpleXMLElement $node, string $path): array
    {
        $path = rtrim($path, '[]');
        $parts = explode('/', trim($path, '/'));
        $last = array_pop($parts);

        foreach ($parts as $part) {
            if (! isset($node->{$part})) {
                return [];
            }
            $node = $node->{$part};
        }

        if (str_ends_with($last, '*')) {
            $prefix = rtrim($last, '*');
            $matches = [];
            foreach ($node->children() as $name => $child) {
                if (str_starts_with($name, $prefix)) {
                    $matches[$name] = $child;
                }
            }
            ksort($matches, SORT_NATURAL);

            return array_values($matches);
        }

        $out = [];
        foreach ($node->{$last} as $child) {
            $out[] = $child;
        }

        return $out;
    }

    private function cost(?string $value, string $vat): ?string
    {
        if ($value === null) {
            return null;
        }
        // Transform zaten decimal'a çevirmediyse burada çevir
        $value = is_numeric($value) ? $value : Transforms::decimal($value, false);
        if ($value === null) {
            return null;
        }

        $amount = BigDecimal::of($value);
        if (! ($this->transforms['vat_included'] ?? true)) {
            $amount = $amount->multipliedBy(BigDecimal::of($vat)->dividedBy(100, 4)->plus(1));
        }

        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }

    private function stock(?string $value): ?int
    {
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }

    private function categoryPath(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $sep = $this->transforms['category_separator'] ?? '>';
        $parts = array_values(array_filter(array_map('trim', explode($sep, $value)), fn ($p) => $p !== ''));

        return $parts === [] ? null : implode(' > ', $parts);
    }
}
