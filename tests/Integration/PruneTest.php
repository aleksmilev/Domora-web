<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Logger;
use App\Services\Ops\Prune;
use App\Testing\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;

final class PruneTest extends DatabaseTestCase
{
    private string $baseDir = '';

    private Clock $clock;

    public function setUp(): void
    {
        parent::setUp();
        $this->baseDir = sys_get_temp_dir() . '/domora-prune-' . bin2hex(random_bytes(4));
        foreach (['sessions', 'logs', 'tmp', 'mail', 'cache'] as $sub) {
            $dir = $this->baseDir . '/' . $sub;
            if (!mkdir($dir, 0755, true) && !is_dir($dir)) {
                $this->fail('Cannot create ' . $dir);
            }
        }
        $this->clock = new Clock(new DateTimeImmutable('2026-12-24T12:00:00Z', new DateTimeZone('UTC')));
    }

    public function tearDown(): void
    {
        if ($this->baseDir !== '' && is_dir($this->baseDir)) {
            $this->removeTree($this->baseDir);
        }
        parent::tearDown();
    }

    public function testLoginAttempts(): void
    {
        $oldId = $this->insertLoginAttempt('2026-11-20 10:00:00');
        $newId = $this->insertLoginAttempt('2026-12-20 10:00:00');

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['login_attempts']);
        $this->assertNull($this->db()->one('SELECT id FROM login_attempts WHERE id = :id', ['id' => $oldId]));
        $this->assertTrue($this->db()->one('SELECT id FROM login_attempts WHERE id = :id', ['id' => $newId]) !== null);
    }

    public function testRateLimits(): void
    {
        $this->db()->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (:b, :w, 1)',
            ['b' => 'old-bucket', 'w' => '2026-12-21 10:00:00']
        );
        $this->db()->run(
            'INSERT INTO rate_limits (bucket, window_start, hits) VALUES (:b, :w, 1)',
            ['b' => 'new-bucket', 'w' => '2026-12-23 10:00:00']
        );

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['rate_limits']);
        $this->assertNull($this->db()->one(
            'SELECT bucket FROM rate_limits WHERE bucket = :b',
            ['b' => 'old-bucket']
        ));
        $this->assertTrue($this->db()->one(
            'SELECT bucket FROM rate_limits WHERE bucket = :b',
            ['b' => 'new-bucket']
        ) !== null);
    }

    public function testSessions(): void
    {
        $old = $this->baseDir . '/sessions/old.sess';
        $new = $this->baseDir . '/sessions/new.sess';
        file_put_contents($old, 'old');
        file_put_contents($new, 'new');
        $now = $this->clock->now()->getTimestamp();
        touch($old, $now - (14 * 3600));
        touch($new, $now - (2 * 3600));

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['sessions']);
        $this->assertFalse(is_file($old));
        $this->assertTrue(is_file($new));
    }

    public function testLogs(): void
    {
        $old = $this->baseDir . '/logs/app-2026-11-01.log';
        $new = $this->baseDir . '/logs/app-2026-12-20.log';
        file_put_contents($old, "{}");
        file_put_contents($new, "{}");
        $now = $this->clock->now()->getTimestamp();
        touch($old, $now - (40 * 86400));
        touch($new, $now - (5 * 86400));

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['logs']);
        $this->assertFalse(is_file($old));
        $this->assertTrue(is_file($new));
    }

    public function testTmpAndOldCacheDirs(): void
    {
        $oldTmp = $this->baseDir . '/tmp/stale.bin';
        $newTmp = $this->baseDir . '/tmp/fresh.bin';
        file_put_contents($oldTmp, 'x');
        file_put_contents($newTmp, 'y');
        $now = $this->clock->now()->getTimestamp();
        touch($oldTmp, $now - (2 * 86400));
        touch($newTmp, $now - 3600);

        $leftover = $this->baseDir . '/cache/pages.old-' . $now . '-abcd';
        mkdir($leftover, 0755, true);
        file_put_contents($leftover . '/x.html', 'cached');

        $counts = $this->prune()->run();
        $this->assertTrue($counts['tmp'] >= 2, 'old tmp file and pages.old-* must be removed');
        $this->assertFalse(is_file($oldTmp));
        $this->assertTrue(is_file($newTmp));
        $this->assertFalse(is_dir($leftover));
    }

    public function testMail(): void
    {
        $old = $this->baseDir . '/mail/old.eml';
        $new = $this->baseDir . '/mail/new.eml';
        file_put_contents($old, 'old');
        file_put_contents($new, 'new');
        $now = $this->clock->now()->getTimestamp();
        touch($old, $now - (10 * 86400));
        touch($new, $now - (2 * 86400));

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['mail']);
        $this->assertFalse(is_file($old));
        $this->assertTrue(is_file($new));
    }

    public function testOrderIp(): void
    {
        $oldId = $this->insertOrder('1000001', 'aaaaaaaa-bbbb-4ccc-8ddd-000000000001', '2026-09-01 10:00:00', '203.0.113.10');
        $newId = $this->insertOrder('1000002', 'aaaaaaaa-bbbb-4ccc-8ddd-000000000002', '2026-12-01 10:00:00', '203.0.113.11');

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['order_ip']);

        $old = $this->db()->one('SELECT ip FROM orders WHERE id = :id', ['id' => $oldId]);
        $new = $this->db()->one('SELECT ip FROM orders WHERE id = :id', ['id' => $newId]);
        $this->assertTrue($old !== null && $old['ip'] === null);
        $this->assertTrue($new !== null && $new['ip'] !== null);
    }

    public function testOrderAnonymize(): void
    {
        $oldId = $this->insertOrder(
            '1000003',
            'aaaaaaaa-bbbb-4ccc-8ddd-000000000003',
            '2020-12-24 10:00:00',
            '203.0.113.12',
            [
                'customer_name' => 'Старо Име',
                'phone' => '0888111222',
                'email' => 'old@example.com',
                'city' => 'София',
                'postal_code' => '1000',
                'address' => 'ул. Тест 1',
                'notes' => 'бележка',
                'admin_note' => 'админ',
            ]
        );
        $newId = $this->insertOrder(
            '1000004',
            'aaaaaaaa-bbbb-4ccc-8ddd-000000000004',
            '2024-12-24 10:00:00',
            '203.0.113.13',
            ['customer_name' => 'Ново Име']
        );
        $alreadyId = $this->insertOrder(
            '1000005',
            'aaaaaaaa-bbbb-4ccc-8ddd-000000000005',
            '2018-01-01 10:00:00',
            null,
            [
                'customer_name' => '[анонимизирано]',
                'anonymized_at' => '2019-01-01 00:00:00',
            ]
        );

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['order_anonymize']);

        $old = $this->db()->one('SELECT * FROM orders WHERE id = :id', ['id' => $oldId]);
        $this->assertTrue($old !== null);
        $this->assertSame('[анонимизирано]', $old['customer_name']);
        $this->assertSame('', $old['phone']);
        $this->assertSame('', $old['email']);
        $this->assertSame('', $old['city']);
        $this->assertSame('', $old['postal_code']);
        $this->assertSame('', $old['address']);
        $this->assertSame('', $old['notes']);
        $this->assertSame('', $old['admin_note']);
        $this->assertTrue($old['anonymized_at'] !== null);
        $this->assertSame(10000, (int) $old['total_cents']);
        $this->assertSame('placed', $old['status']);

        $new = $this->db()->one('SELECT customer_name, anonymized_at FROM orders WHERE id = :id', ['id' => $newId]);
        $this->assertSame('Ново Име', $new['customer_name'] ?? null);
        $this->assertTrue($new !== null && $new['anonymized_at'] === null);

        $already = $this->db()->one('SELECT anonymized_at FROM orders WHERE id = :id', ['id' => $alreadyId]);
        $this->assertSame('2019-01-01 00:00:00', $already['anonymized_at'] ?? null);
    }

    public function testAuditLog(): void
    {
        $oldId = $this->db()->insert(
            'INSERT INTO audit_log (admin_user_id, action, entity, entity_id, summary, ip, created_at)
             VALUES (NULL, \'test\', \'x\', NULL, \'old\', NULL, :c)',
            ['c' => '2023-12-01 10:00:00']
        );
        $newId = $this->db()->insert(
            'INSERT INTO audit_log (admin_user_id, action, entity, entity_id, summary, ip, created_at)
             VALUES (NULL, \'test\', \'x\', NULL, \'new\', NULL, :c)',
            ['c' => '2026-06-01 10:00:00']
        );

        $counts = $this->prune()->run();
        $this->assertSame(1, $counts['audit_log']);
        $this->assertNull($this->db()->one('SELECT id FROM audit_log WHERE id = :id', ['id' => $oldId]));
        $this->assertTrue($this->db()->one('SELECT id FROM audit_log WHERE id = :id', ['id' => $newId]) !== null);
    }

    private function prune(): Prune
    {
        return new Prune(
            $this->db(),
            $this->clock,
            [
                'sessions' => $this->baseDir . '/sessions',
                'logs' => $this->baseDir . '/logs',
                'tmp' => $this->baseDir . '/tmp',
                'mail' => $this->baseDir . '/mail',
                'cache' => $this->baseDir . '/cache',
            ],
            5,
            new Logger($this->baseDir . '/logs'),
        );
    }

    private function insertLoginAttempt(string $createdAt): int
    {
        $packed = inet_pton('203.0.113.1');
        $this->assertTrue($packed !== false);
        return $this->db()->insert(
            'INSERT INTO login_attempts (email, ip, stage, success, created_at)
             VALUES (:e, :ip, \'password\', 0, :c)',
            ['e' => 'a@example.com', 'ip' => $packed, 'c' => $createdAt]
        );
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertOrder(
        string $reference,
        string $requestId,
        string $createdAt,
        ?string $ip,
        array $overrides = [],
    ): int {
        $packed = null;
        if ($ip !== null) {
            $packed = inet_pton($ip);
            $this->assertTrue($packed !== false);
        }

        return $this->db()->insert(
            'INSERT INTO orders (
                reference, request_id, request_hash, status, customer_name, phone, email,
                delivery_method, city, postal_code, address, notes, items_count, total_cents,
                admin_note, shipment_reference, ip, anonymized_at, created_at, updated_at
             ) VALUES (
                :ref, :req, :hash, \'placed\', :name, :phone, :email,
                \'pickup\', :city, :postal, :addr, :notes, 1, 10000,
                :admin, \'\', :ip, :anon, :c, :u
             )',
            [
                'ref' => $reference,
                'req' => $requestId,
                'hash' => hash('sha256', $requestId),
                'name' => (string) ($overrides['customer_name'] ?? 'Име'),
                'phone' => (string) ($overrides['phone'] ?? '0888000000'),
                'email' => (string) ($overrides['email'] ?? 'c@example.com'),
                'city' => (string) ($overrides['city'] ?? 'София'),
                'postal' => (string) ($overrides['postal_code'] ?? '1000'),
                'addr' => (string) ($overrides['address'] ?? 'ул. 1'),
                'notes' => (string) ($overrides['notes'] ?? ''),
                'admin' => (string) ($overrides['admin_note'] ?? ''),
                'ip' => $packed,
                'anon' => $overrides['anonymized_at'] ?? null,
                'c' => $createdAt,
                'u' => $createdAt,
            ]
        );
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
