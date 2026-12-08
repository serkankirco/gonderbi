<?php

namespace App\Domain\Import\Parsing;

use Generator;
use RuntimeException;
use SimpleXMLElement;
use XMLReader;

/**
 * XMLReader ile akışlı okuma: dosya belleğe ALINMAZ (CLAUDE.md §5.1).
 * Yalnızca tek ürün düğümü SimpleXML'e çevrilir.
 *
 * Gzip arşivi doğrudan okunabilir: "compress.zlib:///path/feed.xml.gz"
 */
class StreamingXmlParser
{
    private const LIBXML_FLAGS = LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE;

    /**
     * Ürün düğümlerinin ham XML'ini sırayla verir.
     *
     * @return Generator<int, string>
     */
    public function items(string $uri, string $element): Generator
    {
        $reader = new XMLReader;
        if (! @$reader->open($uri, null, self::LIBXML_FLAGS)) {
            throw new RuntimeException("XML açılamadı: {$uri}");
        }

        $prev = libxml_use_internal_errors(true);
        try {
            // İlk eşleşen elemana kadar ilerle
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === $element) {
                    break;
                }
            }

            while ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === $element) {
                $xml = $reader->readOuterXml();
                if ($xml !== '') {
                    yield $xml;
                }
                // Alt ağacı atla, aynı adlı sonraki kardeşe geç
                if (! $reader->next($element)) {
                    break;
                }
            }

            $error = libxml_get_last_error();
            if ($error && $error->level === LIBXML_ERR_FATAL) {
                throw new RuntimeException("XML bozuk (satır {$error->line}): ".trim($error->message));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            $reader->close();
        }
    }

    /**
     * @return Generator<int, list<string>>
     */
    public function chunks(string $uri, string $element, int $size): Generator
    {
        $chunk = [];
        foreach ($this->items($uri, $element) as $xml) {
            $chunk[] = $xml;
            if (count($chunk) >= $size) {
                yield $chunk;
                $chunk = [];
            }
        }
        if ($chunk !== []) {
            yield $chunk;
        }
    }

    public static function toElement(string $xml): SimpleXMLElement
    {
        $el = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($el === false) {
            throw new RuntimeException('Ürün düğümü parse edilemedi');
        }

        return $el;
    }
}
