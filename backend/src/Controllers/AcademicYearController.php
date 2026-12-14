<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\AcademicYearRepository;
use App\Repositories\ClassRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class AcademicYearController
{
    public function __construct(
        private readonly AcademicYearRepository $years,
        private readonly ClassRepository $classes,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::ok($this->years->listAll());
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:4|max:50',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Egitim yili bilgileri gecersiz.', 422, $errors);
        }

        $name = trim((string) $input['name']);
        if ($this->years->findOne('id', ['name' => $name])) {
            return Response::error('DUPLICATE_YEAR', 'Bu isimde bir egitim-ogretim yili zaten mevcut.', 409);
        }

        $isCurrent = !empty($input['is_current']) ? 1 : 0;
        $id = $this->years->insert([
            'name' => $name,
            'start_date' => (string) $input['start_date'],
            'end_date' => (string) $input['end_date'],
            'is_current' => 0,
        ]);

        if ($isCurrent) {
            $this->years->setCurrent($id);
        }

        $this->audit->record('academic_year.create', 'academic_year', $id, null, $input, $request->ip());
        return Response::created($this->years->findById($id));
    }

    public function setCurrent(Request $request): Response
    {
        $id = (int) $request->param('id');
        $year = $this->years->findById($id);
        if (!$year) {
            return Response::error('NOT_FOUND', 'Egitim yili bulunamadi.', 404);
        }

        $this->years->setCurrent($id);
        $this->audit->record('academic_year.set_current', 'academic_year', $id, null, ['is_current' => 1], $request->ip());
        return Response::ok($this->years->findById($id));
    }

    /**
     * Year-end class promotion: copies classes (grade + 1) to target academic year
     * and moves students up one grade (students in max_grade e.g. 12 become graduated / class_id = null).
     */
    public function promote(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'from_year_id' => 'required|integer',
            'to_year_id' => 'required|integer',
            'max_grade' => 'integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sinif yukseltme parametreleri gecersiz.', 422, $errors);
        }

        $fromYearId = (int) $input['from_year_id'];
        $toYearId = (int) $input['to_year_id'];
        $maxGrade = isset($input['max_grade']) ? (int) $input['max_grade'] : 12;

        if ($fromYearId === $toYearId) {
            return Response::error('INVALID_PROMOTION', 'Kaynak ve hedef egitim yili farkli olmalidir.', 422);
        }

        if (!$this->years->findById($fromYearId) || !$this->years->findById($toYearId)) {
            return Response::error('NOT_FOUND', 'Secilen egitim yillarindan biri bulunamadi.', 404);
        }

        $schoolId = $this->context->requireSchoolId();
        $sourceClasses = $this->classes->findAll('*', ['academic_year_id' => $fromYearId]);

        $createdClasses = 0;
        $promotedStudents = 0;
        $graduatedStudents = 0;

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            foreach ($sourceClasses as $cls) {
                $grade = (int) $cls['grade'];
                $section = (string) $cls['section'];
                $oldClassId = (int) $cls['id'];

                if ($grade >= $maxGrade) {
                    $stmt = $this->db->update('students', ['class_id' => null], [
                        'school_id' => $schoolId,
                        'class_id' => $oldClassId,
                    ]);
                    $graduatedStudents += $stmt ? $stmt->rowCount() : 0;
                    continue;
                }

                $nextGrade = $grade + 1;
                $targetClass = $this->classes->findByGradeSection($toYearId, $nextGrade, $section);
                if (!$targetClass) {
                    $newClassId = $this->classes->insert([
                        'school_id' => $schoolId,
                        'academic_year_id' => $toYearId,
                        'grade' => $nextGrade,
                        'section' => $section,
                    ]);
                    $createdClasses++;
                } else {
                    $newClassId = (int) $targetClass['id'];
                }

                $stmt = $this->db->update('students', ['class_id' => $newClassId], [
                    'school_id' => $schoolId,
                    'class_id' => $oldClassId,
                ]);
                $promotedStudents += $stmt ? $stmt->rowCount() : 0;
            }

            $this->years->setCurrent($toYearId);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $summary = [
            'from_year_id' => $fromYearId,
            'to_year_id' => $toYearId,
            'created_classes' => $createdClasses,
            'promoted_students' => $promotedStudents,
            'graduated_students' => $graduatedStudents,
        ];
        $this->audit->record('academic_year.promote', 'academic_year', $toYearId, null, $summary, $request->ip());

        return Response::ok($summary);
    }
}
