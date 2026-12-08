<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Data\NormalizedOfferData;
use App\Domain\Import\Exceptions\InvalidFeedItem;
use App\Domain\Import\Mapping\MappingAdapter;
use App\Domain\Import\Parsing\StreamingXmlParser;
use Tests\TestCase;

class MappingAdapterTest extends TestCase
{
    /** @return array<string, NormalizedOfferData> */
    private function adaptAll(string $fixture, string $preset): array
    {
        $adapter = new MappingAdapter(config("feed_presets.{$preset}.mapping"));
        $out = [];
        foreach ((new StreamingXmlParser)->items(base_path("tests/Fixtures/feeds/{$fixture}"), $adapter->itemElement()) as $xml) {
            try {
                $item = $adapter->adapt(StreamingXmlParser::toElement($xml));
                $out[$item->parentSku] = $item;
            } catch (InvalidFeedItem $e) {
                $out['ERR:'.$e->errorCode.':'.$e->supplierSku] = $e;
            }
        }

        return $out;
    }

    public function test_netafast_feed_normalizes_all_items(): void
    {
        $items = $this->adaptAll('netafast.xml', 'netafast');

        $this->assertCount(22, $items);
        foreach ($items as $sku => $item) {
            $this->assertInstanceOf(NormalizedOfferData::class, $item, "Hatalı: {$sku}");
            $this->assertNotEmpty($item->variants);
            $this->assertDoesNotMatchRegularExpression('/-\(\d+\)$/', $item->title, 'Başlık soneki temizlenmeli');
            $this->assertNull($item->brand, 'Hepsibayi yok sayılmalı');
            $this->assertSame('TRY', $item->currency);
            $this->assertStringNotContainsString('&amp;', (string) $item->description);
            $this->assertStringNotContainsString(' >>> ', (string) $item->categoryPath);
            foreach ($item->variants as $v) {
                $this->assertNull($v->gtin, 'HS iç kodları GTIN sayılmaz');
                $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $v->costPrice);
            }
        }
    }

    public function test_netafast_size_variants(): void
    {
        $item = $this->adaptAll('netafast.xml', 'netafast')['HS6701-9187'];

        $this->assertSame('KADIN > Giyim > Tayt', $item->categoryPath);
        $this->assertSame('10.00', $item->vatRate);
        $this->assertSame(['S', 'M', 'L', 'XL'], array_map(fn ($v) => $v->options['beden'], $item->variants));
        $this->assertSame('HS6701-9187-HS8630671816', $item->variants[0]->supplierSku);
        $this->assertSame('HS8630671816', $item->variants[0]->supplierBarcode);
        $this->assertSame(10, $item->variants[0]->stock);
    }

    public function test_netafast_product_without_variants_gets_single_variant(): void
    {
        $item = $this->adaptAll('netafast.xml', 'netafast')['HS6351-5785'];

        $this->assertCount(1, $item->variants);
        $this->assertSame('HS6351-5785', $item->variants[0]->supplierSku);
        $this->assertSame([], $item->variants[0]->options);
        $this->assertSame('6336.20', $item->variants[0]->costPrice);
        $this->assertCount(5, $item->images);
    }

    public function test_generic_tr_feed_with_turkish_decimals_and_errors(): void
    {
        $items = $this->adaptAll('demo-supplier.xml', 'generic_tr');

        $this->assertSame('1249.50', $items['DMO-SRJ-020']->variants[0]->costPrice);
        $this->assertSame('8690000000012', $items['DMO-KLF-001']->gtin);
        $this->assertCount(2, $items['DMO-KLF-001']->images);
        $this->assertSame('Elektronik > Telefon Aksesuarları > Kılıf', $items['DMO-KLF-001']->categoryPath);

        $tshirt = $items['DMO-TSH-100'];
        $this->assertCount(3, $tshirt->variants);
        $this->assertSame(['beden' => 'M', 'renk' => 'Siyah'], $tshirt->variants[1]->options);
        $this->assertSame('DMO-TSH-100-M-SYH', $tshirt->variants[1]->supplierSku);
        $this->assertSame('8690000000043', $tshirt->variants[1]->gtin);
        $this->assertSame('149.00', $tshirt->variants[1]->costPrice, 'Varyant fiyatı yoksa ana fiyat');

        $this->assertArrayHasKey('ERR:invalid_price:DMO-ERR-001', $items);
    }

    public function test_vat_excluded_prices_are_grossed_up(): void
    {
        $mapping = config('feed_presets.generic_tr.mapping');
        $mapping['transforms']['vat_included'] = false;
        $adapter = new MappingAdapter($mapping);

        $xml = '<Urun><StokKodu>X1</StokKodu><UrunAdi>Test</UrunAdi><AlisFiyati>100,00</AlisFiyati><KDV>20</KDV><Stok>5</Stok></Urun>';
        $item = $adapter->adapt(StreamingXmlParser::toElement($xml));

        $this->assertSame('120.00', $item->variants[0]->costPrice);
    }

    public function test_unsupported_currency_is_rejected(): void
    {
        $adapter = new MappingAdapter(config('feed_presets.generic_tr.mapping'));
        try {
            $adapter->adapt(StreamingXmlParser::toElement(
                '<Urun><StokKodu>X1</StokKodu><UrunAdi>T</UrunAdi><AlisFiyati>10</AlisFiyati><ParaBirimi>USD</ParaBirimi><Stok>5</Stok></Urun>'
            ));
            $this->fail('İstisna bekleniyordu');
        } catch (InvalidFeedItem $e) {
            $this->assertSame('unsupported_currency', $e->errorCode);
            $this->assertSame('X1', $e->supplierSku);
        }
    }

    public function test_netafast_size_and_color_are_separate_variants(): void
    {
        // Gerçek feed örneği: name/value = Beden, ikinci boyut <color> alanında
        $v = fn ($bc, $beden, $renk) => "<variant><barcode>{$bc}</barcode><stock>10</stock><price>311.96</price><name>Beden</name><value>{$beden}</value><color>{$renk}</color></variant>";
        $xml = '<product><title>Tayt</title><stock_code>HS1</stock_code><category>A</category><stock>40</stock><sale_price>311.96</sale_price><currency>TL</currency><tax>10</tax><variants>'
            .$v('HS01', 'S', 'Siyah').$v('HS02', 'M', 'Siyah').$v('HS03', 'S', 'Kırmızı').'</variants></product>';

        $item = (new MappingAdapter(config('feed_presets.netafast.mapping')))->adapt(StreamingXmlParser::toElement($xml));

        $this->assertSame(
            [['renk' => 'Siyah', 'beden' => 'S'], ['renk' => 'Siyah', 'beden' => 'M'], ['renk' => 'Kırmızı', 'beden' => 'S']],
            array_map(fn ($x) => $x->options, $item->variants),
        );
        $this->assertSame(['HS1-HS01', 'HS1-HS02', 'HS1-HS03'], array_map(fn ($x) => $x->supplierSku, $item->variants));
    }
}
