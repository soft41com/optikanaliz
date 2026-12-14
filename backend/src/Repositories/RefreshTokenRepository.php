<?php

declare(strict_types=1);

namespace App\Repositories;

final class RefreshTokenRepository extends BaseRepository
{
    protected bool $tenantScoped = false;

    protected function table(): string
    {
        return 'refresh_tokens';
    }

    public function store(
        int $userId,
        string $tokenHash,
        string $expiresAt,
        string $userAgent,
        string $ip,
        ?int $impersonatedBy = null
    ): int {
        $this->db->insert('refresh_tokens', [
            'user_id' => $userId,
            'impersonated_by' => $impersonatedBy,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAt,
            'user_agent' => $userAgent,
            'ip' => $ip,
        ]);
        return (int) $this->db->id();
    }

    public function findValidByHash(string $tokenHash): ?array
    {
        $row = $this->db->get('refresh_tokens', '*', [
            'token_hash' => $tokenHash,
            'revoked_at' => null,
            'expires_at[>]' => date('Y-m-d H:i:s'),
        ]);
        return is_array($row) ? $row : null;
    }

    public function revokeById(int $id): void
    {
        $this->db->update('refresh_tokens', ['revoked_at' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    public function revokeAllForUser(int $userId): void
    {
        $this->db->update('refresh_tokens', ['revoked_at' => date('Y-m-d H:i:s')], [
            'user_id' => $userId,
            'revoked_at' => null,
        ]);
    }
}
