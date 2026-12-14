<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\RequestContext;
use App\Repositories\AuditLogRepository;

final class AuditService
{
    public function __construct(
        private readonly AuditLogRepository $auditLogs,
        private readonly RequestContext $context
    ) {
    }

    public function record(
        string $action,
        string $entity,
        ?int $entityId = null,
        ?array $oldData = null,
        ?array $newData = null,
        ?string $ip = null,
        ?int $schoolIdOverride = null,
        ?int $userIdOverride = null
    ): void {
        $this->auditLogs->log(
            $schoolIdOverride ?? $this->context->schoolId(),
            $userIdOverride ?? $this->context->userId(),
            $action,
            $entity,
            $entityId,
            $oldData,
            $newData,
            $ip
        );
    }
}
