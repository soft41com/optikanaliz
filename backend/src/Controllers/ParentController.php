<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PhoneNormalizer;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\StudentRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use Medoo\Medoo;

/**
 * School Admin controller for managing parent accounts and linking one or multiple students per parent.
 * Parents can be created or linked directly from the Students list by phone number; if a parent with
 * that phone already exists in the school, the existing parent account is seamlessly linked to the student.
 */
final class ParentController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly StudentRepository $students,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        $parents = $this->users->findBySchool($schoolId, 'parent');

        $links = $this->db->query(
            'SELECT p.id AS link_id, p.user_id, p.student_id, p.relation,
                    s.student_no, s.name AS student_name, s.surname AS student_surname,
                    c.grade AS class_grade, c.section AS class_section
             FROM parents p
             INNER JOIN students s ON s.id = p.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE p.school_id = :school_id
             ORDER BY s.name ASC, s.surname ASC',
            [':school_id' => $schoolId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $byParent = [];
        foreach ($links as $l) {
            $uid = (int) $l['user_id'];
            $byParent[$uid][] = [
                'link_id' => (int) $l['link_id'],
                'student_id' => (int) $l['student_id'],
                'student_no' => $l['student_no'],
                'full_name' => trim($l['student_name'] . ' ' . $l['student_surname']),
                'class_label' => ($l['class_grade'] && $l['class_section'])
                    ? ($l['class_grade'] . '-' . $l['class_section'])
                    : '—',
                'relation' => $l['relation'],
            ];
        }

        foreach ($parents as &$p) {
            $p['id'] = (int) $p['id'];
            $p['is_active'] = (int) $p['is_active'];
            $p['children'] = $byParent[$p['id']] ?? [];
        }
        unset($p);

        return Response::ok($parents);
    }

    /**
     * Looks up an existing parent account in the current school by phone number.
     * GET /api/v1/parents/lookup?phone=05XXXXXXXXX
     */
    public function lookupByPhone(Request $request): Response
    {
        $rawPhone = trim((string) $request->query('phone', ''));
        $phone = PhoneNormalizer::normalize($rawPhone);
        if ($phone === null) {
            return Response::ok(['found' => false, 'parent' => null]);
        }

        $schoolId = $this->context->requireSchoolId();
        $parent = $this->users->findParentByPhoneInSchool($schoolId, $phone);
        if (!$parent) {
            return Response::ok(['found' => false, 'parent' => null]);
        }

        $children = $this->students->findForParentUser((int) $parent['id']);
        return Response::ok([
            'found' => true,
            'parent' => [
                'id' => (int) $parent['id'],
                'name' => $parent['name'],
                'surname' => $parent['surname'],
                'full_name' => trim($parent['name'] . ' ' . $parent['surname']),
                'phone' => $parent['phone'],
                'email' => $parent['email'],
                'children' => $children,
            ],
        ]);
    }

    /**
     * Defines/links a parent directly from the Students list for a specific student.
     * POST /api/v1/students/{id}/parents
     * If a parent account with the given phone number already exists in this school, reuses it and links this student!
     */
    public function attachToStudent(Request $request): Response
    {
        $studentId = (int) $request->param('id');
        $student = $this->students->findById($studentId);
        if (!$student) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $input = $request->json();
        $rawPhone = trim((string) ($input['phone'] ?? ''));
        $phone = PhoneNormalizer::normalize($rawPhone);
        if ($phone === null) {
            return Response::error('VALIDATION_ERROR', 'Gecerli bir veli telefon numarasi girin (05XXXXXXXXX).', 422, [
                'phone' => '05XXXXXXXXX formati beklenir.',
            ]);
        }

        $schoolId = $this->context->requireSchoolId();
        $relation = trim((string) ($input['relation'] ?? 'Veli')) ?: 'Veli';

        $existingParent = $this->users->findParentByPhoneInSchool($schoolId, $phone);
        $reused = false;

        if ($existingParent) {
            $parentId = (int) $existingParent['id'];
            $reused = true;
            if ($this->db->has('parents', ['user_id' => $parentId, 'student_id' => $studentId])) {
                return Response::error('DUPLICATE_LINK', 'Bu telefon numarasina ait veli zaten bu ogrenciye bagli.', 409);
            }
        } else {
            $errors = Validator::validate($input, [
                'name' => 'required|min:2|max:100',
                'surname' => 'required|min:2|max:100',
                'password' => 'required|min:6|max:100',
            ]);
            if (!empty($errors)) {
                return Response::error('VALIDATION_ERROR', 'Yeni veli icin ad, soyad ve en az 6 karakterli parola zorunludur.', 422, $errors);
            }

            $email = null;
            $rawEmail = isset($input['email']) ? strtolower(trim((string) $input['email'])) : '';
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
                'role' => 'parent',
                'name' => trim((string) $input['name']),
                'surname' => trim((string) $input['surname']),
                'email' => $email,
                'phone' => $phone,
                'password_hash' => password_hash((string) $input['password'], $algo),
                'is_active' => 1,
            ]);
            $parentId = (int) $this->db->id();
        }

        $this->db->insert('parents', [
            'school_id' => $schoolId,
            'user_id' => $parentId,
            'student_id' => $studentId,
            'relation' => $relation,
        ]);
        $linkId = (int) $this->db->id();

        if (empty($student['phone_parent1'])) {
            $this->students->updateById($studentId, ['phone_parent1' => $phone]);
        }

        $this->audit->record('parent.attach_student', 'parents', $linkId, null, [
            'parent_user_id' => $parentId,
            'student_id' => $studentId,
            'phone' => $phone,
            'reused_existing_parent' => $reused,
        ], $request->ip());

        $parentRow = $this->users->findById($parentId, ['id', 'school_id', 'role', 'name', 'surname', 'email', 'phone', 'is_active']);
        return Response::created([
            'link_id' => $linkId,
            'student_id' => $studentId,
            'relation' => $relation,
            'reused_existing_parent' => $reused,
            'parent' => $parentRow,
        ]);
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $rawPhone = isset($input['phone']) ? trim((string) $input['phone']) : '';
        $rawEmail = isset($input['email']) ? strtolower(trim((string) $input['email'])) : '';

        if ($rawPhone === '' && $rawEmail === '') {
            return Response::error('VALIDATION_ERROR', 'Veli telefon numarasi zorunludur.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
        }

        $phone = null;
        if ($rawPhone !== '') {
            $phone = PhoneNormalizer::normalize($rawPhone);
            if ($phone === null) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz telefon numarasi.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
            }
        }

        $schoolId = $this->context->requireSchoolId();
        $relation = trim((string) ($input['relation'] ?? 'Veli')) ?: 'Veli';
        $studentIds = is_array($input['student_ids'] ?? null) ? array_unique(array_map('intval', $input['student_ids'])) : [];

        // If a parent with this phone already exists in this school, reuse it and link any supplied students!
        $existingParent = $phone !== null ? $this->users->findParentByPhoneInSchool($schoolId, $phone) : null;
        if ($existingParent) {
            $parentId = (int) $existingParent['id'];
            $linkedCount = 0;
            foreach ($studentIds as $sid) {
                if ($sid > 0 && $this->students->findById($sid) && !$this->db->has('parents', ['user_id' => $parentId, 'student_id' => $sid])) {
                    $this->db->insert('parents', [
                        'school_id' => $schoolId,
                        'user_id' => $parentId,
                        'student_id' => $sid,
                        'relation' => $relation,
                    ]);
                    $linkedCount++;
                }
            }
            if (empty($studentIds)) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasina ait veli hesabi zaten mevcut. Ogrenci satirindan baglayabilirsiniz.', 409);
            }
            $created = $this->users->findById($parentId, ['id', 'school_id', 'role', 'name', 'surname', 'email', 'phone', 'is_active', 'created_at']);
            $created['reused_existing_parent'] = true;
            $created['linked_count'] = $linkedCount;
            return Response::created($created);
        }

        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:100',
            'surname' => 'required|min:2|max:100',
            'password' => 'required|min:6|max:100',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Veli bilgileri gecersiz.', 422, $errors);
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
            'role' => 'parent',
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'email' => $email,
            'phone' => $phone,
            'password_hash' => password_hash((string) $input['password'], $algo),
            'is_active' => 1,
        ]);
        $parentId = (int) $this->db->id();

        foreach ($studentIds as $sid) {
            if ($sid > 0 && $this->students->findById($sid)) {
                $this->db->insert('parents', [
                    'school_id' => $schoolId,
                    'user_id' => $parentId,
                    'student_id' => $sid,
                    'relation' => $relation,
                ]);
            }
        }

        $this->audit->record('parent.create', 'user', $parentId, null, [
            'phone' => $phone,
            'email' => $email,
            'student_ids' => $studentIds,
        ], $request->ip());

        $created = $this->users->findById($parentId, ['id', 'school_id', 'role', 'name', 'surname', 'email', 'phone', 'is_active', 'created_at']);
        return Response::created($created);
    }

    public function linkStudent(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'parent_user_id' => 'required|integer',
            'student_id' => 'required|integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Veli ve ogrenci secimi gecersiz.', 422, $errors);
        }

        $schoolId = $this->context->requireSchoolId();
        $parentId = (int) $input['parent_user_id'];
        $studentId = (int) $input['student_id'];
        $relation = trim((string) ($input['relation'] ?? 'Veli')) ?: 'Veli';

        $parent = $this->db->get('users', 'id', ['id' => $parentId, 'school_id' => $schoolId, 'role' => 'parent']);
        if (!$parent || !$this->students->findById($studentId)) {
            return Response::error('NOT_FOUND', 'Veli veya ogrenci bulunamadi.', 404);
        }

        if ($this->db->has('parents', ['user_id' => $parentId, 'student_id' => $studentId])) {
            return Response::error('DUPLICATE_LINK', 'Bu ogrenci zaten bu veliye bagli.', 409);
        }

        $this->db->insert('parents', [
            'school_id' => $schoolId,
            'user_id' => $parentId,
            'student_id' => $studentId,
            'relation' => $relation,
        ]);
        $linkId = (int) $this->db->id();
        $this->audit->record('parent.link', 'parents', $linkId, null, [
            'parent_user_id' => $parentId,
            'student_id' => $studentId,
            'relation' => $relation,
        ], $request->ip());

        return Response::created([
            'link_id' => $linkId,
            'parent_user_id' => $parentId,
            'student_id' => $studentId,
            'relation' => $relation,
        ]);
    }

    public function unlinkStudent(Request $request): Response
    {
        $linkId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        $existing = $this->db->get('parents', '*', ['id' => $linkId, 'school_id' => $schoolId]);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Veli-ogrenci baglantisi bulunamadi.', 404);
        }
        $this->db->delete('parents', ['id' => $linkId, 'school_id' => $schoolId]);
        $this->audit->record('parent.unlink', 'parents', $linkId, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }

    public function toggleActive(Request $request): Response
    {
        $id = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        $parent = $this->db->get('users', ['id', 'is_active'], [
            'id' => $id,
            'school_id' => $schoolId,
            'role' => 'parent',
        ]);
        if (!$parent) {
            return Response::error('NOT_FOUND', 'Veli hesabi bulunamadi.', 404);
        }

        $newState = ((int) $parent['is_active']) ? 0 : 1;
        $this->db->update('users', ['is_active' => $newState], ['id' => $id, 'school_id' => $schoolId]);
        $this->audit->record('parent.toggle_active', 'user', $id, ['is_active' => $parent['is_active']], ['is_active' => $newState], $request->ip());
        return Response::ok(['id' => $id, 'is_active' => $newState]);
    }
}
