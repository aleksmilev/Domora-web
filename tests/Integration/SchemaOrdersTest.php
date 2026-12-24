<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Testing\DatabaseTestCase;
use PDOException;

final class SchemaOrdersTest extends DatabaseTestCase
{
    public function testReferenceUnique(): void
    {
        $this->insertOrder('1234567', '11111111-1111-4111-8111-111111111111');

        $this->assertThrows(PDOException::class, function (): void {
            $this->insertOrder('1234567', '22222222-2222-4222-8222-222222222222');
        });
    }

    public function testRequestIdUnique(): void
    {
        $requestId = '33333333-3333-4333-8333-333333333333';
        $this->insertOrder('2345678', $requestId);

        $this->assertThrows(PDOException::class, function () use ($requestId): void {
            $this->insertOrder('3456789', $requestId);
        });
    }

    public function testItemsCascade(): void
    {
        $orderId = $this->insertOrder('4567890', '44444444-4444-4444-8444-444444444444');
        $this->db()->run(
            'INSERT INTO order_items (
                order_id, product_slug, name, code, quantity, unit_price_cents, regular_price_cents, sort_order
             ) VALUES (:o, \'pocket\', \'Pocket\', \'DM-MAT-024\', 1, 10000, 10000, 0)',
            ['o' => $orderId]
        );
        $this->db()->run(
            'INSERT INTO order_events (order_id, type, to_status, created_at)
             VALUES (:o, \'created\', \'placed\', \'2026-12-24 10:00:00\')',
            ['o' => $orderId]
        );

        $this->db()->run('DELETE FROM orders WHERE id = :id', ['id' => $orderId]);

        $this->assertSame(0, (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM order_items WHERE order_id = :id',
            ['id' => $orderId]
        ));
        $this->assertSame(0, (int) $this->db()->scalar(
            'SELECT COUNT(*) FROM order_events WHERE order_id = :id',
            ['id' => $orderId]
        ));
    }

    public function testSettingsRejectsInvalidJson(): void
    {
        $this->assertThrows(PDOException::class, function (): void {
            $this->db()->run(
                'INSERT INTO settings (`key`, value, updated_at) VALUES (:k, :v, :at)',
                ['k' => 'bad.json', 'v' => '{bad', 'at' => '2026-12-24 10:00:00']
            );
        });
    }

    private function insertOrder(string $reference, string $requestId): int
    {
        $now = '2026-12-24 10:00:00';
        return $this->db()->insert(
            'INSERT INTO orders (
                reference, request_id, request_hash, customer_name, phone, email,
                delivery_method, items_count, total_cents, created_at, updated_at
             ) VALUES (
                :ref, :req, :hash, \'Test\', \'0888123456\', \'t@example.com\',
                \'pickup\', 1, 10000, :c, :u
             )',
            [
                'ref' => $reference,
                'req' => $requestId,
                'hash' => str_repeat('a', 64),
                'c' => $now,
                'u' => $now,
            ]
        );
    }
}
