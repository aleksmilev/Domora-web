<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Attributes;
use App\Testing\TestCase;

final class AttributesTest extends TestCase
{
    public function testReservedSlugsListed(): void
    {
        $this->assertTrue(in_array('offers', Attributes::RESERVED_CATEGORY_SLUGS, true));
    }

    public function testSortLabelsFromDemo(): void
    {
        $this->assertSame('Препоръчани', Attributes::SORTS[0]);
        $this->assertSame('Цена: възходящо', Attributes::SORTS[1]);
        $this->assertSame('Цена: низходящо', Attributes::SORTS[2]);
        $this->assertSame('Най-голямо намаление', Attributes::SORTS[3]);
    }

    public function testFilterLabels(): void
    {
        $this->assertSame('Покет пружини', Attributes::TYPES['ty0']);
        $this->assertSame('Среден', Attributes::FIRMNESS['fm1']);
        $this->assertSame('до 20 см', Attributes::HEIGHTS['ht0']);
        $this->assertSame('В наличност', Attributes::STOCK['st0']);
        $this->assertContains('160/200', Attributes::STANDARD_SIZES);
    }
}
