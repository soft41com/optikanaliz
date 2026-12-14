<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PhoneNormalizer;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\ClassRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class StudentController
{
    public function __construct(
        private readonly StudentRepository $students,
        private readonly ClassRepository $classes,
        private readonly AuditService $audit,
        private readonly RequestContext $context,
        private readonly TeacherAssignmentRepository $teacherAssignments,
        private readonly UserRepository $users,
        private readonly Medoo $db
    ) {
    }

    public function index(Request $request): Response
    {
        $page = max(1, (int) ($request->query('page', 1)));
        $perPage = max(5, min(200, (int) ($request->query('per_page', 25))));
        $q = $request->query('q');
        $classParam = $request->query('class_id');
        $classId = ($classParam !== null && ctype_digit((string) $classParam)) ? (int) $classParam : null;
        $sortBy = (string) $request->query('sort_by', 'student_no');
        $sortDir = (string) $request->query('sort_dir', 'ASC');

        $allowedClassIds = null;
        $assignedClasses = null;
        if ($this->context->role() === 'teacher') {
            $teacherId = (int) $this->context->userId();
            $allowedClassIds = $this->teacherAssignments->getAssignedClassIds($teacherId);
            $assignedClasses = $this->teacherAssignments->getAssignedClassesDetailed($teacherId);
            if ($classId !== null && !in_array($classId, $allowedClassIds, true)) {
                $allowedClassIds = [];
            }
        }

        $result = $this->students->paginate(
            $page,
            $perPage,
            is_string($q) ? $q : null,
            $classId,
            $sortBy,
            $sortDir,
            $allowedClassIds
        );

        $meta = [
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
            'total_pages' => $result['total_pages'],
        ];
        if ($assignedClasses !== null) {
            $meta['assigned_classes'] = $assignedClasses;
        }

        return Response::ok($result['items'], $meta);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id');
        $student = $this->students->findById($id);
        if (!$student) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        if ($this->context->role() === 'teacher') {
            $assigned = $this->teacherAssignments->getAssignedClassIds((int) $this->context->userId());
            $stClass = $student['class_id'] !== null ? (int) $student['class_id'] : null;
            if ($stClass === null || !in_array($stClass, $assigned, true)) {
                return Response::error('FORBIDDEN', 'Yalnizca atandiginiz siniflardaki ogrencileri detayli gorebilirsiniz.', 403);
            }
        }

        return Response::ok($student);
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'student_no' => 'required|min:2|max:32',
            'name' => 'required|min:2|max:100',
            'surname' => 'required|min:2|max:100',
            'class_id' => 'integer',
            'birth_year' => 'integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Ogrenci bilgileri gecersiz.', 422, $errors);
        }

        $studentNo = trim((string) $input['student_no']);
        if ($this->students->findByStudentNo($studentNo)) {
            return Response::error('DUPLICATE_STUDENT_NO', 'Bu ogrenci numarasi okulunuzda zaten kayitli.', 409);
        }

        $classId = !empty($input['class_id']) ? (int) $input['class_id'] : null;
        if ($classId !== null && !$this->classes->findById($classId)) {
            return Response::error('NOT_FOUND', 'Secilen sinif bulunamadi.', 404);
        }

        [$phones, $phoneErrors] = $this->extractPhones($input);
        if (!empty($phoneErrors)) {
            return Response::error('VALIDATION_ERROR', 'Telefon numaralarini kontrol edin.', 422, $phoneErrors);
        }

        $schoolId = $this->context->requireSchoolId();
        if ($phones['phone_student'] !== null) {
            if ($this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phones['phone_student'])
                || $this->db->has('students', ['school_id' => $schoolId, 'phone_student' => $phones['phone_student']])
            ) {
                return Response::error('DUPLICATE_PHONE', 'Bu ogrenci telefon numarasi bu kurumda zaten kayitli.', 409);
            }
        }

        $id = $this->students->insert([
            'student_no' => $studentNo,
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'class_id' => $classId,
            'birth_year' => !empty($input['birth_year']) ? (int) $input['birth_year'] : null,
            'phone_student' => $phones['phone_student'],
            'phone_parent1' => $phones['phone_parent1'],
            'phone_parent2' => $phones['phone_parent2'],
            'kvkk_consent_at' => !empty($input['kvkk_consent']) ? date('Y-m-d H:i:s') : null,
        ]);

        $this->audit->record('student.create', 'student', $id, null, ['student_no' => $studentNo], $request->ip());
        return Response::created($this->students->findById($id));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->students->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'student_no' => 'required|min:2|max:32',
            'name' => 'required|min:2|max:100',
            'surname' => 'required|min:2|max:100',
            'class_id' => 'integer',
            'birth_year' => 'integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Ogrenci bilgileri gecersiz.', 422, $errors);
        }

        $studentNo = trim((string) $input['student_no']);
        $dup = $this->students->findByStudentNo($studentNo);
        if ($dup && (int) $dup['id'] !== $id) {
            return Response::error('DUPLICATE_STUDENT_NO', 'Bu ogrenci numarasi baska bir ogrenciye ait.', 409);
        }

        $classId = !empty($input['class_id']) ? (int) $input['class_id'] : null;
        if ($classId !== null && !$this->classes->findById($classId)) {
            return Response::error('NOT_FOUND', 'Secilen sinif bulunamadi.', 404);
        }

        [$phones, $phoneErrors] = $this->extractPhones($input);
        if (!empty($phoneErrors)) {
            return Response::error('VALIDATION_ERROR', 'Telefon numaralarini kontrol edin.', 422, $phoneErrors);
        }

        $schoolId = $this->context->requireSchoolId();
        if ($phones['phone_student'] !== null) {
            $excludeUid = !empty($existing['user_id']) ? (int) $existing['user_id'] : null;
            if ($this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phones['phone_student'], $excludeUid)) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda baska bir kullanicida kayitli.', 409);
            }
            $otherStudent = $this->db->get('students', 'id', [
                'school_id' => $schoolId,
                'phone_student' => $phones['phone_student'],
                'id[!]' => $id,
            ]);
            if ($otherStudent) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda baska bir ogrencide kayitli.', 409);
            }
        }

        $update = [
            'student_no' => $studentNo,
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'class_id' => $classId,
            'birth_year' => !empty($input['birth_year']) ? (int) $input['birth_year'] : null,
            'phone_student' => $phones['phone_student'],
            'phone_parent1' => $phones['phone_parent1'],
            'phone_parent2' => $phones['phone_parent2'],
        ];

        $this->students->updateById($id, $update);
        $this->audit->record('student.update', 'student', $id, $existing, $update, $request->ip());
        return Response::ok($this->students->findById($id));
    }

    /**
     * School Admin creates or links a login account (role = student) for an existing student record.
     * Supports phone-based login (primary) with per-school uniqueness enforcement.
     */
    public function createAccount(Request $request): Response
    {
        $id = (int) $request->param('id');
        $student = $this->students->findById($id);
        if (!$student) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'password' => 'required|min:6|max:100',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Giris hesabi bilgileri gecersiz.', 422, $errors);
        }

        $rawPhone = isset($input['phone']) ? trim((string) $input['phone']) : trim((string) ($student['phone_student'] ?? ''));
        $rawEmail = isset($input['email']) ? strtolower(trim((string) $input['email'])) : '';
        if ($rawPhone === '' && $rawEmail === '') {
            return Response::error('VALIDATION_ERROR', 'Ogrenci telefon numarasi zorunludur.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
        }

        $schoolId = $this->context->requireSchoolId();
        $excludeUid = !empty($student['user_id']) ? (int) $student['user_id'] : null;

        $phone = null;
        if ($rawPhone !== '') {
            $phone = PhoneNormalizer::normalize($rawPhone);
            if ($phone === null) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz telefon numarasi.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
            }
            if ($this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phone, $excludeUid)) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda zaten kayitli.', 409);
            }
            $otherStudent = $this->db->get('students', 'id', [
                'school_id' => $schoolId,
                'phone_student' => $phone,
                'id[!]' => $id,
            ]);
            if ($otherStudent) {
                return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda baska bir ogrenciye ait.', 409);
            }
        }

        $email = null;
        if ($rawEmail !== '') {
            if (!filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz e-posta adresi.', 422, ['email' => 'Gecerli bir e-posta girin.']);
            }
            $existingUser = $this->users->findByEmail($rawEmail);
            if ($existingUser && (int) $existingUser['id'] !== (int) ($student['user_id'] ?? 0)) {
                return Response::error('DUPLICATE_EMAIL', 'Bu e-posta adresi zaten kullaniliyor.', 409);
            }
            $email = $rawEmail;
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $hash = password_hash((string) $input['password'], $algo);

        if (!empty($student['user_id'])) {
            $uid = (int) $student['user_id'];
            $updateUser = [
                'password_hash' => $hash,
                'is_active' => 1,
            ];
            if ($phone !== null) {
                $updateUser['phone'] = $phone;
            }
            if (array_key_exists('email', $input)) {
                $updateUser['email'] = $email;
            }
            $this->db->update('users', $updateUser, ['id' => $uid, 'school_id' => $schoolId]);
            if ($phone !== null) {
                $this->students->updateById($id, ['phone_student' => $phone]);
            }
        } else {
            $this->db->insert('users', [
                'school_id' => $schoolId,
                'role' => 'student',
                'name' => $student['name'],
                'surname' => $student['surname'],
                'email' => $email,
                'phone' => $phone,
                'password_hash' => $hash,
                'is_active' => 1,
            ]);
            $uid = (int) $this->db->id();
            $stUpdate = ['user_id' => $uid];
            if ($phone !== null) {
                $stUpdate['phone_student'] = $phone;
            }
            $this->students->updateById($id, $stUpdate);
        }

        $this->audit->record('student.account.upsert', 'student', $id, null, ['phone' => $phone, 'email' => $email], $request->ip());
        return Response::ok(['student_id' => $id, 'user_id' => $uid, 'phone' => $phone, 'email' => $email]);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->students->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $this->students->deleteById($id);
        $this->audit->record('student.delete', 'student', $id, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }

    private function extractPhones(array $input): array
    {
        $phones = [];
        $errors = [];
        foreach (['phone_student', 'phone_parent1', 'phone_parent2'] as $field) {
            $raw = isset($input[$field]) ? trim((string) $input[$field]) : '';
            if ($raw === '') {
                $phones[$field] = null;
                continue;
            }
            $norm = PhoneNormalizer::normalize($raw);
            if ($norm === null) {
                $errors[$field] = 'Gecersiz cep telefonu (05XXXXXXXXX).';
            }
            $phones[$field] = $norm;
        }
        return [$phones, $errors];
    }
}
