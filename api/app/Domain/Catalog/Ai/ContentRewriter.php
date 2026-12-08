<?php

namespace App\Domain\Catalog\Ai;

interface ContentRewriter
{
    /**
     * @param  list<array{id:int,title:string,brand:?string,category:?string,description:?string,attributes:array,options:array}>  $products
     * @return array<int,array{title:string,description:string,seo_title:string,seo_description:string}> ürün id => metin
     */
    public function rewrite(array $products, string $model): array;
}
