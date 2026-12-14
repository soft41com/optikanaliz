<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PhoneNormalizer;
use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\ClassRepository;
use App\Repositories\SubjectRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Repositories\UserRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class TeacherController
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly TeacherAssignmentRepository $assignments,
        private readonly ClassRepository $classes,
        private readonly SubjectRepository $subjects,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        return Response::ok([
            'teachers' => $this->users->findBySchool($schoolId, 'teacher'),
            'assignments' => $this->assignments->listDetailed(),
        ]);
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:100',
            'surname' => 'required|min:2|max:100',
            'password' => 'required|min:6|max:100',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Ogretmen bilgileri gecersiz.', 422, $errors);
        }

        $rawPhone = isset($input['phone']) ? trim((string) $input['phone']) : '';
        $rawEmail = isset($input['email']) ? strtolower(trim((string) $input['email'])) : '';

        if ($rawPhone === '' && $rawEmail === '') {
            return Response::error('VALIDATION_ERROR', 'Telefon numarasi zorunludur.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
        }

        $phone = null;
        if ($rawPhone !== '') {
            $phone = PhoneNormalizer::normalize($rawPhone);
            if ($phone === null) {
                return Response::error('VALIDATION_ERROR', 'Gecersiz telefon numarasi.', 422, ['phone' => '05XXXXXXXXX formati beklenir.']);
            }
        }

        $schoolId = $this->context->requireSchoolId();
        if ($phone !== null && $this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phone)) {
            return Response::error('DUPLICATE_PHONE', 'Bu telefon numarasi bu kurumda zaten kayitli.', 409);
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
            'role' => 'teacher',
            'name' => trim((string) $input['name']),
            'surname' => trim((string) $input['surname']),
            'email' => $email,
            'phone' => $phone,
            'password_hash' => password_hash((string) $input['password'], $algo),
            'is_active' => 1,
        ]);
        $id = (int) $this->db->id();

        $this->audit->record('teacher.create', 'user', $id, null, ['phone' => $phone, 'email' => $email], $request->ip());
        $created = $this->users->findById($id, ['id', 'school_id', 'role', 'name', 'surname', 'email', 'phone', 'is_active', 'created_at']);
        return Response::created($created);
    }

    public function toggleActive(Request $request): Response
    {
        $id = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        $teacher = $this->db->get('users', ['id', 'is_active'], [
            'id' => $id,
            'school_id' => $schoolId,
            'role' => 'teacher',
        ]);
        if (!$teacher) {
            return Response::error('NOT_FOUND', 'Ogretmen bulunamadi.', 404);
        }

        $newState = ((int) $teacher['is_active']) ? 0 : 1;
        $this->db->update('users', ['is_active' => $newState], ['id' => $id, 'school_id' => $schoolId]);
        $this->audit->record('teacher.toggle_active', 'user', $id, ['is_active' => $teacher['is_active']], ['is_active' => $newState], $request->ip());
        return Response::ok(['id' => $id, 'is_active' => $newState]);
    }

    public function assign(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'teacher_id' => 'required|integer',
            'class_id' => 'required|integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Atama bilgileri gecersiz.', 422, $errors);
        }

        $schoolId = $this->context->requireSchoolId();
        $teacherId = (int) $input['teacher_id'];
        $classId = (int) $input['class_id'];
        $subjectId = isset($input['subject_id']) && $input['subject_id'] !== '' && $input['subject_id'] !== null
            ? (int) $input['subject_id']
            : null;

        $teacher = $this->db->get('users', 'id', ['id' => $teacherId, 'school_id' => $schoolId, 'role' => 'teacher']);
        if (!$teacher || !$this->classes->findById($classId) || ($subjectId !== null && !$this->subjects->findById($subjectId))) {
            return Response::error('NOT_FOUND', 'Ogretmen, sinif veya ders bulunamadi.', 404);
        }

        $existsWhere = [
            'teacher_id' => $teacherId,
            'class_id' => $classId,
            'subject_id' => $subjectId,
        ];
        $exists = $this->assignments->findOne('id', $existsWhere);
        if ($exists) {
            return Response::error('DUPLICATE_ASSIGNMENT', 'Bu atama zaten mevcut.', 409);
        }

        $id = $this->assignments->insert([
            'teacher_id' => $teacherId,
            'class_id' => $classId,
            'subject_id' => $subjectId,
        ]);
        $this->audit->record('teacher.assign', 'teachers_classes_subjects', $id, null, $input, $request->ip());
        return Response::created(['id' => $id, 'teacher_id' => $teacherId, 'class_id' => $classId, 'subject_id' => $subjectId]);
    }

    /**
     * Multi-select sync: assign multiple teachers to a specific class.
     * PUT /api/v1/classes/{id}/teachers  { teacher_ids: int[], subject_id?: int|null }
     */
    public function syncClassTeachers(Request $request): Response
    {
        $classId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        if (!$this->classes->findById($classId)) {
            return Response::error('NOT_FOUND', 'Sinif bulunamadi.', 404);
        }

        $input = $request->json();
        $rawTeacherIds = $input['teacher_ids'] ?? null;
        if (!is_array($rawTeacherIds)) {
            return Response::error('VALIDATION_ERROR', 'teacher_ids dizi formatinda olmalidir.', 422);
        }

        $teacherIds = array_values(array_unique(array_filter(array_map('intval', $rawTeacherIds), static fn (int $x) => $x > 0)));
        if (!empty($teacherIds)) {
            $validCount = (int) $this->db->count('users', [
                'id' => $teacherIds,
                'school_id' => $schoolId,
                'role' => 'teacher',
            ]);
            if ($validCount !== count($teacherIds)) {
                return Response::error('NOT_FOUND', 'Secilen ogretmenlerden biri bu okula ait degil.', 404);
            }
        }

        $subjectId = isset($input['subject_id']) && $input['subject_id'] !== '' && $input['subject_id'] !== null
            ? (int) $input['subject_id']
            : null;
        if ($subjectId !== null && !$this->subjects->findById($subjectId)) {
            return Response::error('NOT_FOUND', 'Secilen ders bulunamadi.', 404);
        }

        $this->assignments->syncTeachersForClass($classId, $teacherIds, $subjectId);
        $this->audit->record('class.sync_teachers', 'classes', $classId, null, [
            'teacher_ids' => $teacherIds,
            'subject_id' => $subjectId,
        ], $request->ip());

        return Response::ok([
            'class_id' => $classId,
            'teacher_ids' => $teacherIds,
            'assignments' => $this->assignments->listDetailed(),
        ]);
    }

    /**
     * Multi-select sync: assign multiple classes to a specific teacher.
     * PUT /api/v1/teachers/{id}/classes  { class_ids: int[], subject_id?: int|null }
     */
    public function syncTeacherClasses(Request $request): Response
    {
        $teacherId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        $teacher = $this->db->get('users', 'id', [
            'id' => $teacherId,
            'school_id' => $schoolId,
            'role' => 'teacher',
        ]);
        if (!$teacher) {
            return Response::error('NOT_FOUND', 'Ogretmen bulunamadi.', 404);
        }

        $input = $request->json();
        $rawClassIds = $input['class_ids'] ?? null;
        if (!is_array($rawClassIds)) {
            return Response::error('VALIDATION_ERROR', 'class_ids dizi formatinda olmalidir.', 422);
        }

        $classIds = array_values(array_unique(array_filter(array_map('intval', $rawClassIds), static fn (int $x) => $x > 0)));
        if (!empty($classIds)) {
            $validCount = (int) $this->db->count('classes', [
                'id' => $classIds,
                'school_id' => $schoolId,
            ]);
            if ($validCount !== count($classIds)) {
                return Response::error('NOT_FOUND', 'Secilen siniflardan biri bu okula ait degil.', 404);
            }
        }

        $subjectId = isset($input['subject_id']) && $input['subject_id'] !== '' && $input['subject_id'] !== null
            ? (int) $input['subject_id']
            : null;
        if ($subjectId !== null && !$this->subjects->findById($subjectId)) {
            return Response::error('NOT_FOUND', 'Secilen ders bulunamadi.', 404);
        }

        $this->assignments->syncClassesForTeacher($teacherId, $classIds, $subjectId);
        $this->audit->record('teacher.sync_classes', 'users', $teacherId, null, [
            'class_ids' => $classIds,
            'subject_id' => $subjectId,
        ], $request->ip());

        return Response::ok([
            'teacher_id' => $teacherId,
            'class_ids' => $classIds,
            'assignments' => $this->assignments->listDetailed(),
        ]);
    }

    public function removeAssignment(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->assignments->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Atama bulunamadi.', 404);
        }
        $this->assignments->deleteById($id);
        $this->audit->record('teacher.unassign', 'teachers_classes_subjects', $id, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }
}
