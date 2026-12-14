<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Services\ExcelService;
use App\Services\PdfService;

final class ReportController
{
    public function __construct(
        private readonly PdfService $pdf,
        private readonly ExcelService $excel,
        private readonly StudentRepository $students,
        private readonly RequestContext $context,
        private readonly TeacherAssignmentRepository $teacherAssignments
    ) {
    }

    public function exportExcel(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $binary = $this->excel->generateExamExcel($examId);

        return Response::raw(
            $binary,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            200,
            ['Content-Disposition' => "attachment; filename=\"sinav_{$examId}_analiz.xlsx\""]
        );
    }

    /**
     * GET /api/v1/exams/{id}/export/pdf
     * - ?student_id=123 -> Single QR-coded student PDF report card
     * - ?mode=class_list -> Printable class ranking PDF
     * - default (staff only) -> Bulk ZIP of all student PDF report cards
     */
    public function exportPdf(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $studentParam = $request->query('student_id');
        $mode = (string) ($request->query('mode') ?? '');

        if ($studentParam !== null && ctype_digit((string) $studentParam)) {
            $studentId = (int) $studentParam;
            if (!$this->canAccessStudentPdf($studentId)) {
                return Response::error('FORBIDDEN', 'Bu ogrencinin PDF karnesini indirme yetkiniz yok.', 403);
            }
            $pdf = $this->pdf->generateStudentReportPdf($examId, $studentId);
            return Response::raw($pdf, 'application/pdf', 200, [
                'Content-Disposition' => "attachment; filename=\"karne_sinav{$examId}_ogr{$studentId}.pdf\"",
            ]);
        }

        // Bulk exports require staff role
        if (!in_array($this->context->role(), ['super_admin', 'school_admin', 'teacher'], true)) {
            return Response::error('FORBIDDEN', 'Toplu rapor indirme yetkiniz yok.', 403);
        }

        if ($mode === 'class_list') {
            $anon = $request->query('anonymous') === '1';
            $pdf = $this->pdf->generateClassListPdf($examId, $anon);
            return Response::raw($pdf, 'application/pdf', 200, [
                'Content-Disposition' => "attachment; filename=\"sinav_{$examId}_sonuc_listesi.pdf\"",
            ]);
        }

        $zip = $this->pdf->generateBulkReportsZip($examId);
        return Response::raw($zip, 'application/zip', 200, [
            'Content-Disposition' => "attachment; filename=\"sinav_{$examId}_karneler.zip\"",
        ]);
    }

    private function canAccessStudentPdf(int $studentId): bool
    {
        $role = $this->context->role();
        if (in_array($role, ['super_admin', 'school_admin'], true)) {
            return (bool) $this->students->findById($studentId);
        }
        if ($role === 'teacher') {
            $student = $this->students->findById($studentId);
            if (!$student || empty($student['class_id'])) {
                return false;
            }
            $assignedIds = $this->teacherAssignments->getAssignedClassIds((int) $this->context->userId());
            return in_array((int) $student['class_id'], $assignedIds, true);
        }
        if ($role === 'student') {
            $me = $this->students->findByUserId((int) $this->context->userId());
            return $me && (int) $me['id'] === $studentId;
        }
        if ($role === 'parent') {
            foreach ($this->students->findForParentUser((int) $this->context->userId()) as $ch) {
                if ((int) $ch['id'] === $studentId) {
                    return true;
                }
            }
        }
        return false;
    }
}
