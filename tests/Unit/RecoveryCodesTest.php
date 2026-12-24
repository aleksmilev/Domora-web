<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\RecoveryCodes;
use App\Testing\TestCase;

final class RecoveryCodesTest extends TestCase
{
    public function testConsumeOnce(): void
    {
        $generated = RecoveryCodes::generate();
        $this->assertCount(10, $generated['plain']);
        $this->assertCount(10, $generated['hashes']);

        $code = $generated['plain'][0];
        $this->assertMatches('/^[abcdefghjkmnpqrstuvwxyz23456789]{4}-[abcdefghjkmnpqrstuvwxyz23456789]{4}$/', $code);

        $remaining = RecoveryCodes::consume($code, $generated['hashes']);
        $this->assertTrue($remaining !== null);
        $this->assertCount(9, $remaining);

        $again = RecoveryCodes::consume($code, $remaining);
        $this->assertNull($again);

        $spaced = strtoupper(substr($code, 0, 4)) . ' - ' . strtoupper(substr($code, 5));
        $fresh = RecoveryCodes::consume($spaced, $generated['hashes']);
        $this->assertTrue($fresh !== null);
        $this->assertCount(9, $fresh);
    }
}
