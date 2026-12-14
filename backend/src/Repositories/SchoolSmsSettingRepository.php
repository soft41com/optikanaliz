<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\CredentialCipher;
use App\Core\RequestContext;
use Medoo\Medoo;

final class SchoolSmsSettingRepository
{
    public const SECRET_FIELDS = ['password', 'api_key', 'hash'];
    public const PUBLIC_CREDENTIAL_FIELDS = ['usercode', 'api_id', 'key', 'username'];

    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly CredentialCipher $cipher
    ) {
    }

    public function findRawBySchoolId(int $schoolId): ?array
    {
        $row = $this->db->get('school_sms_settings', '*', ['school_id' => $schoolId]);
        if (!is_array($row)) {
            return null;
        }
        $row['credentials'] = $this->cipher->decryptArray($row['credentials_enc'] ?? null);
        $row['extra'] = is_string($row['extra_json'])
            ? (json_decode($row['extra_json'], true) ?: [])
            : ($row['extra_json'] ?? []);
        return $row;
    }

    /**
     * Returns frontend-safe SMS settings for a school (passwords/api_keys/hashes are masked, never exposed in plaintext).
     */
    public function findSafeBySchoolId(int $schoolId): array
    {
        $row = $this->findRawBySchoolId($schoolId);
        if (!$row) {
            return [
                'school_id' => $schoolId,
                'provider' => 'mock',
                'sender_header' => '',
                'is_active' => true,
                'configured' => false,
                'credentials' => [],
                'secret_status' => [
                    'has_password' => false,
                    'has_api_key' => false,
                    'has_hash' => false,
                ],
                'extra' => [
                    'message_content_type' => 'bilgi',
                    'iys' => '0',
                ],
                'last_tested_at' => null,
                'last_test_status' => null,
            ];
        }

        $creds = $row['credentials'];
        $safeCreds = [];
        foreach (self::PUBLIC_CREDENTIAL_FIELDS as $f) {
            if (isset($creds[$f]) && $creds[$f] !== '') {
                $safeCreds[$f] = (string) $creds[$f];
            }
        }
        foreach (self::SECRET_FIELDS as $f) {
            if (isset($creds[$f]) && $creds[$f] !== '') {
                $safeCreds[$f . '_masked'] = CredentialCipher::maskSecret((string) $creds[$f]);
            }
        }

        return [
            'school_id' => $schoolId,
            'provider' => (string) $row['provider'],
            'sender_header' => (string) ($row['sender_header'] ?? ''),
            'is_active' => (bool) (int) $row['is_active'],
            'configured' => $row['provider'] === 'mock' || $this->hasRequiredCredentials((string) $row['provider'], $creds),
            'credentials' => $safeCreds,
            'secret_status' => [
                'has_password' => !empty($creds['password']),
                'has_api_key' => !empty($creds['api_key']),
                'has_hash' => !empty($creds['hash']),
            ],
            'extra' => array_merge(['message_content_type' => 'bilgi', 'iys' => '0'], $row['extra']),
            'last_tested_at' => $row['last_tested_at'],
            'last_test_status' => $row['last_test_status'],
        ];
    }

    public function upsertForSchool(
        int $schoolId,
        string $provider,
        ?string $senderHeader,
        array $incomingCredentials,
        array $extra,
        bool $isActive
    ): array {
        $existing = $this->findRawBySchoolId($schoolId);
        $mergedCreds = ($existing && $existing['provider'] === $provider)
            ? $existing['credentials']
            : [];

        foreach (array_merge(self::PUBLIC_CREDENTIAL_FIELDS, self::SECRET_FIELDS) as $field) {
            if (!array_key_exists($field, $incomingCredentials)) {
                continue;
            }
            $val = trim((string) $incomingCredentials[$field]);
            // Empty secret field preserves existing stored secret when editing non-secret fields
            if ($val === '' && in_array($field, self::SECRET_FIELDS, true) && !empty($mergedCreds[$field])) {
                continue;
            }
            if ($val !== '') {
                $mergedCreds[$field] = $val;
            } elseif (in_array($field, self::PUBLIC_CREDENTIAL_FIELDS, true)) {
                unset($mergedCreds[$field]);
            }
        }

        $payload = [
            'provider' => $provider,
            'sender_header' => $senderHeader !== null && trim($senderHeader) !== '' ? trim($senderHeader) : null,
            'credentials_enc' => $this->cipher->encryptArray($mergedCreds),
            'extra_json' => json_encode($extra, JSON_UNESCAPED_UNICODE),
            'is_active' => $isActive ? 1 : 0,
        ];

        if ($existing) {
            $this->db->update('school_sms_settings', $payload, ['school_id' => $schoolId]);
        } else {
            $this->db->insert('school_sms_settings', array_merge(['school_id' => $schoolId], $payload));
        }

        return $this->findSafeBySchoolId($schoolId);
    }

    public function recordTestResult(int $schoolId, string $statusText): void
    {
        $exists = $this->db->has('school_sms_settings', ['school_id' => $schoolId]);
        if ($exists) {
            $this->db->update('school_sms_settings', [
                'last_tested_at' => date('Y-m-d H:i:s'),
                'last_test_status' => mb_substr($statusText, 0, 250),
            ], ['school_id' => $schoolId]);
        }
    }

    public function hasRequiredCredentials(string $provider, array $creds): bool
    {
        return match ($provider) {
            'netgsm' => !empty($creds['usercode']) && !empty($creds['password']),
            'vatansms' => !empty($creds['api_id']) && !empty($creds['api_key']),
            'iletimerkezi' => !empty($creds['key']) && !empty($creds['hash']),
            'verimor' => !empty($creds['username']) && !empty($creds['password']),
            default => true,
        };
    }
}
