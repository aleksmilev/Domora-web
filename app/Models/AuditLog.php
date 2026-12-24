<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Clock;
use App\Core\Database;

final class AuditLog
{
    public function __construct(
        private Database $db,
        private Clock $clock,
    ) {
    }

    public function record(
        ?int $adminId,
        string $action,
        string $entity,
        ?int $entityId,
        string $summary,
        ?string $ip,
    ): void {
        $cut = mb_substr($summary, 0, 250, 'UTF-8');
        $packedIp = null;
        if ($ip !== null && $ip !== '') {
            $packed = @inet_pton($ip);
            $packedIp = $packed === false ? null : $packed;
        }

        $this->db->run(
            'INSERT INTO audit_log
                (admin_user_id, action, entity, entity_id, summary, ip, created_at)
             VALUES
                (:admin_user_id, :action, :entity, :entity_id, :summary, :ip, :created_at)',
            [
                'admin_user_id' => $adminId,
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId,
                'summary' => $cut,
                'ip' => $packedIp,
                'created_at' => $this->clock->nowDb(),
            ]
        );
    }
}
