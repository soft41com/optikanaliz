<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherAssignmentRepository;
use App\Services\AnalysisService;
use App\Services\AuditService;
use App\Services\ScoringService;
use Medoo\Medoo;

final class AnalysisController
{
    public function __construct(
        private readonly ScoringService $scoring,
        private readonly AnalysisService $analysis,
        private readonly StudentRepository $students,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly TeacherAssignmentRepository $teacherAssignments
    ) {
    }

    public function recalculate(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $summary = $this->scoring->recalculateExam($examId);
        $this->audit->record('exam.recalculate', 'exam', $examId, null, $summary, $request->ip());
        return Response::ok($summary);
    }

    public function questions(Request $request): Response
    {
        $examId = (int) $request->param('id');
        return Response::ok($this->analysis->questionAnalysis($examId));
    }

    public function classesAndQuality(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $anon = $request->query('anonymous') === '1' || $request->query('anonymous') === 'true';
        $data = $this->analysis->classAndQualityAnalysis($examId, $anon);

        if ($this->context->role() === 'teacher') {
            $teacherId = (int) $this->context->userId();
            $assignedIds = $this->teacherAssignments->getAssignedClassIds($teacherId);
            $data['assigned_classes'] = $this->teacherAssignments->getAssignedClassesDetailed($teacherId);

            $maskRow = static function (array $row, int $idx) use ($assignedIds): array {
                $cid = isset($row['class_id']) && $row['class_id'] !== null ? (int) $row['class_id'] : null;
                $canDetail = $cid !== null && in_array($cid, $assignedIds, true);
                $row['can_view_detail'] = $canDetail;
                if (!$canDetail) {
                    $row['student_id'] = null;
                    $row['student_no'] = '****';
                    $row['full_name'] = 'Diğer Şube Öğrencisi #' . ($idx + 1);
                }
                return $row;
            };

            if (!empty($data['ranking']) && is_array($data['ranking'])) {
                $data['ranking'] = array_map($maskRow, $data['ranking'], array_keys($data['ranking']));
            }
            if (!empty($data['risk_students']) && is_array($data['risk_students'])) {
                $data['risk_students'] = array_values(array_filter(
                    $data['risk_students'],
                    static fn (array $r): bool => isset($r['class_id']) && $r['class_id'] !== null && in_array((int) $r['class_id'], $assignedIds, true)
                ));
            }
        }

        return Response::ok($data);
    }

    public function studentExam(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $studentId = (int) $request->param('studentId');

        if (!$this->canViewStudent($studentId)) {
            return Response::error('FORBIDDEN', 'Yalnizca kendi veya bagli ogrencinizin analizini gorebilirsiniz.', 403);
        }

        return Response::ok($this->analysis->studentExamAnalysis($examId, $studentId));
    }

    public function studentTrend(Request $request): Response
    {
        $studentId = (int) $request->param('id');
        if (!$this->canViewStudent($studentId)) {
            return Response::error('FORBIDDEN', 'Bu ogrencinin gelisim grafigini goruntuleme yetkiniz yok.', 403);
        }

        return Response::ok($this->analysis->studentTrend($studentId));
    }

    /**
     * Save or update a student's target score/net for an exam type.
     */
    public function saveStudentTarget(Request $request): Response
    {
        $studentId = (int) $request->param('id');
        if (!$this->canViewStudent($studentId)) {
            return Response::error('FORBIDDEN', 'Bu ogrenci icin hedef guncelleme yetkiniz yok.', 403);
        }

        $input = $request->json();
        $examType = trim((string) ($input['exam_type'] ?? 'deneme'));
        $targetScore = isset($input['target_score']) && is_numeric($input['target_score']) ? (float) $input['target_score'] : null;
        $targetNet = isset($input['target_net']) && is_numeric($input['target_net']) ? (float) $input['target_net'] : null;
        $notes = isset($input['notes']) ? mb_substr(trim((string) $input['notes']), 0, 500) : null;

        $schoolId = $this->context->requireSchoolId();
        $this->db->pdo->prepare(
            'INSERT INTO student_targets (school_id, student_id, exam_type, target_score, target_net, notes)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE target_score = VALUES(target_score), target_net = VALUES(target_net), notes = VALUES(notes)'
        )->execute([$schoolId, $studentId, $examType, $targetScore, $targetNet, $notes]);

        return Response::ok([
            'student_id' => $studentId,
            'exam_type' => $examType,
            'target_score' => $targetScore,
            'target_net' => $targetNet,
            'notes' => $notes,
        ]);
    }

    /**
     * Save open-ended (written exam) scores for a result and trigger exam score recalculation.
     */
    public function saveOpenEndedScores(Request $request): Response
    {
        $resultId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();

        $res = $this->db->get('exam_results', ['id', 'exam_id'], [
            'id' => $resultId,
            'school_id' => $schoolId,
        ]);
        if (!$res) {
            return Response::error('NOT_FOUND', 'Sinav sonucu bulunamadi.', 404);
        }

        $input = $request->json();
        $scores = $input['scores'] ?? [];
        if (!is_array($scores)) {
            return Response::error('VALIDATION_ERROR', 'Acik uclu puan listesi gecersiz.', 422);
        }

        $stmt = $this->db->pdo->prepare(
            'INSERT INTO open_ended_scores (result_id, question_label, max_points, earned_points, graded_by)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE max_points = VALUES(max_points), earned_points = VALUES(earned_points), graded_by = VALUES(graded_by)'
        );
        foreach ($scores as $s) {
            $label = trim((string) ($s['question_label'] ?? $s['label'] ?? ''));
            if ($label === '') continue;
            $max = max(0.0, (float) ($s['max_points'] ?? 10));
            $earned = max(0.0, min($max, (float) ($s['earned_points'] ?? 0)));
            $stmt->execute([$resultId, $label, $max, $earned, $this->context->userId()]);
        }

        $recalc = $this->scoring->recalculateExam((int) $res['exam_id']);
        $this->audit->record('result.open_ended.save', 'exam_result', $resultId, null, ['scores' => $scores], $request->ip());

        return Response::ok(['result_id' => $resultId, 'recalculated' => $recalc]);
    }

    public function combinedReport(Request $request): Response
    {
        $raw = (string) ($request->query('exam_ids') ?? '');
        $ids = array_filter(array_map('intval', explode(',', $raw)));
        return Response::ok($this->analysis->combinedExamsReport($ids));
    }

    private function canViewStudent(int $studentId): bool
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
            $children = $this->students->findForParentUser((int) $this->context->userId());
            foreach ($children as $ch) {
                if ((int) $ch['id'] === $studentId) {
                    return true;
                }
            }
        }
        return false;
    }
}
