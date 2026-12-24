<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;

final class SettingsRepository
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $raw = $this->db->scalar(
            'SELECT value FROM settings WHERE `key` = :k',
            ['k' => $key]
        );
        if (!is_string($raw) || $raw === '') {
            return $default;
        }
        try {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $default;
        }
    }

    public function set(string $key, mixed $value): void
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $now = $this->clock->nowDb();
        $this->db->run(
            'INSERT INTO settings (`key`, value, updated_at) VALUES (:k, :v, :at)
             ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            ['k' => $key, 'v' => $json, 'at' => $now]
        );
    }

    public function updatedAt(string $key): ?string
    {
        $raw = $this->db->scalar(
            'SELECT updated_at FROM settings WHERE `key` = :k',
            ['k' => $key]
        );
        return is_string($raw) && $raw !== '' ? $raw : null;
    }

    /**
     * @param list<string> $keys
     */
    public function maxUpdatedAt(array $keys): ?string
    {
        $max = null;
        foreach ($keys as $key) {
            $at = $this->updatedAt($key);
            if ($at === null) {
                continue;
            }
            if ($max === null || $at > $max) {
                $max = $at;
            }
        }
        return $max;
    }
}
