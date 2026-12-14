<?php

declare(strict_types=1);

namespace App\Repositories;

final class UserRepository extends BaseRepository
{
    protected bool $tenantScoped = false;

    protected function table(): string
    {
        return 'users';
    }

    public function findByEmail(string $email): ?array
    {
        $clean = strtolower(trim($email));
        if ($clean === '') {
            return null;
        }
        $row = $this->db->get('users', '*', ['email' => $clean]);
        return is_array($row) ? $row : null;
    }

    /**
     * Returns ALL user accounts across all schools matching a normalized E.164 phone number.
     */
    public function findAllByPhone(string $normalizedPhone): array
    {
        $sql = '
            SELECT u.*, s.name AS school_name, s.city AS school_city,
                   s.is_active AS school_is_active, s.license_starts_at, s.license_expires_at
            FROM users u
            LEFT JOIN schools s ON s.id = u.school_id
            WHERE u.phone = :phone
            ORDER BY (u.role = \'super_admin\') DESC, s.name ASC, u.id ASC
        ';
        return $this->db->query($sql, [':phone' => $normalizedPhone])->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Enforces single registration per phone within the same school for student, teacher, and principal (school_admin).
     */
    public function hasStaffOrStudentPhoneInSchool(
        int $schoolId,
        string $normalizedPhone,
        ?int $excludeUserId = null
    ): bool {
        $sql = "
            SELECT id FROM users
            WHERE school_id = :school_id
              AND phone = :phone
              AND role IN ('student', 'teacher', 'school_admin')
        ";
        $params = [
            ':school_id' => $schoolId,
            ':phone' => $normalizedPhone,
        ];
        if ($excludeUserId !== null && $excludeUserId > 0) {
            $sql .= ' AND id != :exclude_id';
            $params[':exclude_id'] = $excludeUserId;
        }
        $sql .= ' LIMIT 1';

        return $this->db->query($sql, $params)->fetchColumn() !== false;
    }

    /**
     * Finds an existing parent user in the same school by normalized phone so multiple students can share one parent account.
     */
    public function findParentByPhoneInSchool(int $schoolId, string $normalizedPhone): ?array
    {
        $row = $this->db->get('users', '*', [
            'school_id' => $schoolId,
            'role' => 'parent',
            'phone' => $normalizedPhone,
        ]);
        return is_array($row) ? $row : null;
    }

    public function findBySchool(int $schoolId, ?string $role = null): array
    {
        $where = ['school_id' => $schoolId, 'ORDER' => ['name' => 'ASC']];
        if ($role !== null) {
            $where['role'] = $role;
        }
        return $this->db->select('users', [
            'id', 'school_id', 'role', 'name', 'surname', 'email', 'phone', 'is_active', 'last_login_at', 'created_at'
        ], $where) ?: [];
    }

    public function recordFailedLogin(int $userId, int $maxAttempts, int $lockoutMinutes): void
    {
        $user = $this->findById($userId, ['id', 'failed_login_count']);
        if (!$user) {
            return;
        }
        $count = ((int) $user['failed_login_count']) + 1;
        $update = ['failed_login_count' => $count];
        if ($count >= $maxAttempts) {
            $update['locked_until'] = date('Y-m-d H:i:s', time() + ($lockoutMinutes * 60));
            $update['failed_login_count'] = 0;
        }
        $this->db->update('users', $update, ['id' => $userId]);
    }

    public function recordSuccessfulLogin(int $userId): void
    {
        $this->db->update('users', [
            'failed_login_count' => 0,
            'locked_until' => null,
            'last_login_at' => date('Y-m-d H:i:s'),
        ], ['id' => $userId]);
    }
}
