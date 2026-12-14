<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Authenticated AES-256-GCM symmetric encryption for storing per-school third-party API secrets at rest.
 */
final class CredentialCipher
{
    private const CIPHER = 'aes-256-gcm';
    private readonly string $key;

    public function __construct(string $appSecret)
    {
        $this->key = hash('sha256', $appSecret . '|optikanaliz-sms-creds-v1', true);
    }

    public function encryptArray(array $data): string
    {
        $plaintext = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new \RuntimeException('Kimlik bilgileri sifrelenemedi.');
        }
        return 'v1:' . base64_encode($iv . $tag . $ciphertext);
    }

    public function decryptArray(?string $encoded): array
    {
        if (!$encoded) {
            return [];
        }
        if (!str_starts_with($encoded, 'v1:')) {
            return [];
        }
        $raw = base64_decode(substr($encoded, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return [];
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($plaintext === false) {
            return [];
        }
        $decoded = json_decode($plaintext, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function maskSecret(?string $secret): string
    {
        $s = trim((string) $secret);
        if ($s === '') {
            return '';
        }
        $len = strlen($s);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return str_repeat('*', max(4, $len - 4)) . substr($s, -4);
    }
}
