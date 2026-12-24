<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CatalogSearch;
use App\Testing\TestCase;

final class CatalogSearchTest extends TestCase
{
    public function testNormalize(): void
    {
        $this->assertSame('матрак 160/200', CatalogSearch::normalize('Матрак 160х200!'));
        $this->assertSame('160/200', CatalogSearch::normalize('160 × 200'));
        $this->assertSame('dm-mat-024', CatalogSearch::normalize('DM-MAT-024'));
    }

    public function testTypo(): void
    {
        $this->assertTrue(CatalogSearch::typoDistanceOk('покетт', 'покет'));
        $this->assertTrue(CatalogSearch::typoDistanceOk('матрак', 'мaтрак')); // Latin a
        $this->assertFalse(CatalogSearch::typoDistanceOk('матрак', 'кровать'));
    }
}
