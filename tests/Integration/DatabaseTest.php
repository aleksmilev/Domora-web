<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Database;
use App\Testing\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    private Database $db;

    public function setUp(): void
    {
        $cfg = config('db_test');
        if (!is_array($cfg) || trim((string) ($cfg['name'] ?? '')) === '') {
            $this->fail('db_test is not configured.');
        }
        /** @var array{host:string,port:int|string,name:string,user:string,pass:string} $cfg */
        $this->db = new Database($cfg);
    }

    public function testTransactionRollsBack(): void
    {
        $this->db->run('DROP TABLE IF EXISTS t_tmp');
        $this->db->run('CREATE TABLE t_tmp (id INT PRIMARY KEY)');

        try {
            $this->db->transaction(function (Database $db): void {
                $db->run('INSERT INTO t_tmp (id) VALUES (1)');
                throw new RuntimeException('boom');
            });
            $this->fail('expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $count = (int) $this->db->scalar('SELECT COUNT(*) FROM t_tmp');
        $this->assertSame(0, $count);
        $this->db->run('DROP TABLE IF EXISTS t_tmp');
    }

    public function testInList(): void
    {
        $this->assertSame(
            ['(:id0,:id1)', ['id0' => 1, 'id1' => 2]],
            $this->db->inList('id', [1, 2])
        );
    }

    public function testUtf8RoundTrip(): void
    {
        $this->db->run('DROP TABLE IF EXISTS t_utf8');
        $this->db->run('CREATE TABLE t_utf8 (id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(64) NOT NULL) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci');
        $id = $this->db->insert('INSERT INTO t_utf8 (name) VALUES (:n)', ['n' => 'Матрак']);
        $row = $this->db->one('SELECT name FROM t_utf8 WHERE id = :id', ['id' => $id]);
        $this->assertSame('Матрак', $row['name'] ?? null);
        $this->db->run('DROP TABLE IF EXISTS t_utf8');
    }
}
