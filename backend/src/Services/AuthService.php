<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\PhoneNormalizer;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\SchoolRepository;
use App\Repositories\UserRepository;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Medoo\Medoo;

final class AuthService
{
    public function __construct(
        private readonly array $config,
        private readonly UserRepository $users,
        private readonly SchoolRepository $schools,
        private readonly RefreshTokenRepository $refreshTokens,
        private readonly AuditService $audit,
        private readonly Medoo $db
    ) {
    }

    /**
     * Authenticates a user by phone number (primary) or legacy email fallback.
     * When a phone number is registered across multiple schools/roles and matches the entered password,
     * returns requires_context_selection=true with a short-lived signed selection_token so the user
     * can pick which school & role to enter.
     */
    public function login(
        string $identifier,
        string $password,
        string $ip,
        string $userAgent,
        ?int $selectedUserId = null
    ): array {
        $rawIdentifier = trim($identifier);
        $isEmailLogin = str_contains($rawIdentifier, '@');

        if ($isEmailLogin) {
            return $this->loginByEmail($rawIdentifier, $password, $ip, $userAgent);
        }

        $normalizedPhone = PhoneNormalizer::normalize($rawIdentifier);
        if ($normalizedPhone === null) {
            throw new HttpException(
                'VALIDATION_ERROR',
                'Gecerli bir cep telefonu numarasi girin (ornek: 05XXXXXXXXX).',
                422,
                ['phone' => '05XXXXXXXXX formati beklenir.']
            );
        }

        $candidates = $this->users->findAllByPhone($normalizedPhone);
        if (empty($candidates)) {
            $this->recordLoginAttempt($normalizedPhone, $ip, false);
            throw new HttpException('INVALID_CREDENTIALS', 'Telefon numarasi veya parola hatali.', 401);
        }

        $activeCandidates = [];
        $lockedRemaining = null;
        foreach ($candidates as $cand) {
            if (!(int) $cand['is_active']) {
                continue;
            }
            if (!empty($cand['locked_until']) && strtotime((string) $cand['locked_until']) > time()) {
                $rem = max(1, (int) ceil((strtotime((string) $cand['locked_until']) - time()) / 60));
                $lockedRemaining = $lockedRemaining === null ? $rem : min($lockedRemaining, $rem);
                continue;
            }
            $activeCandidates[] = $cand;
        }

        if (empty($activeCandidates)) {
            if ($lockedRemaining !== null) {
                throw new HttpException(
                    'ACCOUNT_LOCKED',
                    "Cok fazla hatali giris denemesi nedeniyle hesabiniz {$lockedRemaining} dakika kilitlendi.",
                    423
                );
            }
            throw new HttpException('ACCOUNT_DISABLED', 'Hesabiniz pasif durumda. Yonetici ile iletisime gecin.', 403);
        }

        $verified = [];
        foreach ($activeCandidates as $cand) {
            if (password_verify($password, (string) $cand['password_hash'])) {
                $verified[] = $cand;
            }
        }

        if (empty($verified)) {
            $this->recordLoginAttempt($normalizedPhone, $ip, false);
            foreach ($activeCandidates as $cand) {
                $this->users->recordFailedLogin(
                    (int) $cand['id'],
                    (int) $this->config['security']['login_max_attempts'],
                    (int) $this->config['security']['login_lockout_minutes']
                );
            }
            throw new HttpException('INVALID_CREDENTIALS', 'Telefon numarasi veya parola hatali.', 401);
        }

        // Filter verified accounts by school license validity
        $eligible = [];
        $lastLicenseException = null;
        foreach ($verified as $cand) {
            try {
                $this->assertSchoolLicenseActive($cand, null);
                $eligible[] = $cand;
            } catch (HttpException $e) {
                $lastLicenseException = $e;
            }
        }

        if (empty($eligible)) {
            if ($lastLicenseException !== null) {
                throw $lastLicenseException;
            }
            throw new HttpException('SCHOOL_LICENSE_EXPIRED', 'Okulunuzun lisans suresi dolmustur.', 403);
        }

        $allowedIds = array_map(static fn (array $u): int => (int) $u['id'], $eligible);
        $this->recordLoginAttempt($normalizedPhone, $ip, true);

        // Single eligible account -> direct login
        if (count($eligible) === 1) {
            $chosen = $eligible[0];
            return $this->finalizeUserLogin($chosen, $ip, $userAgent, $allowedIds);
        }

        // Multiple eligible accounts -> if caller already specified selectedUserId, enter directly
        if ($selectedUserId !== null && in_array($selectedUserId, $allowedIds, true)) {
            foreach ($eligible as $cand) {
                if ((int) $cand['id'] === $selectedUserId) {
                    return $this->finalizeUserLogin($cand, $ip, $userAgent, $allowedIds);
                }
            }
        }

        // Multiple schools/roles matched -> return short-lived signed selection token
        $now = time();
        $selectionToken = JWT::encode([
            'iss' => $this->config['url'],
            'iat' => $now,
            'exp' => $now + 300, // 5 minutes
            'purpose' => 'context_selection',
            'phone' => $normalizedPhone,
            'allowed_user_ids' => $allowedIds,
        ], $this->config['jwt']['secret'], 'HS256');

        return [
            'requires_context_selection' => true,
            'selection_token' => $selectionToken,
            'phone' => $normalizedPhone,
            'accounts' => array_map([$this, 'formatContextSummary'], $eligible),
        ];
    }

