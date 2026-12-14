<?php

declare(strict_types=1);

namespace App\Repositories;

final class SchoolRepository extends BaseRepository
{
    protected bool $tenantScoped = false;

    protected function table(): string
    {
        return 'schools';
    }

    public function listActive(): array
    {
        return $this->db->select('schools', [
            'id',
            'name',
            'city',
            'logo',
            'settings_json',
            'is_active',
            'license_starts_at',
            'license_expires_at',
            'license_plan',
            'created_at',
        ], ['ORDER' => ['name' => 'ASC']]) ?: [];
    }

    /**
     * Computes human-friendly license status and remaining days for a school record.
     * @return array{license_status: string, license_days_left: int|null, is_license_valid: bool}
     */
    public static function evaluateLicense(array $school): array
    {
        if (isset($school['is_active']) && !(int) $school['is_active']) {
            return [
                'license_status' => 'inactive',
                'license_days_left' => 0,
                'is_license_valid' => false,
            ];
        }

        $today = date('Y-m-d');
        $starts = !empty($school['license_starts_at']) ? (string) $school['license_starts_at'] : null;
        $expires = !empty($school['license_expires_at']) ? (string) $school['license_expires_at'] : null;

        if ($starts !== null && $starts > $today) {
            return [
                'license_status' => 'not_started',
                'license_days_left' => null,
                'is_license_valid' => false,
            ];
        }

        if ($expires === null) {
            return [
                'license_status' => 'active',
                'license_days_left' => null,
                'is_license_valid' => true,
            ];
        }

        $daysLeft = (int) floor((strtotime($expires . ' 23:59:59') - time()) / 86400);
        if ($expires < $today) {
            return [
                'license_status' => 'expired',
                'license_days_left' => min(-1, $daysLeft),
                'is_license_valid' => false,
            ];
        }

        return [
            'license_status' => $daysLeft <= 30 ? 'expiring_soon' : 'active',
            'license_days_left' => max(0, $daysLeft),
            'is_license_valid' => true,
        ];
    }
}
