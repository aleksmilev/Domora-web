<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Logger;
use App\Services\Images\ImageCleanup;
use App\Services\Images\ImageStore;
use App\Testing\DatabaseTestCase;
use DateTimeImmutable;
use DateTimeZone;

final class ImageCleanupTest extends DatabaseTestCase
{
    private string $baseDir = '';

    private string $uploadsDir = '';

    private string $logDir = '';

    private Clock $clock;

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $this->baseDir = sys_get_temp_dir() . '/domora-cleanup-' . bin2hex(random_bytes(4));
        $this->uploadsDir = $this->baseDir . '/uploads';
        $this->logDir = $this->baseDir . '/logs';
        if (!mkdir($this->uploadsDir, 0755, true) || !mkdir($this->logDir, 0755, true)) {
            $this->fail('Cannot create temp dirs');
        }
        file_put_contents($this->uploadsDir . '/.htaccess', "Require all denied\n");

        $this->clock = new Clock(new DateTimeImmutable('2026-06-15T12:00:00Z', new DateTimeZone('UTC')));
    }

    public function tearDown(): void
    {
        if ($this->baseDir !== '' && is_dir($this->baseDir)) {
            $this->removeTree($this->baseDir);
        }
        parent::tearDown();
    }

    public function testUnusedOldRowDeleted(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $result = $this->cleanup()->run(false);
        $this->assertSame(1, $result['rows']);
        $this->assertSame(2, $result['files']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) === null);
        $this->assertFalse(is_file($this->uploadsDir . '/' . $img['path']));
        $this->assertFalse(is_file($this->uploadsDir . '/' . $img['thumb_path']));
        $this->assertTrue(is_file($this->uploadsDir . '/.htaccess'));
    }

    public function testRecentUnusedKept(): void
    {
        $img = $this->createImageFilePair('2026-06-15 11:00:00'); // 1 hour ago
        $result = $this->cleanup()->run(false);
        $this->assertSame(0, $result['rows']);
        $this->assertSame(0, $result['files']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) !== null);
        $this->assertTrue(is_file($this->uploadsDir . '/' . $img['path']));
    }

    public function testUsedByProductKept(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $productId = $this->insertProduct();
        $this->db()->run(
            'INSERT INTO product_images (product_id, image_id, role, alt, sort_order)
             VALUES (:p, :i, \'main\', \'\', 0)',
            ['p' => $productId, 'i' => $img['id']]
        );

        $result = $this->cleanup()->run(false);
        $this->assertSame(0, $result['rows']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) !== null);
    }

    public function testUsedByContentKept(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $this->db()->run(
            'INSERT INTO content_images (`key`, image_id, alt, updated_at, updated_by)
             VALUES (\'home.hero\', :i, \'\', :at, NULL)',
            ['i' => $img['id'], 'at' => '2026-06-15 12:00:00']
        );

        $result = $this->cleanup()->run(false);
        $this->assertSame(0, $result['rows']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) !== null);
    }

    public function testUsedByRecentOrderKept(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $this->insertOrderWithImage('2026-01-01 00:00:00', $img['thumb_path']);

        $result = $this->cleanup()->run(false);
        $this->assertSame(0, $result['rows']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) !== null);
        $this->assertTrue(is_file($this->uploadsDir . '/' . $img['path']));
    }

    public function testOrderOlderThanTwoYearsDoesNotProtect(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $this->insertOrderWithImage('2024-01-01 00:00:00', $img['thumb_path']);

        $result = $this->cleanup()->run(false);
        $this->assertSame(1, $result['rows']);
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) === null);
    }

    public function testStrayFileDeleted(): void
    {
        $hex = bin2hex(random_bytes(16));
        $folder = substr($hex, 0, 2);
        $rel = $folder . '/' . $hex . '.webp';
        $dir = $this->uploadsDir . '/' . $folder;
        mkdir($dir, 0755, true);
        $full = $this->uploadsDir . '/' . $rel;
        file_put_contents($full, 'x');
        touch($full, (new DateTimeImmutable('2026-06-14 10:00:00', new DateTimeZone('UTC')))->getTimestamp());

        $result = $this->cleanup()->run(false);
        $this->assertSame(0, $result['rows']);
        $this->assertSame(1, $result['files']);
        $this->assertFalse(is_file($full));
        $this->assertTrue(is_file($this->uploadsDir . '/.htaccess'));
    }

    public function testDryRunDeletesNothing(): void
    {
        $img = $this->createImageFilePair('2026-06-14 10:00:00');
        $hex = bin2hex(random_bytes(16));
        $folder = substr($hex, 0, 2);
        $rel = $folder . '/' . $hex . '.webp';
        mkdir($this->uploadsDir . '/' . $folder, 0755, true);
        $full = $this->uploadsDir . '/' . $rel;
        file_put_contents($full, 'y');
        touch($full, (new DateTimeImmutable('2026-06-14 10:00:00', new DateTimeZone('UTC')))->getTimestamp());

        $result = $this->cleanup()->run(true);
        $this->assertSame(1, $result['rows']);
        $this->assertSame(3, $result['files']); // 2 from image + 1 stray
        $this->assertTrue($this->db()->one('SELECT id FROM images WHERE id = :id', ['id' => $img['id']]) !== null);
        $this->assertTrue(is_file($this->uploadsDir . '/' . $img['path']));
        $this->assertTrue(is_file($full));
    }

    private function cleanup(): ImageCleanup
    {
        return new ImageCleanup(
            $this->db(),
            new ImageStore($this->uploadsDir),
            $this->clock,
            new Logger($this->logDir),
        );
    }

    /**
     * @return array{id: int, path: string, thumb_path: string}
     */
    private function createImageFilePair(string $createdAt): array
    {
        $hex = bin2hex(random_bytes(16));
        $folder = substr($hex, 0, 2);
        $path = $folder . '/' . $hex . '.webp';
        $thumb = $folder . '/' . $hex . '-480.webp';
        $dir = $this->uploadsDir . '/' . $folder;
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->uploadsDir . '/' . $path, 'large');
        file_put_contents($this->uploadsDir . '/' . $thumb, 'thumb');
        $mtime = (new DateTimeImmutable($createdAt, new DateTimeZone('UTC')))->getTimestamp();
        touch($this->uploadsDir . '/' . $path, $mtime);
        touch($this->uploadsDir . '/' . $thumb, $mtime);

        $id = $this->db()->insert(
            'INSERT INTO images (
                path, thumb_path, width, height, thumb_width, thumb_height,
                bytes, mime, is_cutout, created_at
             ) VALUES (
                :path, :thumb, 100, 80, 50, 40, 5, \'image/webp\', 0, :at
             )',
            [
                'path' => $path,
                'thumb' => $thumb,
                'at' => $createdAt,
            ]
        );

        return ['id' => $id, 'path' => $path, 'thumb_path' => $thumb];
    }

    private function insertProduct(): int
    {
        $now = '2026-06-15 12:00:00';
        return $this->db()->insert(
            'INSERT INTO products (
                slug, code, name, info, description, primary_category_id,
                type_code, firmness_code, height_code, default_size, made_to_order,
                archived_at, created_at, updated_at, search_text
             ) VALUES (
                :slug, :code, :name, \'\', \'\', NULL,
                NULL, NULL, NULL, NULL, 0,
                NULL, :created, :updated, \'\'
             )',
            [
                'slug' => 'cleanup-prod-' . bin2hex(random_bytes(3)),
                'code' => 'CL-' . bin2hex(random_bytes(2)),
                'name' => 'Cleanup Product',
                'created' => $now,
                'updated' => $now,
            ]
        );
    }

    private function insertOrderWithImage(string $createdAt, string $imagePath): void
    {
        $orderId = $this->db()->insert(
            'INSERT INTO orders (
                reference, request_id, request_hash, status,
                customer_name, phone, email, delivery_method,
                city, postal_code, address, notes,
                items_count, total_cents, admin_note, shipment_reference,
                ip, anonymized_at, created_at, updated_at
             ) VALUES (
                :ref, :rid, :hash, \'placed\',
                \'Test\', \'0888123456\', \'t@example.test\', \'pickup\',
                \'\', \'\', \'\', \'\',
                1, 1000, \'\', \'\',
                NULL, NULL, :created, :updated
             )',
            [
                'ref' => (string) random_int(1000000, 9999999),
                'rid' => sprintf(
                    '%08x-%04x-%04x-%04x-%012x',
                    random_int(0, 0xffffffff),
                    random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0xffffffffffff)
                ),
                'hash' => hash('sha256', random_bytes(16)),
                'created' => $createdAt,
                'updated' => $createdAt,
            ]
        );

        $this->db()->run(
            'INSERT INTO order_items (
                order_id, product_id, variant_id, product_slug, name, code, size,
                quantity, unit_price_cents, regular_price_cents, image_path, sort_order
             ) VALUES (
                :oid, NULL, NULL, \'x\', \'Item\', \'C\', NULL,
                1, 1000, 1000, :img, 0
             )',
            ['oid' => $orderId, 'img' => $imagePath]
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