    /**
     * Completes a multi-school / multi-role login after the user selects their target school/account.
     */
    public function selectContext(string $selectionToken, int $selectedUserId, string $ip, string $userAgent): array
    {
        try {
            $decoded = (array) JWT::decode($selectionToken, new Key($this->config['jwt']['secret'], 'HS256'));
        } catch (\Throwable $e) {
            throw new HttpException('SELECTION_EXPIRED', 'Kurum secim suresi doldu. Lutfen tekrar giris yapin.', 401);
        }

        if (($decoded['purpose'] ?? '') !== 'context_selection') {
            throw new HttpException('INVALID_TOKEN', 'Gecersiz secim anahtari.', 401);
        }

        $allowedIds = array_map('intval', is_array($decoded['allowed_user_ids'] ?? null) ? $decoded['allowed_user_ids'] : []);
        if (!in_array($selectedUserId, $allowedIds, true)) {
            throw new HttpException('FORBIDDEN', 'Secilen kurum/hesap yetkili degil.', 403);
        }

        $user = $this->users->findById($selectedUserId);
        if (!$user || !(int) $user['is_active']) {
            throw new HttpException('ACCOUNT_DISABLED', 'Secilen hesap aktif degil.', 403);
        }

        $this->assertSchoolLicenseActive($user, null);
        return $this->finalizeUserLogin($user, $ip, $userAgent, $allowedIds);
    }

    /**
     * Switches active school/role context for an already authenticated multi-school user.
     * Restricted strictly to accounts cryptographically verified during the current phone login.
     *
     * @param int[] $allowedCtxIds
     */
    public function switchContext(
        int $currentUserId,
        array $allowedCtxIds,
        int $targetUserId,
        ?string $rawRefreshToken,
        string $ip,
        string $userAgent
    ): array {
        if (!in_array($targetUserId, $allowedCtxIds, true)) {
            throw new HttpException('FORBIDDEN', 'Bu kuruma gecis yetkiniz bulunmuyor. Lutfen tekrar giris yapin.', 403);
        }

        $current = $this->users->findById($currentUserId);
        $target = $this->users->findById($targetUserId);
        if (!$current || !$target || !(int) $target['is_active']) {
            throw new HttpException('ACCOUNT_DISABLED', 'Hedef hesap aktif degil.', 403);
        }

        if (empty($current['phone']) || $current['phone'] !== $target['phone']) {
            throw new HttpException('FORBIDDEN', 'Telefon numarasi uyusmuyor.', 403);
        }

        $this->assertSchoolLicenseActive($target, null);

        if ($rawRefreshToken) {
            $hash = hash('sha256', $rawRefreshToken);
            $record = $this->refreshTokens->findValidByHash($hash);
            if ($record) {
                $this->refreshTokens->revokeById((int) $record['id']);
            }
        }

        return $this->finalizeUserLogin($target, $ip, $userAgent, $allowedCtxIds);
    }

