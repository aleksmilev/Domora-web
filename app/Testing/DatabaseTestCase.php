<?php
declare(strict_types=1);

namespace App\Testing;

use App\Core\Database;
use App\Core\Kernel;

abstract class DatabaseTestCase extends TestCase
{
    private ?Database $db = null;

    public function setUp(): void
    {
        parent::setUp();

        $testName = trim((string) config('db_test.name', ''));
        $appName = trim((string) config('db.name', ''));
        if ($testName === '') {
            $this->fail('db_test.name is empty; integration tests require a test database.');
        }
        if ($testName === $appName) {
            $this->fail('db_test.name must differ from db.name.');
        }

        if (!Kernel::hasInstance()) {
            new Kernel();
        }

        /** @var array<string, mixed> $cfg */
        $cfg = config('db_test');
        $this->db = new Database($cfg);
        $db = $this->db;
        Kernel::instance()->container()->set(Database::class, static fn (): Database => $db);
        $this->db->beginTestTransaction();
    }

    public function tearDown(): void
    {
        if ($this->db !== null) {
            $this->db->rollBackTestTransaction();
            $this->db = null;
        }
        parent::tearDown();
    }

    protected function db(): Database
    {
        if ($this->db === null) {
            throw new \RuntimeException('Database is not available in this test.');
        }
        return $this->db;
    }
}
