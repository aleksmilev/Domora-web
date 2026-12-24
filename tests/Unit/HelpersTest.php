<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Testing\TestCase;

final class HelpersTest extends TestCase
{
    public function testEscapesHtml(): void
    {
        $this->assertSame('&lt;a href=&quot;x&quot;&gt;', e('<a href="x">'));
    }

    public function testMoneyFormat(): void
    {
        // Matches Intl.NumberFormat('bg-BG', {style:'currency', currency:'EUR'})
        // (NBSP U+00A0 before €; thousands grouping only when the integer part has >4 digits).
        $nbsp = "\u{00A0}";
        $this->assertSame('449,25' . $nbsp . '€', money(44925));
        $this->assertSame('1234,50' . $nbsp . '€', money(123450));
        $this->assertSame('0,00' . $nbsp . '€', money(0));
        $this->assertSame('12' . $nbsp . '345,67' . $nbsp . '€', money(1234567));
    }

    public function testSizeLabel(): void
    {
        $this->assertSame('160 × 200', size_label('160/200'));
    }

    public function testPluralProducts(): void
    {
        $this->assertSame('1 продукт', plural_products(1));
        $this->assertSame('9 продукта', plural_products(9));
        $this->assertSame('0 продукта', plural_products(0));
    }

    public function testUrlKeepsSlashAndComma(): void
    {
        $this->assertSame(
            '/category/mattresses?size=160/200&type=ty0,ty1',
            url('/category/mattresses', ['size' => '160/200', 'type' => 'ty0,ty1'])
        );
    }
}