    private function loginByEmail(string $email, string $password, string $ip, string $userAgent): array
    {
        $normalizedEmail = strtolower(trim($email));
        $user = $this->users->findByEmail($normalizedEmail);

        if (!$user) {
            $this->recordLoginAttempt($normalizedEmail, $ip, false);
            throw new HttpException('INVALID_CREDENTIALS', 'Telefon numarasi/e-posta veya parola hatali.', 401);
        }

        if (!(int) $user['is_active']) {
            throw new HttpException('ACCOUNT_DISABLED', 'Hesabiniz pasif durumda. Yonetici ile iletisime gecin.', 403);
        }

        if (!empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            $remainingMin = max(1, (int) ceil((strtotime((string) $user['locked_until']) - time()) / 60));
            throw new HttpException(
                'ACCOUNT_LOCKED',
                "Cok fazla hatali giris denemesi nedeniyle hesabiniz {$remainingMin} dakika kilitlendi.",
                423
            );
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->recordLoginAttempt($normalizedEmail, $ip, false);
            $this->users->recordFailedLogin(
                (int) $user['id'],
                (int) $this->config['security']['login_max_attempts'],
                (int) $this->config['security']['login_lockout_minutes']
            );
            throw new HttpException('INVALID_CREDENTIALS', 'Telefon numarasi/e-posta veya parola hatali.', 401);
        }

        $this->assertSchoolLicenseActive($user, null);
        $this->recordLoginAttempt($normalizedEmail, $ip, true);

        return $this->finalizeUserLogin($user, $ip, $userAgent, [(int) $user['id']]);
    }

    /**
     * @param int[] $allowedContextUserIds
     */
    private function finalizeUserLogin(array $user, string $ip, string $userAgent, array $allowedContextUserIds): array
    {
        $this->users->recordSuccessfulLogin((int) $user['id']);
        $tokens = $this->issueTokenPair($user, $ip, $userAgent, null, $allowedContextUserIds);

        $this->audit->record(
            'auth.login',
            'user',
            (int) $user['id'],
            null,
            ['phone' => $user['phone'] ?? null, 'email' => $user['email'] ?? null, 'role' => $user['role']],
            $ip,
            $user['school_id'] !== null ? (int) $user['school_id'] : null,
            (int) $user['id']
        );

        return $tokens;
    }

    /**
     * Allows a Super Admin to enter any school as its principal (school_admin) using an
     * independent session & refresh token so any concurrent real principal session stays alive.
     */
    public function impersonateSchoolPrincipal(
        int $superAdminId,
        int $schoolId,
        ?int $principalUserId,
        string $ip,
        string $userAgent
    ): array {
        $admin = $this->users->findById($superAdminId);
        if (!$admin || $admin['role'] !== 'super_admin' || !(int) $admin['is_active']) {
            throw new HttpException('FORBIDDEN', 'Yalnizca Super Admin mudur olarak giris yapabilir.', 403);
        }

        $school = $this->schools->findById($schoolId);
        if (!$school) {
            throw new HttpException('NOT_FOUND', 'Okul bulunamadi.', 404);
        }

        $where = [
            'school_id' => $schoolId,
            'role' => 'school_admin',
            'is_active' => 1,
            'ORDER' => ['id' => 'ASC'],
        ];
        if ($principalUserId !== null && $principalUserId > 0) {
            $where['id'] = $principalUserId;
        }

        $principal = $this->db->get('users', '*', $where);
        if (!$principal) {
            throw new HttpException(
                'PRINCIPAL_NOT_FOUND',
                'Bu okul icin aktif bir Okul Muduru hesabi bulunamadi. Lutfen once bir mudur ekleyin.',
                404
            );
        }

        $tokens = $this->issueTokenPair($principal, $ip, $userAgent, $superAdminId, []);

        $this->audit->record(
            'auth.impersonate.start',
            'user',
            (int) $principal['id'],
            null,
            [
                'super_admin_id' => $superAdminId,
                'school_id' => $schoolId,
                'principal_phone' => $principal['phone'] ?? null,
                'principal_email' => $principal['email'] ?? null,
            ],
            $ip,
            $schoolId,
            $superAdminId
        );

        return $tokens;
    }

    public function stopImpersonation(
        int $superAdminId,
        ?string $rawRefreshToken,
        string $ip,
        string $userAgent
    ): array {
        $admin = $this->users->findById($superAdminId);
        if (!$admin || $admin['role'] !== 'super_admin' || !(int) $admin['is_active']) {
            throw new HttpException('FORBIDDEN', 'Gecersiz Super Admin oturumu.', 403);
        }

        if ($rawRefreshToken) {
            $hash = hash('sha256', $rawRefreshToken);
            $record = $this->refreshTokens->findValidByHash($hash);
            if ($record && (int) ($record['impersonated_by'] ?? 0) === $superAdminId) {
                $this->refreshTokens->revokeById((int) $record['id']);
            }
        }

        $this->audit->record(
            'auth.impersonate.stop',
            'user',
            $superAdminId,
            null,
            ['super_admin_id' => $superAdminId],
            $ip,
            null,
            $superAdminId
        );

        return $this->issueTokenPair($admin, $ip, $userAgent, null, [$superAdminId]);
    }

