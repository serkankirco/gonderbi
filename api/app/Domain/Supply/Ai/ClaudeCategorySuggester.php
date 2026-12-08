<?php

namespace App\Domain\Supply\Ai;

use Anthropic\Client;
use RuntimeException;

/** Claude ile kategori önerisi (structured output, JSON şema). */
class ClaudeCategorySuggester implements CategorySuggester
{
    private const SYSTEM = <<<'TXT'
        Bir Türk e-ticaret sitesinin katalog editörüsün. Tedarikçilerin XML kategori yollarını sitenin kategori ağacına eşliyorsun.

        Kurallar:
        - Ürünü en iyi anlatan, en spesifik MEVCUT kategoriyi seç (category_id). Uygun mevcut kategori varsa yeni yol önerme.
        - Uygun mevcut kategori yoksa category_id = 0 ver ve new_path içinde açılacak yolu öner: "Ana > Alt > Yaprak", en fazla 3 seviye.
          Mevcut üst kategorileri ve daha önce önerilmiş yeni yolları mümkün olduğunca aynen kullan; eşanlamlı yeni dal açma.
          İsimler Türkçe, baş harfleri büyük (BÜYÜK HARF değil), kısa ve müşteri dostu olsun ("Elektronik > Telefon Aksesuarları > Kılıf" gibi).
          Tedarikçiye özgü ifadeleri ("Bayan", kampanya adları, stok kodları) ayıkla; "Bayan" yerine "Kadın" kullan.
        - category_id > 0 ise new_path boş string olsun.
        - confidence 0-1: emin değilsen düşük ver (ör. kategori adı belirsizse ya da örnek ürünler çelişiyorsa).
        - reason: tek kısa Türkçe cümle.
        - Girdideki her kategori için tam olarak bir öneri döndür; map_id değerini aynen kopyala.
        TXT;

    public function __construct(
        private readonly Client $client,
        private readonly string $model,
    ) {}

    public function suggest(array $items, array $categories, array $proposedPaths = []): array
    {
        $tree = $categories === []
            ? '(ağaç boş — hepsi için yeni yol öner)'
            : collect($categories)->map(fn ($path, $id) => "{$id}: {$path}")->implode("\n");

        $message = $this->client->messages->create(
            model: $this->model,
            maxTokens: 16000,
            system: [
                ['type' => 'text', 'text' => self::SYSTEM],
                ['type' => 'text', 'text' => "Sitenin kategori ağacı (id: yol):\n{$tree}", 'cacheControl' => ['type' => 'ephemeral']],
            ],
            messages: [['role' => 'user', 'content' => $this->userPrompt($items, $proposedPaths)]],
            outputConfig: ['format' => ['type' => 'json_schema', 'schema' => self::schema()]],
        );

        if ($message->stopReason === 'refusal') {
            throw new RuntimeException('Claude isteği reddetti: '.($message->stopDetails?->explanation ?? '-'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('Claude yanıtı yarıda kesildi (max_tokens).');
        }

        $json = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $json = json_decode($block->text, true);
                break;
            }
        }
        if (! is_array($json) || ! is_array($json['suggestions'] ?? null)) {
            throw new RuntimeException('Claude yanıtı çözümlenemedi.');
        }

        return self::normalize($json['suggestions'], $items, $categories);
    }

    /**
     * Model çıktısını doğrula: bilinmeyen map/kategori id'leri atılır, yol temizlenir.
     *
     * @return list<CategorySuggestion>
     */
    public static function normalize(array $rows, array $items, array $categories): array
    {
        $wanted = array_flip(array_column($items, 'id'));
        $out = [];

        foreach ($rows as $r) {
            $mapId = (int) ($r['map_id'] ?? 0);
            if (! isset($wanted[$mapId]) || isset($out[$mapId])) {
                continue;
            }

            $categoryId = (int) ($r['category_id'] ?? 0);
            $categoryId = isset($categories[$categoryId]) ? $categoryId : null;
            $newPath = $categoryId ? null : self::cleanPath((string) ($r['new_path'] ?? ''));
            if ($categoryId === null && $newPath === null) {
                continue;
            }

            $out[$mapId] = new CategorySuggestion(
                mapId: $mapId,
                categoryId: $categoryId,
                newPath: $newPath,
                confidence: max(0.0, min(1.0, (float) ($r['confidence'] ?? 0))),
                reason: mb_substr(trim((string) ($r['reason'] ?? '')), 0, 500),
            );
        }

        return array_values($out);
    }

    private static function cleanPath(string $path): ?string
    {
        $parts = array_values(array_filter(
            array_map(fn ($p) => mb_substr(trim(preg_replace('/\s+/u', ' ', $p)), 0, 60), explode('>', $path)),
            fn ($p) => $p !== '',
        ));

        return $parts === [] ? null : implode(' > ', array_slice($parts, 0, 3));
    }

    private function userPrompt(array $items, array $proposedPaths): string
    {
        $lines = ['Eşlenecek tedarikçi kategorileri (JSON):', json_encode(array_map(fn ($i) => [
            'map_id' => $i['id'],
            'tedarikci_kategorisi' => $i['path'],
            'ornek_urunler' => $i['samples'],
        ], $items), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];

        if ($proposedPaths !== []) {
            $lines[] = "\nDaha önce önerilmiş yeni yollar (uygunsa aynısını kullan):\n".implode("\n", $proposedPaths);
        }

        return implode("\n", $lines);
    }

    private static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'suggestions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'map_id' => ['type' => 'integer'],
                            'category_id' => ['type' => 'integer', 'description' => 'Mevcut kategori id; uygun yoksa 0'],
                            'new_path' => ['type' => 'string', 'description' => 'category_id 0 ise "Ana > Alt > Yaprak", değilse boş'],
                            'confidence' => ['type' => 'number'],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['map_id', 'category_id', 'new_path', 'confidence', 'reason'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['suggestions'],
            'additionalProperties' => false,
        ];
    }
}
