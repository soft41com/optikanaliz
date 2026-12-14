<?php

declare(strict_types=1);

namespace App\Providers\Sms;

/**
 * Base HTTP transport helper for Turkish SMS REST API providers.
 * Accepts an optional injectable callable for deterministic unit tests:
 *   fn(string $method, string $url, array $headers, ?string $body): array{status: int, body: string, error: ?string}
 */
abstract class AbstractHttpSmsProvider implements SmsProviderInterface
{
    /** @var callable|null */
    protected $httpClient;

    public function __construct(?callable $httpClient = null)
    {
        $this->httpClient = $httpClient;
    }

    /**
     * Formats +905XXXXXXXXX / 05XXXXXXXXX / 905XXXXXXXXX into 10-digit Turkish GSM format: 5XXXXXXXXX
     */
    protected function toTenDigitTr(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '90') && strlen($digits) === 12) {
            return substr($digits, 2);
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            return substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Formats phone into 12-digit international Turkish GSM format: 905XXXXXXXXX
     */
    protected function toTwelveDigitTr(string $phone): string
    {
        return '90' . $this->toTenDigitTr($phone);
    }

    /**
     * @return array{status: int, body: string, error: ?string}
     */
    protected function request(string $method, string $url, array $headers = [], ?string $body = null): array
    {
        if ($this->httpClient !== null) {
            return ($this->httpClient)($method, $url, $headers, $body);
        }

        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => '', 'error' => $curlErr ?: 'Baglanti hatasi'];
        }

        return ['status' => $httpCode, 'body' => (string) $raw, 'error' => null];
    }
}
