<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Kernel;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\OrderNotifier;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;
use Tests\Support\FakeOrderNotifier;

final class OrderAdminApiTest extends HttpTestCase
{
    private string $uploadsDir = '';
    private FakeOrderNotifier $notifier;
    private int $placeSeq = 0;

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/order-admin-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seed();
        $this->clock('2026-12-24T12:00:00+00:00');

        $this->notifier = new FakeOrderNotifier();
        $notifier = $this->notifier;
        Kernel::instance()->container()->set(
            OrderNotifier::class,
            static fn (): OrderNotifier => $notifier
        );
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testDefaultListsNewOnly(): void
    {
        $this->actingAsAdmin();
        $this->placeOrder();
        $this->placeOrder(['name' => 'Мария Иванова', 'phone' => '0888111222', 'email' => 'maria@example.com']);
        $third = $this->placeOrder(['name' => 'Петър Георгиев', 'phone' => '0888333444', 'email' => 'petar@example.com']);
        $this->db()->run(
            'UPDATE orders SET status = \'confirmed\' WHERE reference = :r',
            ['r' => $third]
        );

        $default = $this->get('/api/admin/orders')->assertStatus(200)->json()['data'];
        $this->assertSame(2, $default['total'] ?? null);
        $this->assertCount(2, $default['orders'] ?? []);
        foreach ($default['orders'] as $row) {
            $this->assertSame('placed', $row['status'] ?? null);
        }

        $all = $this->get('/api/admin/orders?status=all')->assertStatus(200)->json()['data'];
        $this->assertSame(3, $all['total'] ?? null);
        $this->assertCount(3, $all['orders'] ?? []);
    }

    public function testSearchByReferenceWithHash(): void
    {
        $this->actingAsAdmin();
        $ref = $this->placeOrder();
        $data = $this->get('/api/admin/orders?status=all&q=%23' . $ref)
            ->assertStatus(200)->json()['data'];
        $this->assertSame(1, $data['total'] ?? null);
        $this->assertSame($ref, $data['orders'][0]['reference'] ?? null);
    }

    public function testSearchByPartialPhone(): void
    {
        $this->actingAsAdmin();
        $this->placeOrder(['phone' => '0888 123 456']);
        $this->placeOrder(['name' => 'Друг', 'phone' => '0899123456', 'email' => 'other@example.com']);

        foreach (['0888', '088 8'] as $q) {
            $data = $this->get('/api/admin/orders?status=all&q=' . rawurlencode($q))
                ->assertStatus(200)->json()['data'];
            $this->assertSame(1, $data['total'] ?? null, 'q=' . $q);
            $this->assertSame('0888 123 456', $data['orders'][0]['phone'] ?? null, 'q=' . $q);
        }
    }

    public function testSearchByNameCaseInsensitive(): void
    {
        $this->actingAsAdmin();
        $this->placeOrder(['name' => 'Иван Петров']);
        $data = $this->get('/api/admin/orders?status=all&q=' . rawurlencode('иван'))
            ->assertStatus(200)->json()['data'];
        $this->assertSame(1, $data['total'] ?? null);
        $this->assertSame('Иван Петров', $data['orders'][0]['name'] ?? null);
    }

    public function testSearchByProductName(): void
    {
        $this->actingAsAdmin();
        $this->placeOrder();
        $data = $this->get('/api/admin/orders?status=all&q=' . rawurlencode('покет'))
            ->assertStatus(200)->json()['data'];
        $this->assertSame(1, $data['total'] ?? null);
    }

    public function testDateFilterSofia(): void
    {
        $this->clock('2026-11-30T22:30:00+00:00');
        $this->actingAsAdmin();
        $ref = $this->placeOrder();

        $match = $this->get('/api/admin/orders?status=all&from=2026-12-01&to=2026-12-01')
            ->assertStatus(200)->json()['data'];
        $this->assertSame(1, $match['total'] ?? null);
        $this->assertSame($ref, $match['orders'][0]['reference'] ?? null);

        $miss = $this->get('/api/admin/orders?status=all&from=2026-11-30&to=2026-11-30')
            ->assertStatus(200)->json()['data'];
        $this->assertSame(0, $miss['total'] ?? null);
    }

    public function testPaginationClamp(): void
    {
        $this->actingAsAdmin();
        for ($i = 0; $i < 25; $i++) {
            $this->placeOrder([
                'name' => 'Клиент ' . $i,
                'phone' => sprintf('0888%06d', $i),
                'email' => 'c' . $i . '@example.com',
            ]);
        }

        $data = $this->get('/api/admin/orders?status=all&page=5')
            ->assertStatus(200)->json()['data'];
        $this->assertSame(25, $data['total'] ?? null);
        $this->assertSame(2, $data['page'] ?? null);
        $this->assertSame(20, $data['pageSize'] ?? null);
        $this->assertCount(5, $data['orders'] ?? []);
    }

