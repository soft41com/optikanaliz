<?php

declare(strict_types=1);

namespace App\Providers\Sms;

/**
 * VatanSMS.net JSON REST API v1 Provider
 * Official Send Endpoint: POST https://api.vatansms.net/api/v1/1toN
 * Official Account/Balance Endpoint: POST https://api.vatansms.net/api/v1/user/information
 */
final class VatanSmsProvider extends AbstractHttpSmsProvider
{
    public function __construct(
        private readonly string $apiId,
        private readonly string $apiKey,
        private readonly string $sender,
        private readonly string $messageContentType = 'bilgi',
        ?callable $httpClient = null
    ) {
        parent::__construct($httpClient);
    }

    public function name(): string
    {
        return 'vatansms';
    }

    public function send(string $phone, string $message, int $parts = 1): array
    {
        if ($this->apiId === '' || $this->apiKey === '' || $this->sender === '') {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'VatanSMS api_id, api_key ve gonderici basligi (sender) zorunludur.',
                'cost' => 0.0,
            ];
        }

        $hasTurkish = (bool) preg_match('/[ğĞşŞıİçÇöÖüÜ]/u', $message);
        $payload = [
            'api_id' => $this->apiId,
            'api_key' => $this->apiKey,
            'sender' => $this->sender,
            'message_type' => $hasTurkish ? 'turkce' : 'normal',
            'message' => $message,
            'message_content_type' => in_array($this->messageContentType, ['bilgi', 'ticari'], true)
                ? $this->messageContentType
                : 'bilgi',
            'phones' => [$this->toTenDigitTr($phone)],
        ];

        $res = $this->request(
            'POST',
            'https://api.vatansms.net/api/v1/1toN',
            ['Content-Type: application/json'],
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'VatanSMS baglanti hatasi: ' . $res['error'],
                'cost' => 0.0,
            ];
        }

        $json = json_decode($res['body'], true);
        if (is_array($json) && (($json['status'] ?? '') === 'success' || ($json['code'] ?? null) === 200)) {
            $msgId = (string) ($json['id'] ?? $json['data']['id'] ?? ('VATAN-' . time()));
            return [
                'ok' => true,
                'provider_msg_id' => $msgId,
                'error' => null,
                'cost' => round($parts * 0.085, 4),
            ];
        }

        $errMsg = is_array($json)
            ? (string) ($json['description'] ?? $json['message'] ?? $res['body'])
            : trim($res['body']);

        return [
            'ok' => false,
            'provider_msg_id' => null,
            'error' => 'VatanSMS hatasi: ' . ($errMsg ?: 'HTTP ' . $res['status']),
            'cost' => 0.0,
        ];
    }

    public function checkBalance(): array
    {
        if ($this->apiId === '' || $this->apiKey === '') {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'VatanSMS api_id ve api_key girilmelidir.',
            ];
        }

        $res = $this->request(
            'POST',
            'https://api.vatansms.net/api/v1/user/information',
            ['Content-Type: application/json'],
            json_encode(['api_id' => $this->apiId, 'api_key' => $this->apiKey])
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'VatanSMS baglanti hatasi: ' . $res['error'],
            ];
        }

        $json = json_decode($res['body'], true);
        if (is_array($json) && (($json['status'] ?? '') === 'success' || isset($json['credit']) || isset($json['balance']))) {
            $credit = $json['credit'] ?? $json['balance'] ?? $json['data']['credit'] ?? 'Aktif';
            return [
                'ok' => true,
                'balance' => (string) $credit . ' Kredi',
                'message' => 'VatanSMS baglantisi basarili.',
            ];
        }

        $err = is_array($json) ? (string) ($json['description'] ?? $json['message'] ?? $res['body']) : trim($res['body']);
        return [
            'ok' => false,
            'balance' => null,
            'message' => 'VatanSMS dogrulama hatasi: ' . ($err ?: 'HTTP ' . $res['status']),
        ];
    }
}
