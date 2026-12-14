<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\AcademicYearRepository;
use App\Repositories\ClassRepository;
use App\Services\AuditService;

final class ClassController
{
    public function __construct(
        private readonly ClassRepository $classes,
        private readonly AcademicYearRepository $years,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        $yearParam = $request->query('academic_year_id');
        $yearId = ($yearParam !== null && ctype_digit((string) $yearParam)) ? (int) $yearParam : null;
        return Response::ok($this->classes->listWithStats($yearId));
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'grade' => 'required|integer',
            'section' => 'required|min:1|max:20',
            'academic_year_id' => 'integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sinif bilgileri gecersiz.', 422, $errors);
        }

        $grade = (int) $input['grade'];
        if ($grade < 1 || $grade > 13) {
            return Response::error('VALIDATION_ERROR', 'Sinif duzeyi 1 ile 13 arasinda olmalidir.', 422, ['grade' => '1-13 arasi olmalidir.']);
        }

        $section = strtoupper(trim((string) $input['section']));
        $yearId = isset($input['academic_year_id']) ? (int) $input['academic_year_id'] : null;
        if (!$yearId) {
            $current = $this->years->findCurrent();
            if (!$current) {
                return Response::error('NO_ACTIVE_YEAR', 'Once aktif bir egitim-ogretim yili tanimlayin.', 422);
            }
            $yearId = (int) $current['id'];
        } elseif (!$this->years->findById($yearId)) {
            return Response::error('NOT_FOUND', 'Secilen egitim yili bulunamadi.', 404);
        }

        if ($this->classes->findByGradeSection($yearId, $grade, $section)) {
            return Response::error('DUPLICATE_CLASS', 'Bu egitim yilinda ayni sinif/sube zaten kayitli.', 409);
        }

        $id = $this->classes->insert([
            'academic_year_id' => $yearId,
            'grade' => $grade,
            'section' => $section,
        ]);

        $this->audit->record('class.create', 'class', $id, null, ['grade' => $grade, 'section' => $section], $request->ip());
        return Response::created($this->classes->findById($id));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->classes->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Sinif bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'grade' => 'required|integer',
            'section' => 'required|min:1|max:20',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sinif bilgileri gecersiz.', 422, $errors);
        }

        $grade = (int) $input['grade'];
        $section = strtoupper(trim((string) $input['section']));

        $dup = $this->classes->findByGradeSection((int) $existing['academic_year_id'], $grade, $section);
        if ($dup && (int) $dup['id'] !== $id) {
            return Response::error('DUPLICATE_CLASS', 'Bu sinif/sube zaten mevcut.', 409);
        }

        $this->classes->updateById($id, ['grade' => $grade, 'section' => $section]);
        $this->audit->record('class.update', 'class', $id, $existing, ['grade' => $grade, 'section' => $section], $request->ip());
        return Response::ok($this->classes->findById($id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->classes->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Sinif bulunamadi.', 404);
        }

        $this->classes->deleteById($id);
        $this->audit->record('class.delete', 'class', $id, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }
}
