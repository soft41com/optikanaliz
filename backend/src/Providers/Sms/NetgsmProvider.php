<?php

declare(strict_types=1);

namespace App\Providers\Sms;

/**
 * Netgsm REST API v2 SMS Provider
 * Official Send Endpoint: POST https://api.netgsm.com.tr/sms/rest/v2/send (HTTP Basic Auth)
 * Official Balance Endpoint: GET https://api.netgsm.com.tr/balance/list/get
 */
final class NetgsmProvider extends AbstractHttpSmsProvider
{
    private const ERROR_CODES = [
        '20' => 'Mesaj metni veya karakter limiti hatali.',
        '30' => 'Gecersiz kullanici adi, sifre veya API erisim izni kapali.',
        '40' => 'Mesaj basligi (msgheader) sistemde tanimli/onayli degil.',
        '50' => 'Abone hesabinizda IYS kontrollu gonderim yapilamiyor.',
        '51' => 'Abonelige tanimli IYS Marka bilgisi bulunamadi.',
        '70' => 'Hatali sorgulama veya zorunlu parametre eksik.',
        '80' => 'Gonderim sinir asimi.',
        '85' => 'Mukerrer gonderim siniri asildi.',
    ];

    public function __construct(
        private readonly string $usercode,
        private readonly string $password,
        private readonly string $header,
        ?callable $httpClient = null
    ) {
        parent::__construct($httpClient);
    }

    public function name(): string
    {
        return 'netgsm';
    }

    public function send(string $phone, string $message, int $parts = 1): array
    {
        if ($this->usercode === '' || $this->password === '') {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Netgsm kullanici kodu veya API sifresi yapilandirilmamis.',
                'cost' => 0.0,
            ];
        }

        $gsm10 = $this->toTenDigitTr($phone);
        $payload = [
            'msgheader' => $this->header !== '' ? $this->header : $this->usercode,
            'encoding' => 'TR',
            'messages' => [
                [
                    'msg' => $message,
                    'no' => $gsm10,
                ],
            ],
        ];

        $headers = [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($this->usercode . ':' . $this->password),
        ];

        $res = $this->request(
            'POST',
            'https://api.netgsm.com.tr/sms/rest/v2/send',
            $headers,
            json_encode($payload, JSON_UNESCAPED_UNICODE)
        );

        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => 'Netgsm baglanti hatasi: ' . $res['error'],
                'cost' => 0.0,
            ];
        }

        $json = json_decode($res['body'], true);
        if (is_array($json)) {
            $code = (string) ($json['code'] ?? '');
            if (in_array($code, ['00', '01', '02'], true)) {
                return [
                    'ok' => true,
                    'provider_msg_id' => (string) ($json['jobid'] ?? $json['jobId'] ?? 'NETGSM-' . time()),
                    'error' => null,
                    'cost' => round($parts * 0.085, 4),
                ];
            }
            $desc = $json['description'] ?? self::ERROR_CODES[$code] ?? ('Netgsm hata kodu: ' . ($code ?: $res['body']));
            return [
                'ok' => false,
                'provider_msg_id' => null,
                'error' => (string) $desc,
                'cost' => 0.0,
            ];
        }

        // Fallback for legacy plain-text Netgsm response ("00 <BULKID>")
        $trimmed = trim($res['body']);
        if (preg_match('/^(00|01|02)\s+(\S+)/', $trimmed, $m)) {
            return [
                'ok' => true,
                'provider_msg_id' => $m[2],
                'error' => null,
                'cost' => round($parts * 0.085, 4),
            ];
        }

        return [
            'ok' => false,
            'provider_msg_id' => null,
            'error' => self::ERROR_CODES[$trimmed] ?? ('Netgsm hata yaniti: ' . $trimmed),
            'cost' => 0.0,
        ];
    }

    public function checkBalance(): array
    {
        if ($this->usercode === '' || $this->password === '') {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Netgsm kullanici kodu ve API sifresi girilmelidir.',
            ];
        }

        $qs = http_build_query([
            'usercode' => $this->usercode,
            'password' => $this->password,
            'stipi' => 2,
        ]);
        $res = $this->request('GET', 'https://api.netgsm.com.tr/balance/list/get?' . $qs);
        if ($res['error'] !== null) {
            return [
                'ok' => false,
                'balance' => null,
                'message' => 'Netgsm baglanti hatasi: ' . $res['error'],
            ];
        }

        $trimmed = trim($res['body']);
        if (preg_match('/^00\s+(.+)/s', $trimmed, $m)) {
            return [
                'ok' => true,
                'balance' => trim($m[1]),
                'message' => 'Netgsm baglantisi basarili.',
            ];
        }

        return [
            'ok' => false,
            'balance' => null,
            'message' => self::ERROR_CODES[$trimmed] ?? ('Netgsm dogrulama hatasi: ' . $trimmed),
        ];
    }
}
