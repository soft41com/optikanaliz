<?php

declare(strict_types=1);

namespace App\Providers\Sms;

final class MockProvider implements SmsProviderInterface
{
    public function name(): string
    {
        return 'mock';
    }

    public function send(string $phone, string $message, int $parts = 1): array
    {
        return [
            'ok' => true,
            'provider_msg_id' => 'MOCK-' . strtoupper(bin2hex(random_bytes(6))),
            'error' => null,
            'cost' => round($parts * 0.085, 4),
        ];
    }

    public function checkBalance(): array
    {
        return [
            'ok' => true,
            'balance' => 'Simulasyon Modu (Gercek SMS gonderilmez)',
            'message' => 'Test / simulasyon saglayicisi aktif. Canli gonderim icin okulunuzun SMS saglayici bilgilerini girin.',
        ];
    }
}
