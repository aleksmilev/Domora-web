<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Models\ContentRepository;
use App\Services\Content;
use App\Testing\DatabaseTestCase;

final class ContentTest extends DatabaseTestCase
{
    public function testOverrideWins(): void
    {
        $db = $this->db();
        $now = (new Clock())->nowDb();
        $db->insert(
            'INSERT INTO content_blocks (`key`, value, updated_at, updated_by) VALUES (:k, :v, :at, NULL)',
            ['k' => 'shared.phone', 'v' => '088 000 0000', 'at' => $now]
        );

        $this->assertSame('088 000 0000', t('shared.phone'));

        $db->run('DELETE FROM content_blocks WHERE `key` = :k', ['k' => 'shared.phone']);
        // New Content instance so preload is fresh after delete.
        $this->bindContent();
        $this->assertSame('02 000 00 00', t('shared.phone'));
    }

    public function testEscaped(): void
    {
        $db = $this->db();
        $now = (new Clock())->nowDb();
        $db->insert(
            'INSERT INTO content_blocks (`key`, value, updated_at, updated_by) VALUES (:k, :v, :at, NULL)',
            ['k' => 'home.promo.title', 'v' => '<b>x</b>', 'at' => $now]
        );
        $this->bindContent();
        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', t('home.promo.title'));
    }

    public function testTwoQueries(): void
    {
        $db = $this->db();
        $db->resetQueryCount();
        $this->bindContent();
        for ($i = 0; $i < 10; $i++) {
            content_service()->get('shared.phone');
            content_service()->get('shared.brandName');
            content_service()->get('home.promo.title');
        }
        $this->assertSame(2, $db->queryCount());
    }

    private function bindContent(): void
    {
        $db = $this->db();
        /** @var array{keys: array<string, mixed>, images: array<string, mixed>, groups: array<string, mixed>} $registry */
        $registry = require APP_ROOT . '/app/Content/registry.php';
        $content = new Content(new ContentRepository($db), $registry);
        \App\Core\Kernel::instance()->container()->set(
            Content::class,
            static fn (): Content => $content
        );
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->bindContent();
    }
}
