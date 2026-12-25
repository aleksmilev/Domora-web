<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Kernel;
use App\Models\CatalogRepository;
use App\Models\OrderRepository;
use App\Services\Content;
use App\Services\OrderNotifier;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;
use Tests\Support\FakeOrderNotifier;

final class OrderPlacementTest extends HttpTestCase
{
    private string $uploadsDir = '';
    private FakeOrderNotifier $notifier;

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/order-place-' . bin2hex(random_bytes(4));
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

    public function testPlacesOrder(): void
    {
        $response = $this->place($this->validPayload());
        $response->assertStatus(200);
        $ref = $response->json()['data']['reference'] ?? '';
        $this->assertTrue((bool) preg_match('/^\d{7}$/', (string) $ref), 'reference must be 7 digits');

        $order = $this->db()->one('SELECT * FROM orders WHERE reference = :r', ['r' => $ref]);
        $this->assertTrue($order !== null, 'order row missing');
        $this->assertSame(89850, (int) $order['total_cents']);
        $this->assertSame(2, (int) $order['items_count']);
        $this->assertSame('placed', $order['status']);

        $items = $this->db()->all('SELECT * FROM order_items WHERE order_id = :id', ['id' => $order['id']]);
        $this->assertCount(1, $items);
        $this->assertTrue((string) $items[0]['name'] !== '', 'item name snapshot missing');
        $this->assertTrue((string) $items[0]['code'] !== '', 'item code snapshot missing');

        $events = $this->db()->all('SELECT * FROM order_events WHERE order_id = :id', ['id' => $order['id']]);
        $this->assertCount(1, $events);
        $this->assertSame('created', $events[0]['type']);

        $this->assertSame(2, $this->notifier->count());
    }

    public function testSameRequestIdReturnsSameReference(): void
    {
        $payload = $this->validPayload();
        $first = $this->place($payload)->assertStatus(200)->json()['data']['reference'] ?? null;
        $second = $this->place($payload)->assertStatus(200)->json()['data']['reference'] ?? null;
        $this->assertSame($first, $second);
        $this->assertSame(1, (int) $this->db()->scalar('SELECT COUNT(*) FROM orders'));
        $this->assertSame(2, $this->notifier->count());
    }

    public function testSameRequestIdDifferentPayloadIs409(): void
    {
        $payload = $this->validPayload();
        $this->place($payload)->assertStatus(200);
        $payload['phone'] = '0888111222';
        $response = $this->place($payload);
        $response->assertStatus(409);
        $this->assertSame('duplicate_request', $response->json()['code'] ?? null);
    }

    public function testPriceChangedReturns409WithQuote(): void
    {
        $payload = $this->validPayload();
        $payload['quotedTotalCents'] = 89000;
        $response = $this->place($payload);
        $response->assertStatus(409);
        $this->assertSame('price_changed', $response->json()['code'] ?? null);
        $this->assertSame(89850, $response->json()['data']['quote']['totalCents'] ?? null);
        $this->assertSame(0, (int) $this->db()->scalar('SELECT COUNT(*) FROM orders'));
    }

    public function testArchivedItemIs422(): void
    {
        $this->db()->run(
            'UPDATE products SET archived_at = :at WHERE slug = :slug',
            ['at' => (new Clock())->nowDb(), 'slug' => 'pocket']
        );
        $response = $this->place($this->validPayload());
        $response->assertStatus(422);
        $this->assertSame('item_unavailable', $response->json()['code'] ?? null);
        $this->assertSame('pocket', $response->json()['data']['quote']['unavailable'][0]['slug'] ?? null);
    }

    public function testPickupClearsAddress(): void
    {
        $payload = $this->validPayload();
        $payload['deliveryMethod'] = 'pickup';
        $payload['city'] = 'София';
        $payload['address'] = 'ул. Тест 1';
        $payload['postalCode'] = '1000';
        $ref = $this->place($payload)->assertStatus(200)->json()['data']['reference'] ?? null;
        $order = $this->db()->one('SELECT * FROM orders WHERE reference = :r', ['r' => $ref]);
        $this->assertTrue($order !== null, 'order row missing');
        $this->assertSame('', (string) $order['address']);
        $this->assertSame('', (string) $order['city']);
        $this->assertSame('', (string) $order['postal_code']);
    }

