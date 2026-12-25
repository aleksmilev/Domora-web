<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use DateInterval;

final class LoginThrottle
{
    private const WINDOW_SECONDS = 900;
    private const MAX_FAILURES = 5;
    /** Failures for one email from all addresses together (stops distributed guessing without letting a stranger lock the owner out). */
    private const MAX_FAILURES_PER_EMAIL = 30;

    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    public function blocked(string $email, string $ip): bool
    {
        $email = strtolower(trim($email));
        $since = $this->clock->now()->sub(new DateInterval('PT' . self::WINDOW_SECONDS . 'S'))->format('Y-m-d H:i:s');
        $packed = @inet_pton($ip);
        if ($packed === false) {
            $packed = inet_pton('0.0.0.0');
        }

        $byIp = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0 AND created_at >= :since AND ip = :ip',
            ['since' => $since, 'ip' => $packed]
        );
        if ($byIp >= self::MAX_FAILURES) {
            return true;
        }

        if ($email === '') {
            return false;
        }

        $mail = mb_substr($email, 0, 180, 'UTF-8');
        $byEmailAndIp = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0 AND created_at >= :since AND email = :email AND ip = :ip',
            ['since' => $since, 'email' => $mail, 'ip' => $packed]
        );
        if ($byEmailAndIp >= self::MAX_FAILURES) {
            return true;
        }

        $byEmail = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM login_attempts
             WHERE success = 0 AND created_at >= :since AND email = :email',
            ['since' => $since, 'email' => $mail]
        );
        return $byEmail >= self::MAX_FAILURES_PER_EMAIL;
    }

    public function record(string $email, string $ip, string $stage, bool $success): void
    {
        $email = mb_substr(strtolower(trim($email)), 0, 180, 'UTF-8');
        $packed = @inet_pton($ip);
        if ($packed === false) {
            $packed = inet_pton('0.0.0.0');
        }
        if ($stage !== 'password' && $stage !== 'totp') {
            $stage = 'password';
        }
        $this->db->run(
            'INSERT INTO login_attempts (email, ip, stage, success, created_at)
             VALUES (:email, :ip, :stage, :success, :created_at)',
            [
                'email' => $email,
                'ip' => $packed,
                'stage' => $stage,
                'success' => $success ? 1 : 0,
                'created_at' => $this->clock->nowDb(),
            ]
        );
    }
}
