<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PhoneNormalizer;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\SchoolRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class SchoolController
{
    public function __construct(
        private readonly SchoolRepository $schools,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly Medoo $db,
        private readonly UserRepository $users
    ) {
    }

    public function index(Request $request): Response
    {
        $rows = $this->schools->listActive();
        $principalsBySchool = [];
        $principals = $this->db->select('users', [
            'id',
            'school_id',
            'name',
            'surname',
            'email',
            'phone',
            'is_active',
            'last_login_at',
        ], [
            'role' => 'school_admin',
            'ORDER' => ['id' => 'ASC'],
        ]) ?: [];

        foreach ($principals as $p) {
            $sid = (int) ($p['school_id'] ?? 0);
            if ($sid > 0) {
                $principalsBySchool[$sid][] = [
                    'id' => (int) $p['id'],
                    'name' => $p['name'],
                    'surname' => $p['surname'],
                    'full_name' => trim($p['name'] . ' ' . $p['surname']),
                    'email' => $p['email'],
                    'phone' => $p['phone'],
                    'is_active' => (int) $p['is_active'],
                    'last_login_at' => $p['last_login_at'],
                ];
            }
        }

        $studentCounts = [];
        foreach ($this->db->query('SELECT school_id, COUNT(*) AS cnt FROM students GROUP BY school_id')->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $sc) {
            $studentCounts[(int) $sc['school_id']] = (int) $sc['cnt'];
        }
        $examCounts = [];
        foreach ($this->db->query('SELECT school_id, COUNT(*) AS cnt FROM exams GROUP BY school_id')->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $ec) {
            $examCounts[(int) $ec['school_id']] = (int) $ec['cnt'];
        }

        foreach ($rows as &$row) {
            $sid = (int) $row['id'];
            $row['settings'] = is_string($row['settings_json'])
                ? (json_decode($row['settings_json'], true) ?: [])
                : ($row['settings_json'] ?? []);
            unset($row['settings_json']);
            $row = array_merge($row, SchoolRepository::evaluateLicense($row));
            $row['principals'] = $principalsBySchool[$sid] ?? [];
            $row['students_count'] = $studentCounts[$sid] ?? 0;
            $row['exams_count'] = $examCounts[$sid] ?? 0;
        }
        unset($row);

        return Response::ok($rows);
    }

    public function showCurrent(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        $row = $this->schools->findById($schoolId);
        if (!$row) {
            return Response::error('NOT_FOUND', 'Okul bulunamadi.', 404);
        }
        $row['settings'] = is_string($row['settings_json'])
            ? (json_decode($row['settings_json'], true) ?: [])
            : ($row['settings_json'] ?? []);
        unset($row['settings_json']);
        $row = array_merge($row, SchoolRepository::evaluateLicense($row));
        return Response::ok($row);
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $rules = [
            'name' => 'required|min:2|max:191',
            'city' => 'max:100',
            'license_starts_at' => 'date',
            'license_expires_at' => 'date',
            'license_plan' => 'max:50',
        ];
        $hasPrincipal = !empty($input['principal_phone']) || !empty($input['principal_email']) || !empty($input['principal_name']);
        if ($hasPrincipal) {
            $rules['principal_name'] = 'required|min:2|max:100';
            $rules['principal_surname'] = 'required|min:2|max:100';
            $rules['principal_password'] = 'required|min:6|max:100';
            if (!empty($input['principal_email'])) {
                $rules['principal_email'] = 'email|max:191';
            }
        }

        $errors = Validator::validate($input, $rules);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Okul bilgileri gecersiz.', 422, $errors);
        }

        $licenseStarts = !empty($input['license_starts_at']) ? (string) $input['license_starts_at'] : date('Y-m-d');
        $licenseExpires = !empty($input['license_expires_at'])
            ? (string) $input['license_expires_at']
            : date('Y-m-d', strtotime('+1 year'));
        if ($licenseExpires < $licenseStarts) {
            return Response::error('VALIDATION_ERROR', 'Lisans bitis tarihi baslangic tarihinden once olamaz.', 422, [
                'license_expires_at' => 'Bitis tarihi baslangictan sonra olmalidir.',
            ]);
        }

        $principalEmail = null;
        $principalPhone = null;
        if ($hasPrincipal) {
            $rawPPhone = isset($input['principal_phone']) ? trim((string) $input['principal_phone']) : '';
            $rawPEmail = isset($input['principal_email']) ? strtolower(trim((string) $input['principal_email'])) : '';
            if ($rawPPhone === '' && $rawPEmail === '') {
                return Response::error('VALIDATION_ERROR', 'Mudur telefon numarasi zorunludur.', 422, ['principal_phone' => '05XXXXXXXXX formati beklenir.']);
            }
            if ($rawPPhone !== '') {
                $principalPhone = PhoneNormalizer::normalize($rawPPhone);
                if ($principalPhone === null) {
                    return Response::error('VALIDATION_ERROR', 'Gecersiz mudur telefon numarasi.', 422, ['principal_phone' => '05XXXXXXXXX formati beklenir.']);
                }
            }
            if ($rawPEmail !== '') {
                if ($this->users->findByEmail($rawPEmail)) {
                    return Response::error('DUPLICATE_EMAIL', 'Bu mudur e-posta adresi zaten sistemde kayitli.', 409);
                }
                $principalEmail = $rawPEmail;
            }
        }

        $settings = is_array($input['settings'] ?? null) ? $input['settings'] : [
            'primaryColor' => '#2563eb',
            'accentColor' => '#0ea5e9',
        ];

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $id = $this->schools->insert([
                'name' => trim((string) $input['name']),
                'city' => isset($input['city']) ? trim((string) $input['city']) : null,
                'settings_json' => json_encode($settings, JSON_UNESCAPED_UNICODE),
                'is_active' => isset($input['is_active']) ? (int) (bool) $input['is_active'] : 1,
                'license_starts_at' => $licenseStarts,
                'license_expires_at' => $licenseExpires,
                'license_plan' => !empty($input['license_plan']) ? trim((string) $input['license_plan']) : 'standard',
            ]);

            // Auto-initialize default academic year and core subjects so the school is ready immediately
            $year = (int) date('Y');
            $this->db->insert('academic_years', [
                'school_id' => $id,
                'name' => "{$year}-" . ($year + 1),
                'start_date' => "{$year}-09-01",
                'end_date' => ($year + 1) . '-06-20',
                'is_current' => 1,
            ]);

            foreach ([
                ['name' => 'Turkce', 'code' => 'TRK'],
                ['name' => 'Matematik', 'code' => 'MAT'],
                ['name' => 'Fen Bilimleri', 'code' => 'FEN'],
                ['name' => 'Sosyal Bilimler', 'code' => 'SOS'],
            ] as $sub) {
                $this->db->insert('subjects', [
                    'school_id' => $id,
                    'name' => $sub['name'],
                    'code' => $sub['code'],
                ]);
            }

            $createdPrincipal = null;
            if ($hasPrincipal && ($principalPhone !== null || $principalEmail !== null)) {
                $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                $this->db->insert('users', [
                    'school_id' => $id,
                    'role' => 'school_admin',
                    'name' => trim((string) $input['principal_name']),
                    'surname' => trim((string) $input['principal_surname']),
                    'email' => $principalEmail,
                    'phone' => $principalPhone,
                    'password_hash' => password_hash((string) $input['principal_password'], $algo),
                    'is_active' => 1,
                ]);
                $createdPrincipal = [
                    'id' => (int) $this->db->id(),
                    'email' => $principalEmail,
                    'phone' => $principalPhone,
                    'full_name' => trim((string) $input['principal_name'] . ' ' . (string) $input['principal_surname']),
                ];
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('school.create', 'school', $id, null, [
            'name' => $input['name'],
            'license_starts_at' => $licenseStarts,
            'license_expires_at' => $licenseExpires,
            'principal' => $createdPrincipal,
        ], $request->ip());

        $row = $this->schools->findById($id);
        $row['settings'] = is_string($row['settings_json']) ? json_decode($row['settings_json'], true) : [];
        unset($row['settings_json']);
        $row = array_merge($row, SchoolRepository::evaluateLicense($row));
        $row['principals'] = $createdPrincipal ? [$createdPrincipal] : [];

        return Response::created($row);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        if (!$this->context->isSuperAdmin() && $this->context->schoolId() !== $id) {
            return Response::error('FORBIDDEN', 'Yalnizca kendi okulunuzu guncelleyebilirsiniz.', 403);
        }

        $existing = $this->schools->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Okul bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'min:2|max:191',
            'city' => 'max:100',
            'license_starts_at' => 'date',
            'license_expires_at' => 'date',
            'license_plan' => 'max:50',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Okul bilgileri gecersiz.', 422, $errors);
        }

        $update = [];
        if (isset($input['name'])) {
            $update['name'] = trim((string) $input['name']);
        }
        if (array_key_exists('city', $input)) {
            $update['city'] = $input['city'] !== null ? trim((string) $input['city']) : null;
        }
        if (isset($input['settings']) && is_array($input['settings'])) {
            $update['settings_json'] = json_encode($input['settings'], JSON_UNESCAPED_UNICODE);
        }
        if ($this->context->isSuperAdmin()) {
            if (isset($input['is_active'])) {
                $update['is_active'] = (int) (bool) $input['is_active'];
            }
            if (array_key_exists('license_starts_at', $input)) {
                $update['license_starts_at'] = !empty($input['license_starts_at']) ? (string) $input['license_starts_at'] : null;
            }
            if (array_key_exists('license_expires_at', $input)) {
                $update['license_expires_at'] = !empty($input['license_expires_at']) ? (string) $input['license_expires_at'] : null;
            }
            if (isset($input['license_plan'])) {
                $update['license_plan'] = trim((string) $input['license_plan']) ?: 'standard';
            }

            $effStart = $update['license_starts_at'] ?? ($existing['license_starts_at'] ?? null);
            $effEnd = $update['license_expires_at'] ?? ($existing['license_expires_at'] ?? null);
            if ($effStart && $effEnd && $effEnd < $effStart) {
                return Response::error('VALIDATION_ERROR', 'Lisans bitis tarihi baslangic tarihinden once olamaz.', 422, [
                    'license_expires_at' => 'Bitis tarihi baslangictan sonra olmalidir.',
                ]);
            }
        }

        if (!empty($update)) {
            $this->schools->updateById($id, $update);
            $this->audit->record('school.update', 'school', $id, $existing, $update, $request->ip());
        }

        $row = $this->schools->findById($id);
        $row['settings'] = is_string($row['settings_json']) ? json_decode($row['settings_json'], true) : [];
        unset($row['settings_json']);
        return Response::ok(array_merge($row, SchoolRepository::evaluateLicense($row)));
    }

    /**
     * Super Admin creates a school_admin (principal) account for a specific school.
     */
    public function addPrincipal(Request $request): Response
    {
        $schoolId = (int) $request->param('id');
        if (!$this->schools->findById($schoolId)) {
            return Response::error('NOT_FOUND', 'Okul bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:100',
            'surname' => 'required|min:2|max:100',
            'password' => 'required|min:6|max:100',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Mudur bilgileri gecersiz.', 422, $errors);
        }

        $rawPhone = isset($input['phone']) ? trim((string) $input['phone']) : '';
        $rawEmail = isset($input['email']) ? strtolower(trim((string) $input['email'])) : '';
        if ($rawPhone === '' && $rawEmail === '') {
            return Response::error('VALIDATION_ERROR', 'Mudur telefon numarasi zorunludur.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
        }

        $phone = null;
        if ($rawPhone !== '') {
            $phone = PhoneNormalizer::normalize($rawPhone);
            if ($phone === null) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz telefon numarasi.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
            }
            if ($this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phone)) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda zaten kayitli.', 409);
            }
        }

        $email = null;
        if ($rawEmail !== '') {
            if (!filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz e-posta adresi.', 422, ['email' => 'Gecerli bir e-posta girin.']);
            }
            if ($this->users->findByEmail($rawEmail)) {
                return Response::error('DUPLICATE_EMAIL', 'Bu e-posta adresi zaten kullaniliyor.', 409);
            }
            $email = $rawEmail;
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $this->db->insert('users', [
            'school_id' => $schoolId,
            'role' => 'school_admin',
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'email' => $email,
            'phone' => $phone,
            'password_hash' => password_hash((string) $input['password'], $algo),
            'is_active' => 1,
        ]);
        $pid = (int) $this->db->id();
        $this->audit->record('school.principal.create', 'user', $pid, null, ['school_id' => $schoolId, 'phone' => $phone, 'email' => $email], $request->ip());

        return Response::created([
            'id' => $pid,
            'school_id' => $schoolId,
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'full_name' => trim((string) $input['name'] . ' ' . (string) $input['surname']),
            'email' => $email,
            'phone' => $phone,
            'is_active' => 1,
        ]);
    }
}
