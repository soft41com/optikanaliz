<?php

declare(strict_types=1);

namespace App\Providers\Sms;

/**
 * Verimor (verimor.com.tr) SMS REST API v2 Provider
 * Official Send Endpoint: POST https://sms.verimor.com.tr/v2/send.json
 * Official Balance Endpoint: GET https://sms.verimor.com.tr/v2/balance?username=...&password=...
 */
final class VerimorProvider extends AbstractHttpSmsProvider
{
    public function __construct(
        private readonly string $username,
        private readonly string $password,
        private readonly string $sourceAddr = '',
        ?callable $httpClient = null
    ) {
        parent::__construct($httpClient);
    }

    public function name(): string
    {
        return 'verimor';
    }

    public function send(string $phone, string $message, int $parts = 1): array
    {
        if ($this->username === '' || $this->password === '') {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Verimor kullanici adi (90850...) ve API sifresi zorunludur.',
                'cost' => 0.0,
            ];
        }

        // datacoding: "1" enables Turkish GSM single-shift characters (ğ, ü, ş, ı, ç, ö), "0" standard
        $hasTurkish = (bool) preg_match('/[ğĞşŞıİçÇöÖüÜ]/u', $message);
        $payload = [
            'username' => $this->username,
            'password' => $this->password,
            'datacoding' => $hasTurkish ? '1' : '0',
            'messages' => [
                [
                    'msg' => $message,
                    'dest' => $this->toTwelveDigitTr($phone),
                ],
            ],
        ];
        if ($this->sourceAddr !== '') {
            $payload['source_addr'] = $this->sourceAddr;
        }

        $res = $this->request(
            'POST',
            'https://sms.verimor.com.tr/v2/send.json',
            ['Content-Type: application/json'],
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Verimor baglanti hatasi: ' . $res['error'],
                'cost' => 0.0,
            ];
        }

        $trimmed = trim($res['body']);
        // Verimor v2 returns HTTP 200 with numeric campaign ID in plain text
        if ($res['status'] >= 200 && $res['status'] < 300 && $trimmed !== '') {
            return [
                'ok' => true,
                'provider_msg_id' => $trimmed,
                'error' => null,
                'cost' => round($parts * 0.085, 4),
            ];
        }

        return [
            'ok' => false,
            'provider_msg_id' => null,
            'error' => 'Verimor hatasi (HTTP ' . $res['status'] . '): ' . ($trimmed ?: 'IP izni veya kimlik bilgilerini kontrol edin.'),
            'cost' => 0.0,
        ];
    }

    public function checkBalance(): array
    {
        if ($this->username === '' || $this->password === '') {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Verimor kullanici adi ve API sifresi girilmelidir.',
            ];
        }

        $qs = http_build_query([
            'username' => $this->username,
            'password' => $this->password,
        ]);
        $res = $this->request('GET', 'https://sms.verimor.com.tr/v2/balance?' . $qs);

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Verimor baglanti hatasi: ' . $res['error'],
            ];
        }

        $trimmed = trim($res['body']);
        if ($res['status'] >= 200 && $res['status'] < 300 && $trimmed !== '') {
            return [
                'ok' => true,
                'balance' => $trimmed . ' Kredi',
                'message' => 'Verimor baglantisi basarili.',
            ];
        }

        return [
            'ok' => false,
            'balance' => null,
            'message' => 'Verimor dogrulama hatasi (HTTP ' . $res['status'] . '): ' . ($trimmed ?: 'Yetkisiz erisim veya IP kisitlamasi.'),
        ];
    }
}
