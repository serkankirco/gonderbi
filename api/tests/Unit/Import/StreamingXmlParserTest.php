<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Parsing\StreamingXmlParser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class StreamingXmlParserTest extends TestCase
{
    private function tmp(string $content, bool $gzip = false): string
    {
        $path = tempnam(sys_get_temp_dir(), 'px_');
        file_put_contents($path, $gzip ? gzencode($content) : $content);

        return $path;
    }

    public function test_streams_items_and_chunks(): void
    {
        $xml = '<?xml version="1.0"?><products>'.str_repeat('<product><a>1</a><nested><product_x/></nested></product>', 7).'</products>';
        $path = $this->tmp($xml);
        $p = new StreamingXmlParser;

        $this->assertCount(7, iterator_to_array($p->items($path, 'product'), false));
        $this->assertSame([3, 3, 1], array_map('count', iterator_to_array($p->chunks($path, 'product', 3), false)));
    }

    public function test_reads_gzip_archives(): void
    {
        $path = $this->tmp('<products><product><a>x</a></product></products>', gzip: true);

        $items = iterator_to_array((new StreamingXmlParser)->items('compress.zlib://'.$path, 'product'), false);
        $this->assertSame('x', (string) StreamingXmlParser::toElement($items[0])->a);
    }

    public function test_broken_xml_throws(): void
    {
        $path = $this->tmp('<products><product><a>1</a></product><product><a>2</b></product></products>');

        $this->expectException(RuntimeException::class);
        iterator_to_array((new StreamingXmlParser)->items($path, 'product'));
    }

    public function test_external_entities_are_not_resolved(): void
    {
        $secret = $this->tmp('GIZLI');
        $path = $this->tmp('<?xml version="1.0"?><!DOCTYPE p [<!ENTITY x SYSTEM "file://'.$secret.'">]><products><product><a>&x;</a></product></products>');

        $items = iterator_to_array((new StreamingXmlParser)->items($path, 'product'), false);
        $this->assertStringNotContainsString('GIZLI', implode('', $items));
    }
}
