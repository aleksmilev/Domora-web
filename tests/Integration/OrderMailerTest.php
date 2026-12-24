<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\View;
use App\Models\ContentRepository;
use App\Services\Content;
use App\Services\OrderMailer;
use App\Testing\DatabaseTestCase;

final class OrderMailerTest extends DatabaseTestCase
{
    private string $mailDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->mailDir = (string) config('paths.storage') . '/mail-test-' . bin2hex(random_bytes(4));
        mkdir($this->mailDir . '/mail', 0755, true);
        Config::instance()->set('mail.transport', 'file');
        Config::instance()->set('mail.from', 'noreply@domora.example');
        Config::instance()->set('mail.from_name', 'Домора');
        Config::instance()->set('mail.orders_to', 'orders@domora.example');
    }

    public function tearDown(): void
    {
        if ($this->mailDir !== '' && is_dir($this->mailDir)) {
            $this->removeTree($this->mailDir);
        }
        parent::tearDown();
    }

    public function testCustomerBody(): void
    {
        $mailer = $this->orderMailer();
        $order = $this->sampleOrder();
        $items = $this->sampleItems();
        $this->assertTrue($mailer->sendCustomer($order, $items));

        $raw = $this->latestEml();
        $body = $this->decodeBody($raw);
        $this->assertStringContains('#7654321', $body);
        $this->assertStringContains('Матрак с покет пружини', $body);
        $this->assertStringContains('160 × 200 см', $body);
        $this->assertStringContains('898,50', $body);
    }

    public function testShopReplyToCustomer(): void
    {
        $mailer = $this->orderMailer();
        $order = $this->sampleOrder();
        $this->assertTrue($mailer->sendShop($order, $this->sampleItems()));

        $raw = $this->latestEml();
        $this->assertTrue(
            (bool) preg_match('/^Reply-To:\s*ivan@example\.com\s*$/mi', $raw),
            'shop email must Reply-To the customer'
        );
    }

    private function orderMailer(): OrderMailer
    {
        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
        $registry = require APP_ROOT . '/app/Content/registry.php';
        $content = new Content(new ContentRepository($this->db()), $registry);
        $coreMailer = new Mailer(
            [
                'from' => (string) config('mail.from'),
                'from_name' => (string) config('mail.from_name'),
                'orders_to' => (string) config('mail.orders_to'),
                'transport' => 'file',
            ],
            $this->mailDir,
            new Logger((string) config('paths.storage') . '/logs')
        );
        return new OrderMailer(
            $coreMailer,
            new View(APP_ROOT . '/app/Views'),
            $content
        );
    }

    /** @return array<string, mixed> */
    private function sampleOrder(): array
    {
        return [
            'id' => 1,
            'reference' => '7654321',
            'customer_name' => 'Иван Петров',
            'phone' => '0888123456',
            'email' => 'ivan@example.com',
            'delivery_method' => 'delivery',
            'city' => 'София',
            'postal_code' => '1000',
            'address' => 'ул. Витоша 1',
            'notes' => '',
            'total_cents' => 89850,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function sampleItems(): array
    {
        return [[
            'product_id' => 1,
            'variant_id' => 1,
            'product_slug' => 'pocket',
            'name' => 'Матрак с покет пружини и мемори пяна, 24 см',
            'code' => 'DM-MAT-024',
            'size' => '160/200',
            'quantity' => 2,
            'unit_price_cents' => 44925,
            'regular_price_cents' => 59900,
            'image_path' => null,
        ]];
    }

    private function latestEml(): string
    {
        $files = glob($this->mailDir . '/mail/*.eml') ?: [];
        $this->assertTrue($files !== [], 'expected an .eml file');
        usort($files, static fn (string $a, string $b): int => filemtime($a) <=> filemtime($b));
        return (string) file_get_contents($files[array_key_last($files)]);
    }

    private function decodeBody(string $raw): string
    {
        $parts = preg_split("/\r\n\r\n|\n\n/", $raw, 2);
        $this->assertTrue(is_array($parts) && count($parts) === 2, 'eml missing body');
        $decoded = base64_decode(preg_replace('/\s+/', '', $parts[1]) ?? '', true);
        $this->assertTrue($decoded !== false, 'body is not valid base64');
        return $decoded;
    }

    private function removeTree(string $dir): void
    {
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
