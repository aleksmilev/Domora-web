<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\CatalogRepository;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class LegalTextsTest extends HttpTestCase
{
    private string $uploadsDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/info-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }
        $this->seed();
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testNoObsoleteClaims(): void
    {
        $obsolete = [
            'информационен характер',
            'не приема плащания онлайн',
            'не сключва договори',
            'няма потребителски профили, количка',
            'не изисква потребителски профили',
            'не обработва онлайн плащания',
            'JavaScript в браузъра',
            'демонстрацион',
            'фиктивни',
            'проект за информационна страница',
        ];
        foreach (['privacy', 'terms', 'payments'] as $page) {
            $body = $this->get('/' . $page)->assertStatus(200)->body();
            foreach ($obsolete as $phrase) {
                $this->assertStringNotContains($phrase, $body, "/{$page} still says: {$phrase}");
            }
        }
    }

    public function testRequiredPrivacyFacts(): void
    {
        $body = $this->get('/privacy')->assertStatus(200)->body();
        foreach (['localStorage', 'domora_admin', 'КЗЛД', '90 дни', '5 години', 'чл. 6'] as $needle) {
            $this->assertStringContains($needle, $body);
        }
        $this->assertSame(8, substr_count($this->article($body), '<h2>'), 'privacy has 8 sections');
    }

    public function testPrivacyShowsSharedContactValues(): void
    {
        $this->db()->run(
            "INSERT INTO content_blocks (`key`, value, updated_at) VALUES ('shared.email', 'law@domora.example', NOW())"
        );
        $this->assertStringContains('Имейл: law@domora.example', $this->get('/privacy')->body());
        $this->assertStringContains('Имейл: law@domora.example', $this->get('/terms')->body());
        $this->assertStringContains('Фирма и ЕИК: Домора Мебели ЕООД, ЕИК 000000000', $this->get('/terms')->body());
    }

    public function testTermsDescribeOrderRequests(): void
    {
        $body = $this->get('/terms')->assertStatus(200)->body();
        $this->assertSame(9, substr_count($this->article($body), '<h2>'), 'terms has 9 sections');
        foreach (['14-дневен срок', 'потвърждение', 'Закона за защита на потребителите'] as $needle) {
            $this->assertStringContains($needle, $body);
        }
        foreach (['/payments', '/delivery', '/returns', '/privacy'] as $href) {
            $this->assertStringContains('href="' . $href . '"', $body);
        }
    }

    public function testPaymentsMentionOnlineOrdersAndNoCardData(): void
    {
        $body = $this->get('/payments')->assertStatus(200)->body();
        $this->assertStringContains('Поръчки можете да изпращате онлайн, без регистрация', $body);
        $this->assertStringContains('данни за банкова карта', $body);
    }

    private function article(string $body): string
    {
        if (!preg_match('#<article class="info-copy">(.*?)</article>#s', $body, $m)) {
            $this->fail('info-copy article not found');
        }
        return $m[1];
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
        \App\Core\Kernel::instance()->container()->set(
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
