<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;

final class AdminUserRepository
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));
        return $this->db->one(
            'SELECT * FROM admin_users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one(
            'SELECT * FROM admin_users WHERE id = :id LIMIT 1',
            ['id' => $id]
        );
    }

    public function create(string $email, string $name, string $passwordHash): int
    {
        $now = $this->clock->nowDb();
        return $this->db->insert(
            'INSERT INTO admin_users
                (email, name, password_hash, password_changed_at, is_active, created_at, updated_at)
             VALUES
                (:email, :name, :password_hash, :password_changed_at, 1, :created_at, :updated_at)',
            [
                'email' => strtolower(trim($email)),
                'name' => $name,
                'password_hash' => $passwordHash,
                'password_changed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    public function updatePassword(int $id, string $hash): void
    {
        $now = $this->clock->nowDb();
        $this->db->run(
            'UPDATE admin_users
             SET password_hash = :hash,
                 password_changed_at = :changed_at,
                 updated_at = :updated_at
             WHERE id = :id',
            [
                'hash' => $hash,
                'changed_at' => $now,
                'updated_at' => $now,
                'id' => $id,
            ]
        );
    }

    public function recordLogin(int $id, string $ip): void
    {
        $packed = @inet_pton($ip);
        $this->db->run(
            'UPDATE admin_users
             SET last_login_at = :at, last_login_ip = :ip, updated_at = :updated_at
             WHERE id = :id',
            [
                'at' => $this->clock->nowDb(),
                'ip' => $packed === false ? null : $packed,
                'updated_at' => $this->clock->nowDb(),
                'id' => $id,
            ]
        );
    }

    public function setActive(int $id, bool $active): void
    {
        $this->db->run(
            'UPDATE admin_users
             SET is_active = :active, updated_at = :updated_at
             WHERE id = :id',
            [
                'active' => $active ? 1 : 0,
                'updated_at' => $this->clock->nowDb(),
                'id' => $id,
            ]
        );
    }
}
