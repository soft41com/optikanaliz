<?php

declare(strict_types=1);

namespace App\Core;

final class RequestContext
{
    private ?array $user = null;
    private ?int $schoolId = null;
    private ?int $impersonatedBy = null;
    /** @var int[] */
    private array $allowedContextUserIds = [];

    /**
     * @param int[] $allowedContextUserIds
     */
    public function setUser(array $user, ?int $impersonatedBy = null, array $allowedContextUserIds = []): void
    {
        $this->user = $user;
        $this->schoolId = isset($user['school_id']) && $user['school_id'] !== null
            ? (int) $user['school_id']
            : null;
        $this->impersonatedBy = $impersonatedBy;
        $this->allowedContextUserIds = array_values(array_unique(array_filter(array_map('intval', $allowedContextUserIds), static fn (int $x) => $x > 0)));
    }

    /**
     * @return int[]
     */
    public function allowedContextUserIds(): array
    {
        return $this->allowedContextUserIds;
    }

    public function impersonatedBy(): ?int
    {
        return $this->impersonatedBy;
    }

    public function isImpersonating(): bool
    {
        return $this->impersonatedBy !== null;
    }

    public function user(): ?array
    {
        return $this->user;
    }

    public function userId(): ?int
    {
        return $this->user ? (int) $this->user['id'] : null;
    }

    public function role(): ?string
    {
        return $this->user ? (string) $this->user['role'] : null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role() === 'super_admin';
    }

    public function schoolId(): ?int
    {
        return $this->schoolId;
    }

    public function setSchoolId(?int $schoolId): void
    {
        $this->schoolId = $schoolId;
    }

    public function requireSchoolId(): int
    {
        if ($this->schoolId === null) {
            throw new \RuntimeException('Aktif okul baglami bulunamadi.', 403);
        }
        return $this->schoolId;
    }
}
