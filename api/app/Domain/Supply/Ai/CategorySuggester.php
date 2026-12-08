<?php

namespace App\Domain\Supply\Ai;

interface CategorySuggester
{
    /**
     * @param  list<array{id:int,path:string,samples:list<string>}>  $items  eşlenecek tedarikçi kategorileri
     * @param  array<int,string>  $categories  bizim ağaç [id => "Ana > Alt > Yaprak"]
     * @param  list<string>  $proposedPaths  önceki partilerde önerilen yeni yollar (tutarlılık için)
     * @return list<CategorySuggestion>
     */
    public function suggest(array $items, array $categories, array $proposedPaths = []): array;
}
