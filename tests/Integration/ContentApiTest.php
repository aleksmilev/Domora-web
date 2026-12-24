<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Config;
use App\Core\Kernel;
use App\Models\CatalogRepository;
use App\Services\CacheInvalidator;
use App\Services\Content;
use App\Services\Seed\DemoSeeder;
use App\Services\Seed\SeedImages;
use App\Testing\HttpTestCase;

final class ContentApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    private SpyCacheInvalidator $purgeSpy;

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = (string) config('paths.uploads', APP_ROOT . '/public/uploads');
        $this->uploadsDir = $base . '/content-api-' . bin2hex(random_bytes(4));
        if (!mkdir($this->uploadsDir, 0755, true) && !is_dir($this->uploadsDir)) {
            $this->fail('Cannot create uploads dir: ' . $this->uploadsDir);
        }

        $this->purgeSpy = new SpyCacheInvalidator();
        Kernel::instance()->container()->set(
            CacheInvalidator::class,
            fn (): CacheInvalidator => $this->purgeSpy
        );

        $this->seed();
        // After seed timestamps: upserts must get a newer updated_at so version advances.
        $this->clock('2099-01-01T12:00:00+00:00');
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir($this->uploadsDir)) {
            $this->removeTree($this->uploadsDir);
        }
        parent::tearDown();
    }

    public function testGetHeroGroup(): void
    {
        $this->actingAsAdmin();
        $response = $this->get('/api/admin/content/groups/home.hero');
        $response->assertStatus(200);
        $data = $response->json()['data'] ?? null;
        $this->assertTrue(is_array($data));
        $this->assertSame('home.hero', $data['id'] ?? null);
        $this->assertSame('Основен банер', $data['title'] ?? null);
        $this->assertFalse((bool) ($data['wide'] ?? true));
        $this->assertTrue(isset($data['version']));

        $keys = [];
        foreach ($data['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                $keys[] = $field['key'] ?? null;
            }
        }
        $this->assertSame(
            ['home.promo.date', 'home.promo.title', 'home.promo.description', 'home.promo.cta'],
            $keys
        );

        $this->assertTrue(is_array($data['images'] ?? null));
        $this->assertCount(1, $data['images']);
        $image = $data['images'][0];
        $this->assertSame('home.hero', $image['key'] ?? null);
        $this->assertTrue(is_array($image['image'] ?? null));
        $this->assertTrue(str_starts_with((string) ($image['image']['url'] ?? ''), '/uploads/'));
    }

    public function testSaveAndRead(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $version = (string) $get['version'];
        $values = [];
        foreach ($get['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                $values[$field['key']] = $field['value'];
            }
        }
        $values['home.promo.title'] = 'Нова промоция за тест';

        $save = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $version,
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $save->assertStatus(200);
        $this->assertTrue(($save->json()['ok'] ?? false) === true);

        $home = $this->get('/')->assertStatus(200)->body();
        $this->assertStringContains('Нова промоция за тест', $home);
    }

    public function testRequired(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.title'] = '';

        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $response->assertStatus(422);
        $json = $response->json();
        $this->assertSame('home.promo.title', $json['field'] ?? null);
        $this->assertSame('Попълнете „Заглавие“.', $json['error'] ?? null);
    }

    public function testTooLong(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.title'] = str_repeat('а', 601);

        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $response->assertStatus(422);
        $this->assertSame('„Заглавие“ е твърде дълго.', $response->json()['error'] ?? null);
    }

    public function testForeignKeyRejected(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['shared.email'] = 'other@example.test';

        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $response->assertStatus(422);
        $this->assertSame('Невалидни данни.', $response->json()['error'] ?? null);
    }

    public function testStaleVersionIs409(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.title'] = 'Първи запис';

        $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ])->assertStatus(200);

        $values['home.promo.title'] = 'Втори запис';
        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $response->assertStatus(409);
        $this->assertSame(
            'Записът е променен от друг потребител. Презаредете и опитайте отново.',
            $response->json()['error'] ?? null
        );
    }

    public function testDateValidated(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.date'] = '2027-02-30';

        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ]);
        $response->assertStatus(422);
    }

    public function testImageMustExist(): void
    {
        $this->actingAsAdmin();
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);

        $response = $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => [
                'home.hero' => ['imageId' => 999999, 'alt' => 'Тест'],
            ],
        ]);
        $response->assertStatus(422);
    }

    public function testPurgeCalled(): void
    {
        $this->actingAsAdmin();
        $this->purgeSpy->calls = 0;
        $get = $this->get('/api/admin/content/groups/home.hero')->json()['data'];
        $values = $this->valuesFromGroup($get);
        $values['home.promo.title'] = 'След purge';

        $this->postJson('/api/admin/content/groups/home.hero', [
            'version' => $get['version'],
            'values' => $values,
            'images' => new \stdClass(),
        ])->assertStatus(200);

        $this->assertSame(1, $this->purgeSpy->calls);
    }

    public function testGuest401(): void
    {
        $response = $this->get('/api/admin/content/groups/home.hero');
        $response->assertStatus(401);
        $this->assertSame('auth', $response->json()['code'] ?? null);
    }

    /** @param array<string, mixed> $group */
    private function valuesFromGroup(array $group): array
    {
        $values = [];
        foreach ($group['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                $values[(string) $field['key']] = $field['value'];
            }
        }
        return $values;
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

final class SpyCacheInvalidator implements CacheInvalidator
{
    public int $calls = 0;

    public function purgeAll(): void
    {
        $this->calls++;
    }
}
