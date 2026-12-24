<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\AuditLog;
use App\Testing\DatabaseTestCase;

final class AuditLogTest extends DatabaseTestCase
{
    public function testAuditSummaryCut(): void
    {
        $log = new AuditLog($this->db(), new Clock());
        $summary = str_repeat('я', 300);

        $log->record(null, 'login', 'admin', null, $summary, '127.0.0.1');

        $row = $this->db()->one(
            'SELECT summary FROM audit_log ORDER BY id DESC LIMIT 1'
        );
        $this->assertTrue($row !== null, 'Expected an audit_log row');
        $this->assertSame(250, mb_strlen((string) $row['summary'], 'UTF-8'));
        $this->assertSame(str_repeat('я', 250), (string) $row['summary']);
    }
}
