<?php

declare(strict_types=1);

namespace App\Providers\Sms;

use App\Repositories\SchoolSmsSettingRepository;

/**
 * Resolves the active SMS provider dynamically per school from encrypted school_sms_settings.
 * Each school uses its own SMS subscription (Netgsm, VatanSMS, IletiMerkezi, Verimor, or Mock).
 */
final class SmsProviderFactory
{
    public function __construct(
        private readonly SchoolSmsSettingRepository $settings
    ) {
    }

    public function forSchool(int $schoolId, ?callable $httpClient = null): SmsProviderInterface
    {
        $row = $this->settings->findRawBySchoolId($schoolId);
        if (!$row || !(int) ($row['is_active'] ?? 1)) {
            return new MockProvider();
        }

        return $this->fromConfig(
            (string) ($row['provider'] ?? 'mock'),
            (string) ($row['sender_header'] ?? ''),
            is_array($row['credentials'] ?? null) ? $row['credentials'] : [],
            is_array($row['extra'] ?? null) ? $row['extra'] : [],
            $httpClient
        );
    }

    public function fromConfig(
        string $provider,
        string $senderHeader,
        array $creds,
        array $extra = [],
        ?callable $httpClient = null
    ): SmsProviderInterface {
        return match ($provider) {
            'netgsm' => new NetgsmProvider(
                (string) ($creds['usercode'] ?? ''),
                (string) ($creds['password'] ?? ''),
                $senderHeader,
                $httpClient
            ),
            'vatansms' => new VatanSmsProvider(
                (string) ($creds['api_id'] ?? ''),
                (string) ($creds['api_key'] ?? ''),
                $senderHeader,
                (string) ($extra['message_content_type'] ?? 'bilgi'),
                $httpClient
            ),
            'iletimerkezi' => new IletiMerkeziProvider(
                (string) ($creds['key'] ?? ''),
                (string) ($creds['hash'] ?? ''),
                $senderHeader,
                (string) ($extra['iys'] ?? '0'),
                $httpClient
            ),
            'verimor' => new VerimorProvider(
                (string) ($creds['username'] ?? ''),
                (string) ($creds['password'] ?? ''),
                $senderHeader,
                $httpClient
            ),
            default => new MockProvider(),
        };
    }
}