    public function testUpdateWritesEvents(): void
    {
        $this->actingAsAdmin();
        $ref = $this->placeOrder();
        $id = (int) $this->db()->scalar(
            'SELECT id FROM orders WHERE reference = :r',
            ['r' => $ref]
        );
        $detail = $this->get('/api/admin/orders/' . $id)->assertStatus(200)->json()['data'];
        $updatedAt = (string) ($detail['updatedAt'] ?? '');

        $response = $this->postJson('/api/admin/orders/' . $id, [
            'status' => 'confirmed',
            'adminNote' => 'Обадихме се',
            'shipmentReference' => '',
            'updatedAt' => $updatedAt,
        ]);
        $response->assertStatus(200);
        $data = $response->json()['data'];
        $this->assertSame('confirmed', $data['status'] ?? null);
        $this->assertSame('Обадихме се', $data['adminNote'] ?? null);

        $events = $data['events'] ?? [];
        $types = array_map(static fn (array $e): string => (string) $e['type'], $events);
        $this->assertTrue(in_array('status', $types, true));
        $this->assertTrue(in_array('note', $types, true));

        $statusEvent = null;
        foreach ($events as $event) {
            if (($event['type'] ?? '') === 'status') {
                $statusEvent = $event;
                break;
            }
        }
        $this->assertTrue($statusEvent !== null);
        $this->assertSame('placed', $statusEvent['fromStatus'] ?? null);
        $this->assertSame('confirmed', $statusEvent['toStatus'] ?? null);
        $this->assertSame('Админ', $statusEvent['adminName'] ?? null);

        $audit = $this->db()->one(
            'SELECT * FROM audit_log WHERE action = \'order_update\' AND entity_id = :id ORDER BY id DESC LIMIT 1',
            ['id' => $id]
        );
        $this->assertTrue($audit !== null);
        $this->assertSame('Поръчка #' . $ref . ': Нова → Потвърдена', $audit['summary'] ?? null);
    }

    public function testStaleIs409(): void
    {
        $this->actingAsAdmin();
        $ref = $this->placeOrder();
        $id = (int) $this->db()->scalar(
            'SELECT id FROM orders WHERE reference = :r',
            ['r' => $ref]
        );

        $response = $this->postJson('/api/admin/orders/' . $id, [
            'status' => 'confirmed',
            'adminNote' => '',
            'shipmentReference' => '',
            'updatedAt' => '2000-01-01 00:00:00',
        ]);
        $response->assertStatus(409);
        $this->assertSame('conflict', $response->json()['code'] ?? null);
        $this->assertSame(
            'Записът е променен от друг потребител. Презаредете и опитайте отново.',
            $response->json()['error'] ?? null
        );
    }

    public function testAnonymizedListed(): void
    {
        $this->actingAsAdmin();
        $ref = $this->placeOrder();
        $now = (new Clock())->nowDb();
        $this->db()->run(
            'UPDATE orders SET
                anonymized_at = :at,
                customer_name = \'\',
                phone = \'\',
                email = \'\',
                city = \'\',
                postal_code = \'\',
                address = \'\',
                notes = \'\'
             WHERE reference = :r',
            ['at' => $now, 'r' => $ref]
        );

        $data = $this->get('/api/admin/orders?status=all&q=' . $ref)
            ->assertStatus(200)->json()['data'];
        $this->assertSame(1, $data['total'] ?? null);
        $this->assertSame('[анонимизирано]', $data['orders'][0]['name'] ?? null);
        $this->assertSame('', $data['orders'][0]['phone'] ?? null);
        $this->assertSame('', $data['orders'][0]['email'] ?? null);
        $this->assertSame($ref, $data['orders'][0]['reference'] ?? null);
    }

    public function testGuest401(): void
    {
        $response = $this->get('/api/admin/orders');
        $response->assertStatus(401);
        $this->assertSame('auth', $response->json()['code'] ?? null);
    }

    public function testCsrf403(): void
    {
        $this->actingAsAdmin();
        $ref = $this->placeOrder();
        $id = (int) $this->db()->scalar(
            'SELECT id FROM orders WHERE reference = :r',
            ['r' => $ref]
        );
        $response = $this->withoutCsrf()->postJson('/api/admin/orders/' . $id, [
            'status' => 'confirmed',
            'adminNote' => '',
            'shipmentReference' => '',
            'updatedAt' => '2000-01-01 00:00:00',
        ]);
        $response->assertStatus(403);
        $this->assertSame('csrf', $response->json()['code'] ?? null);
    }

    /** @param array<string, mixed> $overrides */
    private function placeOrder(array $overrides = []): string
    {
        $this->db()->run('DELETE FROM rate_limits');
        $this->placeSeq++;
        $payload = array_merge([
            'name' => 'Иван Петров',
            'phone' => '0888123456',
            'email' => 'ivan@example.com',
            'deliveryMethod' => 'delivery',
            'city' => 'София',
            'postalCode' => '1000',
            'address' => 'ул. Витоша 1',
            'notes' => '',
            'acknowledged' => true,
            'items' => [
                ['slug' => 'pocket', 'size' => '160/200', 'quantity' => 2],
            ],
            'quotedTotalCents' => 89850,
            'requestId' => sprintf('aaaaaaaa-bbbb-4ccc-8ddd-%012d', $this->placeSeq),
        ], $overrides);

        $response = $this->postJson('/api/orders', $payload, [
            'Origin' => $this->appOrigin(),
        ]);
        $response->assertStatus(200);
        $ref = (string) ($response->json()['data']['reference'] ?? '');
        $this->assertTrue((bool) preg_match('/^\d{7}$/', $ref));
        return $ref;
    }

    private function seed(): void
    {
        $db = $this->db();
        $clock = new Clock();
        $images = new SeedImages(
            $db,
            $clock,
            $this->uploadsDir,
            APP_ROOT . '/demo/assets/images'
        );
        (new DemoSeeder(
            $db,
            $clock,
            $images,
            $this->uploadsDir,
            APP_ROOT . '/database/seed/demo-catalog.json',
            APP_ROOT . '/database/seed/demo-extras.php'
        ))->run(true);
        (new CatalogRepository($db))->reindexSearchText();
        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
        $registry = require APP_ROOT . '/app/Content/registry.php';
        $content = new Content(new \App\Models\ContentRepository($db), $registry);
        Kernel::instance()->container()->set(
            Content::class,
            static fn (): Content => $content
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
