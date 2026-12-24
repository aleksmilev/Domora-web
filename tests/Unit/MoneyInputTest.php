<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ValidationException;
use App\Services\MoneyInput;
use App\Testing\TestCase;

final class MoneyInputTest extends TestCase
{
    public function testParseEuro(): void
    {
        $this->assertSame(1250, MoneyInput::parseEuro('12,50'));
        $this->assertSame(0, MoneyInput::parseEuro('0'));
        $this->assertSame(700, MoneyInput::parseEuro(' 7 '));
        $this->assertNull(MoneyInput::parseEuro(''));

        $this->assertThrows(ValidationException::class, static fn () => MoneyInput::parseEuro('-1'));
        $this->assertThrows(ValidationException::class, static fn () => MoneyInput::parseEuro('abc'));
        $this->assertThrows(ValidationException::class, static fn () => MoneyInput::parseEuro('1,234'));
    }
}
