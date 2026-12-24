<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Testing\HttpTestCase;

final class ImageApiTest extends HttpTestCase
{
    private string $uploadsDir = '';

    private string $tmpDir = '';

    public function setUp(): void
    {
        parent::setUp();
        Config::instance()->set('env', 'test');

        $base = sys_get_temp_dir() . '/domora-img-api-' . bin2hex(random_bytes(4));
        $this->uploadsDir = $base . '/uploads';
        $this->tmpDir = $base . '/tmp';
        if (!mkdir($this->uploadsDir, 0755, true) || !mkdir($this->tmpDir, 0755, true)) {
            $this->fail('Cannot create temp upload dirs');
        }
        Config::instance()->set('paths.uploads', $this->uploadsDir);
        Config::instance()->set('paths.storage', dirname($this->tmpDir));
        // Ensure storage/tmp resolves under our temp tree.
        if (!is_dir($this->tmpDir)) {
            $this->fail('tmp dir missing');
        }
    }

    public function tearDown(): void
    {
        if ($this->uploadsDir !== '' && is_dir(dirname($this->uploadsDir))) {
            $this->removeTree(dirname($this->uploadsDir));
        }
        parent::tearDown();
    }

    public function testUploadCreatesTwoFiles(): void
    {
        $this->actingAsAdmin();
        $fixture = APP_ROOT . '/tests/fixtures/images/landscape.jpg';
        $tmp = $this->tmpDir . '/upload-landscape.jpg';
        $this->assertTrue(copy($fixture, $tmp));

        $response = $this->postMultipart('/api/admin/images', [], [
            'file' => [
                'tmp_name' => $tmp,
                'name' => 'landscape.jpg',
                'type' => 'image/jpeg',
                'error' => \UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ],
        ]);

        $response->assertStatus(200);
        $json = $response->json();
        $this->assertTrue(($json['ok'] ?? false) === true);
        $data = $json['data'] ?? null;
        $this->assertTrue(is_array($data));
        $this->assertTrue(isset($data['id'], $data['url'], $data['thumbUrl']));
        $this->assertTrue(str_starts_with((string) $data['url'], '/uploads/'));
        $this->assertTrue(str_starts_with((string) $data['thumbUrl'], '/uploads/'));

        $id = (int) $data['id'];
        $row = $this->db()->one('SELECT * FROM images WHERE id = :id', ['id' => $id]);
        $this->assertTrue($row !== null);
        $path = (string) $row['path'];
        $thumb = (string) $row['thumb_path'];
        $this->assertTrue(is_file($this->uploadsDir . '/' . $path));
        $this->assertTrue(is_file($this->uploadsDir . '/' . $thumb));
        $this->assertFalse((bool) $row['is_cutout']);
    }

    public function testRejectsNonImage(): void
    {
        $this->actingAsAdmin();
        $fixture = APP_ROOT . '/tests/fixtures/images/not-an-image.jpg';
        $tmp = $this->tmpDir . '/not-image.jpg';
        $this->assertTrue(copy($fixture, $tmp));

        $response = $this->postMultipart('/api/admin/images', [], [
            'file' => [
                'tmp_name' => $tmp,
                'name' => 'not-an-image.jpg',
                'type' => 'image/jpeg',
                'error' => \UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ],
        ]);

        $response->assertStatus(422);
        $json = $response->json();
        $this->assertSame('file', $json['field'] ?? null);
        $this->assertSame(
            'Изберете JPG, PNG, WebP или AVIF изображение.',
            $json['error'] ?? null
        );
    }

    public function testGuestRejected(): void
    {
        $fixture = APP_ROOT . '/tests/fixtures/images/landscape.jpg';
        $tmp = $this->tmpDir . '/guest.jpg';
        $this->assertTrue(copy($fixture, $tmp));

        $response = $this->postMultipart('/api/admin/images', [], [
            'file' => [
                'tmp_name' => $tmp,
                'name' => 'landscape.jpg',
                'type' => 'image/jpeg',
                'error' => \UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ],
        ], [
            'Origin' => $this->appOrigin(),
        ]);

        $response->assertStatus(401);
        $this->assertSame('auth', $response->json()['code'] ?? null);
    }

    public function testCsrfRequired(): void
    {
        $this->actingAsAdmin();
        $fixture = APP_ROOT . '/tests/fixtures/images/landscape.jpg';
        $tmp = $this->tmpDir . '/csrf.jpg';
        $this->assertTrue(copy($fixture, $tmp));

        $response = $this->withoutCsrf()->postMultipart('/api/admin/images', [], [
            'file' => [
                'tmp_name' => $tmp,
                'name' => 'landscape.jpg',
                'type' => 'image/jpeg',
                'error' => \UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ],
        ]);

        $response->assertStatus(403);
        $this->assertSame('csrf', $response->json()['code'] ?? null);
    }

    public function testCutoutToggle(): void
    {
        $this->actingAsAdmin();
        $fixture = APP_ROOT . '/tests/fixtures/images/landscape.jpg';
        $tmp = $this->tmpDir . '/cutout-src.jpg';
        $this->assertTrue(copy($fixture, $tmp));

        $upload = $this->postMultipart('/api/admin/images', ['cutout' => '1'], [
            'file' => [
                'tmp_name' => $tmp,
                'name' => 'landscape.jpg',
                'type' => 'image/jpeg',
                'error' => \UPLOAD_ERR_OK,
                'size' => (int) filesize($tmp),
            ],
        ]);
        $upload->assertStatus(200);
        $id = (int) ($upload->json()['data']['id'] ?? 0);
        $this->assertTrue($id > 0);
        $this->assertTrue(($upload->json()['data']['isCutout'] ?? false) === true);

        $off = $this->postJson('/api/admin/images/' . $id . '/cutout', ['isCutout' => false]);
        $off->assertStatus(200);
        $this->assertFalse(($off->json()['data']['isCutout'] ?? true) === true);

        $row = $this->db()->one('SELECT is_cutout FROM images WHERE id = :id', ['id' => $id]);
        $this->assertTrue($row !== null);
        $this->assertSame(0, (int) $row['is_cutout']);

        $on = $this->postJson('/api/admin/images/' . $id . '/cutout', ['isCutout' => true]);
        $on->assertStatus(200);
        $this->assertTrue(($on->json()['data']['isCutout'] ?? false) === true);
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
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
