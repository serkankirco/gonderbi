<?php

namespace App\Domain\Catalog\Search;

interface ProductSearch
{
    public function search(SearchQuery $query): SearchResult;
}
