<?php

declare(strict_types=1);

namespace App\Repositories;

final class AuditLogRepository extends BaseRepository
{
    protected bool $tenantScoped = false;

    protected function table(): string
    {
        return 'audit_logs';
    }

    public function log(
        ?int $schoolId,
        ?int $userId,
        string $action,
        string $entity,
        ?int $entityId = null,
        ?array $oldData = null,
        ?array $newData = null,
        ?string $ip = null
    ): void {
        $this->db->insert('audit_logs', [
            'school_id' => $schoolId,
            'user_id' => $userId,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'old_json' => $oldData !== null ? json_encode($oldData, JSON_UNESCAPED_UNICODE) : null,
            'new_json' => $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null,
            'ip' => $ip,
        ]);
    }
}
