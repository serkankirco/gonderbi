<?php

namespace Tests\Unit\Import;

use App\Domain\Import\Support\Transforms;
use PHPUnit\Framework\TestCase;

class TransformsTest extends TestCase
{
    public function test_decimal_formats(): void
    {
        $this->assertSame('1249.50', Transforms::decimal('1.249,50', true));
        $this->assertSame('89.90', Transforms::decimal('89,90', true));
        $this->assertSame('231.52', Transforms::decimal('231.52', false));
        $this->assertSame('1249.50', Transforms::decimal('1,249.50', false));
        $this->assertSame('12.50', Transforms::decimal('12,5', false));
        $this->assertSame('100.00', Transforms::decimal('100 TL', false));
        $this->assertNull(Transforms::decimal('yok', false));
    }

    public function test_double_encoded_html_is_decoded(): void
    {
        $raw = '&lt;p&gt;&amp;nbsp;&lt;/p&gt; &lt;p&gt;Yap&amp;#305;&amp;#351;t&amp;#305;rma&lt;/p&gt;';
        $this->assertSame('<p>Yapıştırma</p>', Transforms::htmlDecode(html_entity_decode($raw)));
    }

    public function test_pipeline(): void
    {
        $this->assertSame('Ally Loca 50g', Transforms::apply('Ally Loca 50g-(5775)', [['strip_regex' => '/\s*-\(\d+\)\s*$/u'], 'trim']));
        $this->assertNull(Transforms::apply('   ', ['trim']));
    }

    public function test_option_keys_turkish(): void
    {
        $this->assertSame('beden', Transforms::optionKey('BEDEN'));
        $this->assertSame('renk', Transforms::optionKey('Renk'));
        $this->assertSame('ölçü', Transforms::optionKey('ÖLÇÜ'));
        $this->assertSame('kalıp', Transforms::optionKey('KALIP'));
    }
}
