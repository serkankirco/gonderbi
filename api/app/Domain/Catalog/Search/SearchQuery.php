<?php

namespace App\Domain\Catalog\Search;

use Illuminate\Http\Request;

/** Vitrin liste/arama isteği. Geçersiz parametreler sessizce düşer (422 yok). */
final class SearchQuery
{
    public const SORTS = ['relevance', 'price_asc', 'price_desc', 'newest'];

    public const MAX_PER_PAGE = 48;

    /**
     * @param  list<int>  $brandIds
     * @param  list<string>  $colors
     * @param  list<string>  $sizes
     */
    public function __construct(
        public readonly ?string $q = null,
        public readonly ?int $categoryId = null,
        public readonly array $brandIds = [],
        public readonly array $colors = [],
        public readonly array $sizes = [],
        public readonly ?string $priceMin = null,
        public readonly ?string $priceMax = null,
        public readonly bool $inStock = false,
        public readonly string $sort = 'relevance',
        public readonly int $page = 1,
        public readonly int $perPage = 24,
    ) {}

    public static function fromRequest(Request $r): self
    {
        $q = trim((string) (is_string($r->query('q')) ? $r->query('q') : ''));
        $sort = $r->query('sort');

        return new self(
            q: $q === '' ? null : mb_substr($q, 0, 100),
            categoryId: self::positiveInt($r->query('category')),
            brandIds: array_values(array_unique(array_filter(array_map([self::class, 'positiveInt'], self::list($r->query('brand')))))),
            colors: self::strings($r->query('color')),
            sizes: self::strings($r->query('size')),
            priceMin: self::money($r->query('price_min')),
            priceMax: self::money($r->query('price_max')),
            inStock: in_array($r->query('in_stock'), ['1', 'true'], true),
            sort: is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : 'relevance',
            page: max(1, self::positiveInt($r->query('page')) ?? 1),
            perPage: min(self::MAX_PER_PAGE, self::positiveInt($r->query('per_page')) ?? 24),
        );
    }

    /** Aynı sorgu, sadece bir alan farklı (facet sayımı, öneri vb.) */
    public function with(mixed ...$changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    private static function positiveInt(mixed $v): ?int
    {
        return is_string($v) && ctype_digit($v) && (int) $v > 0 && strlen($v) < 10 ? (int) $v : null;
    }

    /** @return list<mixed> brand=3 ve brand[]=3 ikisi de kabul */
    private static function list(mixed $v): array
    {
        return is_array($v) ? array_values($v) : ($v === null ? [] : [$v]);
    }

    /** @return list<string> */
    private static function strings(mixed $v): array
    {
        $out = [];
        foreach (self::list($v) as $s) {
            if (is_string($s) && ($s = trim($s)) !== '' && mb_strlen($s) <= 50) {
                $out[] = $s;
            }
        }

        return array_values(array_unique(array_slice($out, 0, 20)));
    }

    private static function money(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v) ? number_format((float) $v, 2, '.', '') : null;
    }
}
