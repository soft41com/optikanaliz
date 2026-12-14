<?php

declare(strict_types=1);

namespace App\Providers\Sms;

/**
 * İleti Merkezi (iletimerkezi.com) JSON REST API v1 Provider
 * Official Send Endpoint: POST https://api.iletimerkezi.com/v1/send-sms/json
 * Official Balance Endpoint: POST https://api.iletimerkezi.com/v1/get-balance/json
 */
final class IletiMerkeziProvider extends AbstractHttpSmsProvider
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiHash,
        private readonly string $sender,
        private readonly string $iys = '0',
        ?callable $httpClient = null
    ) {
        parent::__construct($httpClient);
    }

    public function name(): string
    {
        return 'iletimerkezi';
    }

    public function send(string $phone, string $message, int $parts = 1): array
    {
        if ($this->apiKey === '' || $this->apiHash === '' || $this->sender === '') {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Ileti Merkezi API Key, API Hash ve onayli baslik (sender) zorunludur.',
                'cost' => 0.0,
            ];
        }

        // Note: "receipents" matches the official İleti Merkezi v1 JSON API schema.
        $payload = [
            'request' => [
                'authentication' => [
                    'key' => $this->apiKey,
                    'hash' => $this->apiHash,
                ],
                'order' => [
                    'sender' => $this->sender,
                    'sendDateTime' => '',
                    'iys' => $this->iys === '1' ? '1' : '0',
                    'iysList' => 'BIREYSEL',
                    'message' => [
                        'text' => $message,
                        'receipents' => [
                            'number' => [$this->toTenDigitTr($phone)],
                        ],
                    ],
                ],
            ],
        ];

        $res = $this->request(
            'POST',
            'https://api.iletimerkezi.com/v1/send-sms/json',
            ['Content-Type: application/json'],
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Ileti Merkezi baglanti hatasi: ' . $res['error'],
                'cost' => 0.0,
            ];
        }

        $json = json_decode($res['body'], true);
        $statusCode = (string) ($json['response']['status']['code'] ?? '');
        if ($statusCode === '200') {
            $orderId = (string) ($json['response']['order']['id'] ?? ('IM-' . time()));
            return [
                'ok' => true,
                'provider_msg_id' => $orderId,
                'error' => null,
                'cost' => round($parts * 0.085, 4),
            ];
        }

        $statusMsg = (string) ($json['response']['status']['message'] ?? trim($res['body']));
        return [
            'ok' => false,
            'provider_msg_id' => null,
            'error' => 'Ileti Merkezi hatasi (' . ($statusCode ?: $res['status']) . '): ' . $statusMsg,
            'cost' => 0.0,
        ];
    }

    public function checkBalance(): array
    {
        if ($this->apiKey === '' || $this->apiHash === '') {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Ileti Merkezi API Key ve API Hash girilmelidir.',
            ];
        }

        $payload = [
            'request' => [
                'authentication' => [
                    'key' => $this->apiKey,
                    'hash' => $this->apiHash,
                ],
            ],
        ];

        $res = $this->request(
            'POST',
            'https://api.iletimerkezi.com/v1/get-balance/json',
            ['Content-Type: application/json'],
            json_encode($payload)
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Ileti Merkezi baglanti hatasi: ' . $res['error'],
            ];
        }

        $json = json_decode($res['body'], true);
        $statusCode = (string) ($json['response']['status']['code'] ?? '');
        if ($statusCode === '200') {
            $smsBal = $json['response']['balance']['sms'] ?? null;
            $amtBal = $json['response']['balance']['amount'] ?? null;
            $label = $smsBal !== null
                ? "{$smsBal} SMS" . ($amtBal !== null ? " ({$amtBal} TL)" : '')
                : ($amtBal !== null ? "{$amtBal} TL" : 'Aktif');
            return [
                'ok' => true,
                'balance' => $label,
                'message' => 'Ileti Merkezi baglantisi basarili.',
            ];
        }

        $statusMsg = (string) ($json['response']['status']['message'] ?? trim($res['body']));
        return [
            'ok' => false,
            'balance' => null,
            'message' => 'Ileti Merkezi dogrulama hatasi: ' . $statusMsg,
        ];
    }
}
