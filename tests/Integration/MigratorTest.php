<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Clock;
use App\Core\Migrator;
use App\Testing\DatabaseTestCase;
use PDOException;

final class MigratorTest extends DatabaseTestCase
{
    private string $migDir = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->migDir = config('paths.storage') . '/tmp/mig-test-' . bin2hex(random_bytes(4));
        if (!mkdir($this->migDir, 0750, true) && !is_dir($this->migDir)) {
            $this->fail('Could not create temp migrations dir: ' . $this->migDir);
        }
    }

    public function tearDown(): void
    {
        try {
            $this->db()->run('DROP TABLE IF EXISTS t_a');
            $this->db()->run('DROP TABLE IF EXISTS t_b');
            $this->db()->run(
                "DELETE FROM schema_migrations WHERE file IN ('001_a.sql','002_b.sql','003_bad.sql')"
            );
        } catch (\Throwable) {
            // schema_migrations may not exist yet
        }

        if ($this->migDir !== '' && is_dir($this->migDir)) {
            foreach (glob($this->migDir . '/*.sql') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->migDir);
        }

        parent::tearDown();
    }

    public function testAppliesInOrderAndRecords(): void
    {
        $this->writeMigration('001_a.sql', "CREATE TABLE t_a (id INT PRIMARY KEY)");
        $this->writeMigration('002_b.sql', "CREATE TABLE t_b (id INT PRIMARY KEY)");

        $migrator = new Migrator($this->db(), $this->migDir, new Clock());
        $applied = $migrator->migrate();

        $this->assertSame(['001_a.sql', '002_b.sql'], $applied);
        $count = (int) $this->db()->scalar('SELECT COUNT(*) FROM schema_migrations WHERE file IN (\'001_a.sql\',\'002_b.sql\')');
        $this->assertSame(2, $count);
    }

    public function testSecondRunIsNoop(): void
    {
        $this->writeMigration('001_a.sql', "CREATE TABLE t_a (id INT PRIMARY KEY)");
        $this->writeMigration('002_b.sql', "CREATE TABLE t_b (id INT PRIMARY KEY)");

        $migrator = new Migrator($this->db(), $this->migDir, new Clock());
        $migrator->migrate();
        $second = $migrator->migrate();

        $this->assertSame([], $second);
    }

    public function testFailureIsNotRecorded(): void
    {
        $this->writeMigration('001_a.sql', "CREATE TABLE t_a (id INT PRIMARY KEY)");
        $this->writeMigration('003_bad.sql', "CREATE TABLE t_bad (this is not valid sql");

        $migrator = new Migrator($this->db(), $this->migDir, new Clock());
        $this->assertThrows(PDOException::class, static function () use ($migrator): void {
            $migrator->migrate();
        });

        $row = $this->db()->one('SELECT file FROM schema_migrations WHERE file = :f', ['f' => '003_bad.sql']);
        $this->assertNull($row);
    }

    private function writeMigration(string $name, string $sql): void
    {
        if (file_put_contents($this->migDir . '/' . $name, $sql) === false) {
            $this->fail('Could not write migration: ' . $name);
        }
    }
}
