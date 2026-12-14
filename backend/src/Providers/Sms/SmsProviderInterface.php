<?php

declare(strict_types=1);

namespace App\Providers\Sms;

interface SmsProviderInterface
{
    public function name(): string;

    /**
     * @return array{ok: bool, provider_msg_id: ?string, error: ?string, cost: float}
     */
    public function send(string $phone, string $message, int $parts = 1): array;

    /**
     * Checks API connectivity & account SMS balance/credit with the provider.
     * @return array{ok: bool, balance: ?string, message: string}
     */
    public function checkBalance(): array;
}
