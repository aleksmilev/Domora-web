<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Slugger;
use App\Testing\TestCase;

final class SluggerTest extends TestCase
{
    public function testSlugify(): void
    {
        $this->assertSame(
            'aglov-divan-s-funktsiya-san',
            Slugger::slugify('Ъглов диван с функция сън')
        );
        $this->assertSame('detska-staya', Slugger::slugify('Детска стая'));
        $this->assertSame('matrak-160-200', Slugger::slugify('Матрак 160/200'));
        $this->assertSame('ofis-mebeli', Slugger::slugify('Офис мебели'));
        $this->assertSame('kompania', Slugger::slugify('Компания'));
    }

    public function testUnique(): void
    {
        $exists = static fn (string $s): bool => in_array($s, ['pocket', 'pocket-2'], true);
        $this->assertSame('pocket-3', Slugger::unique('pocket', $exists));
    }
}