    public function testDeliveryRequiresCity(): void
    {
        $payload = $this->validPayload();
        $payload['city'] = '';
        $response = $this->place($payload);
        $response->assertStatus(422);
        $this->assertSame('city', $response->json()['field'] ?? null);
    }

    public function testAcknowledgeRequired(): void
    {
        $payload = $this->validPayload();
        $payload['acknowledged'] = false;
        $response = $this->place($payload);
        $response->assertStatus(422);
        $this->assertSame('acknowledged', $response->json()['field'] ?? null);
    }

    public function testHoneypot(): void
    {
        $payload = $this->validPayload();
        $payload['website'] = 'x';
        $response = $this->place($payload);
        $response->assertStatus(200);
        $ref = $response->json()['data']['reference'] ?? '';
        $this->assertTrue((bool) preg_match('/^\d{7}$/', (string) $ref));
        $this->assertSame(0, (int) $this->db()->scalar('SELECT COUNT(*) FROM orders'));
        $this->assertSame(0, $this->notifier->count());
    }

    public function testRateLimit(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $payload = $this->validPayload();
            $payload['requestId'] = $this->uuid($i + 1);
            $this->place($payload)->assertStatus(200);
        }
        $payload = $this->validPayload();
        $payload['requestId'] = $this->uuid(99);
        $this->place($payload)->assertStatus(429);
    }

    public function testRetryOfPlacedOrderIsNotRateLimited(): void
    {
        $first = null;
        for ($i = 0; $i < 5; $i++) {
            $payload = $this->validPayload();
            $payload['requestId'] = $this->uuid($i + 1);
            $response = $this->place($payload);
            $response->assertStatus(200);
            $first ??= ['payload' => $payload, 'ref' => $response->json()['data']['reference'] ?? ''];
        }
        // The limit is used up, but resending an order that already went through
        // still returns its reference.
        $retry = $this->place($first['payload']);
        $retry->assertStatus(200);
        $this->assertSame($first['ref'], $retry->json()['data']['reference'] ?? null);
    }

    public function testReferenceCollisionRetries(): void
    {
        $now = (new Clock())->nowDb();
        $this->db()->run(
            'INSERT INTO orders (
                reference, request_id, request_hash, status, customer_name, phone, email,
                delivery_method, city, postal_code, address, notes, items_count, total_cents,
                created_at, updated_at
             ) VALUES (
                :ref, :rid, :hash, \'placed\', \'X\', \'0888000000\', \'x@y.z\',
                \'pickup\', \'\', \'\', \'\', \'\', 1, 100,
                :c, :u
             )',
            [
                'ref' => '1234567',
                'rid' => '00000000-0000-4000-8000-000000000099',
                'hash' => str_repeat('a', 64),
                'c' => $now,
                'u' => $now,
            ]
        );

        $refs = [1234567, 7654321];
        $gen = static function () use (&$refs): int {
            $next = array_shift($refs);
            return $next ?? random_int(1000000, 9999999);
        };
        $repo = new OrderRepository($this->db(), new Clock(), $gen);
        Kernel::instance()->container()->set(
            OrderRepository::class,
            static fn (): OrderRepository => $repo
        );

        $payload = $this->validPayload();
        $payload['requestId'] = $this->uuid(42);
        $ref = $this->place($payload)->assertStatus(200)->json()['data']['reference'] ?? null;
        $this->assertSame('7654321', $ref);
    }

    public function testNoPersonalDataInLog(): void
    {
        $payload = $this->validPayload();
        $email = (string) $payload['email'];
        $phone = (string) $payload['phone'];
        $this->place($payload)->assertStatus(200);

        $logFile = config('paths.storage') . '/logs/app-' . gmdate('Y-m-d') . '.log';
        $this->assertTrue(is_file($logFile), 'expected log file');
        $contents = (string) file_get_contents($logFile);
        $this->assertStringNotContains($email, $contents);
        $this->assertStringNotContains($phone, $contents);
    }

    /** @param array<string, mixed> $payload */
    private function place(array $payload): \App\Testing\TestResponse
    {
        return $this->postJson('/api/orders', $payload, [
            'Origin' => $this->appOrigin(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validPayload(): array
    {
        return [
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
            'requestId' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
        ];
    }

    private function uuid(int $n): string
    {
        return sprintf('aaaaaaaa-bbbb-4ccc-8ddd-%012d', $n);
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