    public function refresh(?string $rawRefreshToken, string $ip, string $userAgent): array
    {
        if (!$rawRefreshToken) {
            throw new HttpException('REFRESH_MISSING', 'Yenileme anahtari bulunamadi.', 401);
        }

        $hash = hash('sha256', $rawRefreshToken);
        $record = $this->refreshTokens->findValidByHash($hash);
        if (!$record) {
            throw new HttpException('REFRESH_INVALID', 'Oturum yenileme anahtari gecersiz veya suresi dolmus.', 401);
        }

        $user = $this->users->findById((int) $record['user_id']);
        if (!$user || !(int) $user['is_active']) {
            $this->refreshTokens->revokeById((int) $record['id']);
            throw new HttpException('ACCOUNT_INACTIVE', 'Kullanici hesabi aktif degil.', 401);
        }

        $impersonatedBy = !empty($record['impersonated_by']) ? (int) $record['impersonated_by'] : null;
        if ($impersonatedBy !== null) {
            $admin = $this->users->findById($impersonatedBy);
            if (!$admin || $admin['role'] !== 'super_admin' || !(int) $admin['is_active']) {
                $this->refreshTokens->revokeById((int) $record['id']);
                throw new HttpException('IMPERSONATION_INVALID', 'Super Admin oturumu artik aktif degil.', 401);
            }
        } else {
            $this->assertSchoolLicenseActive($user, null);
        }

        $this->refreshTokens->revokeById((int) $record['id']);

        return $this->issueTokenPair($user, $ip, $userAgent, $impersonatedBy, [(int) $user['id']]);
    }

    public function logout(?string $rawRefreshToken, ?int $userId, string $ip): void
    {
        if ($rawRefreshToken) {
            $hash = hash('sha256', $rawRefreshToken);
            $record = $this->refreshTokens->findValidByHash($hash);
            if ($record) {
                $this->refreshTokens->revokeById((int) $record['id']);
            }
        }
        if ($userId) {
            $this->audit->record('auth.logout', 'user', $userId, null, null, $ip, null, $userId);
        }
    }

    public function verifyAccessToken(string $jwt): array
    {
        $decoded = JWT::decode($jwt, new Key($this->config['jwt']['secret'], 'HS256'));
        return (array) $decoded;
    }

    public function assertSchoolLicenseActive(array $user, ?int $impersonatedBy = null): void
    {
        if (($user['role'] ?? '') === 'super_admin' || $impersonatedBy !== null) {
            return;
        }
        if (empty($user['school_id'])) {
            return;
        }

        $school = $this->schools->findById((int) $user['school_id'], [
            'id',
            'name',
            'is_active',
            'license_starts_at',
            'license_expires_at',
        ]);
        if (!$school) {
            throw new HttpException('SCHOOL_NOT_FOUND', 'Bagli oldugunuz okul kaydi bulunamadi.', 403);
        }

        $lic = SchoolRepository::evaluateLicense($school);
        if (!$lic['is_license_valid']) {
            $msg = match ($lic['license_status']) {
                'inactive' => 'Okul hesabi pasif durumdadir. Lutfen sistem yoneticisi ile iletisime geciniz.',
                'not_started' => 'Okulunuzun lisans suresi henuz baslamamistir.',
                default => 'Okulunuzun kullanim (lisans) suresi dolmustur. Lutfen sistem yoneticisi ile iletisime geciniz.',
            };
            throw new HttpException('SCHOOL_LICENSE_EXPIRED', $msg, 403, [
                'license_status' => $lic['license_status'],
                'license_expires_at' => $school['license_expires_at'] ?? null,
            ]);
        }
    }

