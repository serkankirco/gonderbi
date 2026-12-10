<?php

namespace Tests\Unit\Search;

use App\Domain\Catalog\Search\MeiliProductSearch;
use App\Domain\Catalog\Search\SearchQuery;
use PHPUnit\Framework\TestCase;

class MeiliFilterTest extends TestCase
{
    public function test_values_are_quoted(): void
    {
        $q = new SearchQuery(colors: ['Siyah" OR status = "draft']);
        $filter = MeiliProductSearch::filter($q);

        $this->assertContains('status = "active"', $filter);
        $this->assertContains('colors IN ["Siyah\" OR status = \"draft"]', $filter);
    }

    public function test_numeric_filters(): void
    {
        $q = new SearchQuery(categoryId: 5, brandIds: [1, 2], priceMin: '100.00', priceMax: '250.50', inStock: true);
        $filter = MeiliProductSearch::filter($q);

        $this->assertContains('category_ids = 5', $filter);
        $this->assertContains('brand_id IN [1,2]', $filter);
        $this->assertContains('price_min >= 100.00', $filter);
        $this->assertContains('price_min <= 250.50', $filter);
        $this->assertContains('in_stock = true', $filter);
    }
}
