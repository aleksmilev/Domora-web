<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ListingQuery;
use App\Testing\TestCase;

final class ListingQueryTest extends TestCase
{
    public function testCommaAndArrayForms(): void
    {
        $a = ListingQuery::fromQuery(['size' => '160/200,90/200'], 'category', 'mattresses');
        $b = ListingQuery::fromQuery(['size' => ['160/200', '90/200']], 'category', 'mattresses');
        $this->assertSame($a->sizes, $b->sizes);
        $this->assertSame(['160/200', '90/200'], $a->sizes);
    }

    public function testDropsUnknownCodes(): void
    {
        $q = ListingQuery::fromQuery(['type' => 'ty9,ty0'], 'category', 'mattresses');
        $this->assertSame(['ty0'], $q->types);
    }

    public function testBadPriceSetsError(): void
    {
        $bad = ListingQuery::fromQuery(['min' => 'abc'], 'category', 'mattresses');
        $this->assertTrue($bad->priceError);
        $this->assertNull($bad->minCents);
        $this->assertNull($bad->maxCents);

        $range = ListingQuery::fromQuery(['min' => '50', 'max' => '10'], 'category', 'mattresses');
        $this->assertTrue($range->priceError);
        $this->assertNull($range->minCents);
        $this->assertNull($range->maxCents);
    }

    public function testCommaDecimal(): void
    {
        $q = ListingQuery::fromQuery(['min' => '12,5'], 'category', 'mattresses');
        $this->assertFalse($q->priceError);
        $this->assertSame(1250, $q->minCents);
    }
}
