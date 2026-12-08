<?php

namespace App\Domain\Catalog\Ai;

use Anthropic\Client;
use RuntimeException;

/** Tedarikçi metnini özgün, doğru ve SEO uyumlu Türkçe metne çevirir (CLAUDE.md §10). */
class ClaudeContentRewriter implements ContentRewriter
{
    private const SYSTEM = <<<'TXT'
        Bir Türk e-ticaret sitesinin ürün içerik editörüsün. Tedarikçiden gelen ürün başlığı ve açıklamasını sitemiz için özgün olarak yeniden yazıyorsun.

        Doğruluk kuralları (en önemlisi):
        - Sadece verilen bilgileri kullan. Verilerde olmayan özellik, malzeme, ölçü, garanti, sertifika, uyumluluk UYDURMA.
        - Marka, model adı/kodu, uyumlu cihaz isimleri ve teknik değerleri (W, mAh, cm, GB...) aynen koru.
        - Doğrulanamayan iddiaları çıkar: "en iyi", "%100 orijinal", "1. kalite", "garantili", "ücretsiz kargo", fiyat, stok, kampanya.
        - Tedarikçi adı, stok kodu, iç kod ve web adresi yazma.

        Başlık (title): en fazla 110 karakter. Sıra: Marka + model/uyumlu cihaz + ürün tipi + 1-2 ayırt edici özellik.
          Gereksiz tekrar ve BÜYÜK HARF yok. Marka verilmemişse uydurma.
        Açıklama (description): 80-180 kelime, sade HTML. Önce 1-2 kısa paragraf (<p>), ardından öne çıkan özellikler listesi (<ul><li>).
          Sadece <p>, <ul>, <li>, <strong> etiketleri. Samimi ama abartısız, "siz" diliyle.
        SEO başlığı (seo_title): en fazla 60 karakter, site adı ekleme.
        SEO açıklaması (seo_description): 120-155 karakter, tek cümle ya da iki kısa cümle.

        Girdideki her ürün için tam olarak bir sonuç döndür; product_id değerini aynen kopyala.
        TXT;

    private const ALLOWED_TAGS = '<p><ul><li><strong>';

    public function __construct(private readonly Client $client) {}

    public function rewrite(array $products, string $model): array
    {
        $message = $this->client->messages->create(
            model: $model,
            maxTokens: 16000,
            system: [['type' => 'text', 'text' => self::SYSTEM, 'cacheControl' => ['type' => 'ephemeral']]],
            messages: [['role' => 'user', 'content' => "Ürünler (JSON):\n".json_encode($products, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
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
        if (! is_array($json['results'] ?? null)) {
            throw new RuntimeException('Claude yanıtı çözümlenemedi.');
        }

        return self::normalize($json['results'], array_column($products, 'id'));
    }

    /** @return array<int,array{title:string,description:string,seo_title:string,seo_description:string}> */
    public static function normalize(array $rows, array $ids): array
    {
        $wanted = array_flip($ids);
        $out = [];
        foreach ($rows as $r) {
            $id = (int) ($r['product_id'] ?? 0);
            $title = self::line($r['title'] ?? '', 150);
            $description = trim(strip_tags((string) ($r['description'] ?? ''), self::ALLOWED_TAGS));
            // Etiket öznitelikleri (onclick, style...) temizlenir
            $description = preg_replace('/<(p|ul|li|strong)\s[^>]*>/i', '<$1>', $description);

            if (! isset($wanted[$id]) || isset($out[$id]) || $title === '' || mb_strlen(strip_tags($description)) < 40) {
                continue;
            }
            $out[$id] = [
                'title' => $title,
                'description' => $description,
                'seo_title' => self::line($r['seo_title'] ?? '', 70),
                'seo_description' => self::line($r['seo_description'] ?? '', 170),
            ];
        }

        return $out;
    }

    private static function line(mixed $s, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $s))), 0, $max);
    }

    private static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'results' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'product_id' => ['type' => 'integer'],
                            'title' => ['type' => 'string'],
                            'description' => ['type' => 'string', 'description' => 'Sade HTML: p, ul, li, strong'],
                            'seo_title' => ['type' => 'string'],
                            'seo_description' => ['type' => 'string'],
                        ],
                        'required' => ['product_id', 'title', 'description', 'seo_title', 'seo_description'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['results'],
            'additionalProperties' => false,
        ];
    }
}