    /**
     * @param int[] $allowedContextUserIds
     */
    public function buildUserProfile(array $user, ?int $impersonatedBy = null, array $allowedContextUserIds = []): array
    {
        $school = null;
        if (!empty($user['school_id'])) {
            $s = $this->schools->findById((int) $user['school_id'], [
                'id',
                'name',
                'city',
                'logo',
                'settings_json',
                'is_active',
                'license_starts_at',
                'license_expires_at',
                'license_plan',
            ]);
            if ($s) {
                $s['settings'] = is_string($s['settings_json']) ? json_decode($s['settings_json'], true) : ($s['settings_json'] ?? []);
                unset($s['settings_json']);
                $s = array_merge($s, SchoolRepository::evaluateLicense($s));
                $school = $s;
            }
        }

        $impersonatorName = null;
        if ($impersonatedBy !== null) {
            $imp = $this->users->findById($impersonatedBy, ['id', 'name', 'surname', 'email']);
            if ($imp) {
                $impersonatorName = trim($imp['name'] . ' ' . $imp['surname']);
            }
        }

        $availableContexts = [];
        if ($impersonatedBy === null && count($allowedContextUserIds) > 1 && !empty($user['phone'])) {
            $all = $this->users->findAllByPhone((string) $user['phone']);
            foreach ($all as $cand) {
                if (in_array((int) $cand['id'], $allowedContextUserIds, true) && (int) $cand['is_active']) {
                    $availableContexts[] = $this->formatContextSummary($cand);
                }
            }
        }

        return [
            'id' => (int) $user['id'],
            'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
            'role' => $user['role'],
            'name' => $user['name'],
            'surname' => $user['surname'],
            'full_name' => trim($user['name'] . ' ' . $user['surname']),
            'email' => $user['email'] ?? null,
            'phone' => $user['phone'] ?? null,
            'school' => $school,
            'impersonated_by' => $impersonatedBy,
            'impersonator_name' => $impersonatorName,
            'available_contexts' => $availableContexts,
        ];
    }

    private function formatContextSummary(array $row): array
    {
        return [
            'user_id' => (int) $row['id'],
            'school_id' => $row['school_id'] !== null ? (int) $row['school_id'] : null,
            'school_name' => $row['school_name'] ?? ($row['role'] === 'super_admin' ? 'Platform Yönetimi' : 'Okul'),
            'school_city' => $row['school_city'] ?? null,
            'role' => (string) $row['role'],
            'full_name' => trim(((string) ($row['name'] ?? '')) . ' ' . ((string) ($row['surname'] ?? ''))),
        ];
    }

    /**
     * @param int[] $allowedContextUserIds
     */
    private function issueTokenPair(
        array $user,
        string $ip,
        string $userAgent,
        ?int $impersonatedBy = null,
        array $allowedContextUserIds = []
    ): array {
        $now = time();
        $accessTtl = (int) $this->config['jwt']['access_ttl'];
        $refreshTtl = (int) $this->config['jwt']['refresh_ttl'];

        $payload = [
            'iss' => $this->config['url'],
            'iat' => $now,
            'exp' => $now + $accessTtl,
            'sub' => (int) $user['id'],
            'role' => $user['role'],
            'school_id' => $user['school_id'] !== null ? (int) $user['school_id'] : null,
        ];
        if ($impersonatedBy !== null) {
            $payload['imp_by'] = $impersonatedBy;
        }
        if (count($allowedContextUserIds) > 1) {
            $payload['ctx_ids'] = array_values(array_unique(array_map('intval', $allowedContextUserIds)));
        }

        $accessToken = JWT::encode($payload, $this->config['jwt']['secret'], 'HS256');
        $rawRefresh = bin2hex(random_bytes(40));
        $csrfToken = bin2hex(random_bytes(24));

        $this->refreshTokens->store(
            (int) $user['id'],
            hash('sha256', $rawRefresh),
            date('Y-m-d H:i:s', $now + $refreshTtl),
            $userAgent,
            $ip,
            $impersonatedBy
        );

        return [
            'access_token' => $accessToken,
            'expires_in' => $accessTtl,
            'refresh_token' => $rawRefresh,
            'csrf_token' => $csrfToken,
            'user' => $this->buildUserProfile($user, $impersonatedBy, $allowedContextUserIds),
        ];
    }

    private function recordLoginAttempt(string $identifier, string $ip, bool $success): void
    {
        $this->db->insert('login_attempts', [
            'email' => mb_substr($identifier, 0, 190),
            'ip' => $ip,
            'success' => $success ? 1 : 0,
        ]);
    }
}
