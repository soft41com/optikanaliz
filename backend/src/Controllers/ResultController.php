<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\ExamRepository;
use App\Repositories\StudentRepository;
use App\Services\AuditService;
use App\Services\ScoringService;
use Medoo\Medoo;

final class ResultController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly StudentRepository $students,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly ?ScoringService $scoring = null
    ) {
    }

    /**
     * Lists OMR results for an exam, supporting ?only_issues=1 for the Review screen.
     */
    public function index(Request $request): Response
    {
        $examId = (int) $request->param('id');
        if (!$this->exams->findById($examId)) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $schoolId = $this->context->requireSchoolId();
        $onlyIssues = $request->query('only_issues') === '1' || $request->query('only_issues') === 'true';

        $sql = '
            SELECT er.id, er.exam_id, er.student_id, er.raw_student_no, er.booklet_id, er.upload_id,
                   er.page_no, er.correct_count, er.wrong_count, er.blank_count, er.net, er.score,
                   er.confidence_avg, er.quality_json, er.needs_review, er.is_duplicate,
                   er.reviewed_by, er.reviewed_at, er.created_at,
                   s.student_no, s.name AS student_name, s.surname AS student_surname,
                   c.grade AS class_grade, c.section AS class_section,
                   eb.code AS booklet_code,
                   u.original_name AS upload_name, u.mime AS upload_mime
            FROM exam_results er
            LEFT JOIN students s ON s.id = er.student_id
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN exam_booklets eb ON eb.id = er.booklet_id
            LEFT JOIN uploads u ON u.id = er.upload_id
            WHERE er.school_id = :school_id AND er.exam_id = :exam_id
        ';
        if ($onlyIssues) {
            $sql .= ' AND (er.needs_review = 1 OR er.is_duplicate = 1 OR er.student_id IS NULL)';
        }
        $sql .= ' ORDER BY er.needs_review DESC, er.is_duplicate DESC, er.id ASC';

        $results = $this->db->query($sql, [':school_id' => $schoolId, ':exam_id' => $examId])->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (!empty($results)) {
            $sections = $this->db->query(
                'SELECT es.from_q, es.to_q, s.name AS subject_name
                 FROM exam_sections es
                 INNER JOIN subjects s ON s.id = es.subject_id
                 WHERE es.exam_id = :exam_id
                 ORDER BY es.from_q ASC',
                [':exam_id' => $examId]
            )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            $sectionMap = \App\Core\SectionNumbering::buildMap($sections);

            $ids = array_map(static fn ($r) => (int) $r['id'], $results);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $ansRows = $this->db->pdo->prepare("SELECT result_id, q_no, base_q_no, marked_option, state, is_correct, confidence FROM exam_answers WHERE result_id IN ({$placeholders}) ORDER BY q_no ASC");
            $ansRows->execute($ids);
            $byResult = [];
            foreach ($ansRows->fetchAll(\PDO::FETCH_ASSOC) as $a) {
                $secInfo = \App\Core\SectionNumbering::resolve($sectionMap, (int) $a['q_no']);
                $a['section_q_no'] = $secInfo['section_q_no'];
                $a['subject_name'] = $secInfo['subject_name'];
                $byResult[(int) $a['result_id']][] = $a;
            }
            foreach ($results as &$r) {
                $r['quality'] = is_string($r['quality_json']) ? (json_decode($r['quality_json'], true) ?: []) : [];
                unset($r['quality_json']);
                $r['answers'] = $byResult[(int) $r['id']] ?? [];
            }
        }

        return Response::ok($results);
    }

    /**
     * Bulk saves OMR reading outputs for an exam (handles duplicate student detection & needs_review flagging).
     */
    public function bulkStore(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $exam = $this->exams->findDetailedById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $input = $request->json();
        $items = $input['results'] ?? null;
        if (!is_array($items) || empty($items)) {
            return Response::error('VALIDATION_ERROR', 'Kaydedilecek OMR sonucu bulunamadi.', 422);
        }

        $schoolId = $this->context->requireSchoolId();
        $qCount = (int) $exam['question_count'];

        // Map booklets by code -> id, and base_q_no lookup per booklet
        $bookletByCode = [];
        $defaultBookletId = null;
        foreach ($exam['booklets'] as $b) {
            $bookletByCode[strtoupper((string) $b['code'])] = (int) $b['id'];
            if ((int) $b['is_base'] === 1 || $defaultBookletId === null) {
                $defaultBookletId = (int) $b['id'];
            }
        }

        $baseQMap = [];
        foreach ($exam['questions'] as $q) {
            $baseQMap[(int) $q['booklet_id']][(int) $q['q_no']] = (int) $q['base_q_no'];
        }

        // Track existing students already stored for this exam for duplicate detection
        $existingStudentIds = $this->db->select('exam_results', 'student_id', [
            'school_id' => $schoolId,
            'exam_id' => $examId,
            'student_id[!]' => null,
        ]) ?: [];
        $seenStudents = array_flip(array_map('intval', $existingStudentIds));

        $savedIds = [];
        $issuesCount = 0;
        $duplicatesCount = 0;

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            foreach ($items as $item) {
                $rawStudentNo = preg_replace('/\s+/', '', (string) ($item['studentNo']['value'] ?? $item['raw_student_no'] ?? '')) ?? '';
                $studentConf = (float) ($item['studentNo']['confidence'] ?? 1.0);
                $bookletCode = strtoupper(trim((string) ($item['booklet']['value'] ?? $item['booklet_code'] ?? '')));
                $bookletId = $bookletByCode[$bookletCode] ?? $defaultBookletId;
                $uploadId = !empty($item['upload_id']) ? (int) $item['upload_id'] : null;
                $pageNo = max(1, ((int) ($item['pageIndex'] ?? 0)) + 1);
                $quality = is_array($item['quality'] ?? null) ? $item['quality'] : [];

                $studentId = null;
                if ($rawStudentNo !== '') {
                    $st = $this->students->findByStudentNo($rawStudentNo);
                    if (!$st && ctype_digit($rawStudentNo)) {
                        $trimmedZeros = ltrim($rawStudentNo, '0');
                        if ($trimmedZeros !== '' && $trimmedZeros !== $rawStudentNo) {
                            $st = $this->students->findByStudentNo($trimmedZeros);
                        }
                    }
                    if ($st) {
                        $studentId = (int) $st['id'];
                    }
                }

                $isDuplicate = 0;
                if ($studentId !== null) {
                    if (isset($seenStudents[$studentId])) {
                        $isDuplicate = 1;
                        $duplicatesCount++;
                    } else {
                        $seenStudents[$studentId] = true;
                    }
                }

                $answers = is_array($item['answers'] ?? null) ? $item['answers'] : [];
                $hasIssueAnswer = false;
                $confSum = 0.0;
                $confCount = 0;
                foreach ($answers as $ans) {
                    $state = strtoupper((string) ($ans['state'] ?? 'BLANK'));
                    if ($state === 'MULTI' || $state === 'UNCERTAIN') {
                        $hasIssueAnswer = true;
                    }
                    $confSum += (float) ($ans['confidence'] ?? 1.0);
                    $confCount++;
                }

                $alignmentBad = (($quality['alignment'] ?? 'ok') !== 'ok');
                $blurLow = isset($quality['blur']) && (float) $quality['blur'] < 0.35;
                $needsReview = ($studentId === null || $studentConf < 0.75 || $hasIssueAnswer || $isDuplicate === 1 || $alignmentBad || $blurLow) ? 1 : 0;
                if ($needsReview) {
                    $issuesCount++;
                }

                $confAvg = $confCount > 0 ? round($confSum / $confCount, 4) : 1.0;

                $this->db->insert('exam_results', [
                    'school_id' => $schoolId,
                    'exam_id' => $examId,
                    'student_id' => $studentId,
                    'raw_student_no' => $rawStudentNo !== '' ? $rawStudentNo : null,
                    'booklet_id' => $bookletId,
                    'upload_id' => $uploadId,
                    'page_no' => $pageNo,
                    'confidence_avg' => $confAvg,
                    'quality_json' => json_encode($quality, JSON_UNESCAPED_UNICODE),
                    'needs_review' => $needsReview,
                    'is_duplicate' => $isDuplicate,
                ]);
                $resultId = (int) $this->db->id();
                $savedIds[] = $resultId;

                $ansRows = [];
                foreach ($answers as $ans) {
                    $qNo = (int) ($ans['q'] ?? $ans['q_no'] ?? 0);
                    if ($qNo < 1 || $qNo > $qCount) {
                        continue;
                    }
                    $state = strtoupper((string) ($ans['state'] ?? 'BLANK'));
                    if (!in_array($state, ['MARKED', 'BLANK', 'MULTI', 'UNCERTAIN'], true)) {
                        $state = 'BLANK';
                    }
                    $marked = $ans['marked'] ?? $ans['marked_option'] ?? null;
                    if (is_array($marked)) {
                        $marked = implode(',', $marked);
                    }
                    $ansRows[] = [
                        'result_id' => $resultId,
                        'q_no' => $qNo,
                        'base_q_no' => $baseQMap[$bookletId][$qNo] ?? $qNo,
                        'marked_option' => $marked !== null && $marked !== '' ? (string) $marked : null,
                        'state' => $state,
                        'is_correct' => null,
                        'confidence' => (float) ($ans['confidence'] ?? 1.0),
                    ];
                }

                if (!empty($ansRows)) {
                    $this->db->insert('exam_answers', $ansRows);
                }

                if ($uploadId) {
                    $this->db->update('uploads', ['status' => $needsReview ? 'needs_review' : 'completed'], [
                        'id' => $uploadId,
                        'school_id' => $schoolId,
                    ]);
                }
            }

            if (in_array($exam['status'], ['draft', 'key_ready', 'scanning'], true)) {
                $this->exams->updateById($examId, ['status' => 'review']);
            }
            $this->db->delete('analysis_cache', ['exam_id' => $examId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        if ($this->scoring !== null) {
            $this->scoring->recalculateExam($examId);
        }

        $this->audit->record('results.bulk_store', 'exam', $examId, null, [
            'saved_count' => count($savedIds),
            'needs_review_count' => $issuesCount,
            'duplicates_count' => $duplicatesCount,
        ], $request->ip());

        return Response::created([
            'saved_count' => count($savedIds),
            'result_ids' => $savedIds,
            'needs_review_count' => $issuesCount,
            'duplicates_count' => $duplicatesCount,
        ]);
    }

    /**
     * Saves manual reviewer corrections (student assignment, booklet, answers) and logs full diff in audit_logs.
     */
    public function updateAnswers(Request $request): Response
    {
        $resultId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();

        $result = $this->db->get('exam_results', '*', [
            'id' => $resultId,
            'school_id' => $schoolId,
        ]);
        if (!$result) {
            return Response::error('NOT_FOUND', 'Okuma sonucu bulunamadi.', 404);
        }

        $input = $request->json();
        $oldAnswers = $this->db->select('exam_answers', ['q_no', 'marked_option', 'state'], [
            'result_id' => $resultId,
            'ORDER' => ['q_no' => 'ASC'],
        ]) ?: [];

        $oldSnapshot = [
            'student_id' => $result['student_id'],
            'booklet_id' => $result['booklet_id'],
            'answers' => $oldAnswers,
        ];

        $updateResult = [
            'reviewed_by' => $this->context->userId(),
            'reviewed_at' => date('Y-m-d H:i:s'),
        ];

        if (array_key_exists('student_id', $input)) {
            $newStudentId = !empty($input['student_id']) ? (int) $input['student_id'] : null;
            if ($newStudentId !== null && !$this->students->findById($newStudentId)) {
                return Response::error('NOT_FOUND', 'Secilen ogrenci bulunamadi.', 404);
            }
            $updateResult['student_id'] = $newStudentId;
            $updateResult['is_duplicate'] = 0;
        }
        if (array_key_exists('booklet_id', $input) && !empty($input['booklet_id'])) {
            $updateResult['booklet_id'] = (int) $input['booklet_id'];
        }
        if (isset($input['approve']) && $input['approve']) {
            $updateResult['needs_review'] = 0;
        }

        $changedAnswers = [];
        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $this->db->update('exam_results', $updateResult, ['id' => $resultId, 'school_id' => $schoolId]);

            if (isset($input['answers']) && is_array($input['answers'])) {
                foreach ($input['answers'] as $ans) {
                    $qNo = (int) ($ans['q_no'] ?? $ans['q'] ?? 0);
                    if ($qNo < 1) {
                        continue;
                    }
                    $opt = isset($ans['marked_option']) && $ans['marked_option'] !== '' && $ans['marked_option'] !== null
                        ? strtoupper(trim((string) $ans['marked_option']))
                        : null;
                    $state = $opt === null
                        ? 'BLANK'
                        : (str_contains($opt, ',') ? 'MULTI' : 'MARKED');

                    $this->db->update('exam_answers', [
                        'marked_option' => $opt,
                        'state' => $state,
                        'confidence' => 1.0,
                    ], [
                        'result_id' => $resultId,
                        'q_no' => $qNo,
                    ]);
                    $changedAnswers[] = ['q_no' => $qNo, 'marked_option' => $opt, 'state' => $state];
                }
            }

            $this->db->delete('analysis_cache', ['exam_id' => (int) $result['exam_id']]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        if ($this->scoring !== null) {
            $this->scoring->recalculateExam((int) $result['exam_id']);
        }

        $this->audit->record(
            'result.review_correct',
            'exam_result',
            $resultId,
            $oldSnapshot,
            ['result_updates' => $updateResult, 'answers' => $changedAnswers],
            $request->ip()
        );

        return Response::ok(['id' => $resultId, 'updated' => true, 'needs_review' => $updateResult['needs_review'] ?? (int) $result['needs_review']]);
    }

    public function destroy(Request $request): Response
    {
        $resultId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();
        $result = $this->db->get('exam_results', '*', ['id' => $resultId, 'school_id' => $schoolId]);
        if (!$result) {
            return Response::error('NOT_FOUND', 'Sonuc bulunamadi.', 404);
        }
        $this->db->delete('exam_results', ['id' => $resultId, 'school_id' => $schoolId]);
        $this->db->delete('analysis_cache', ['exam_id' => (int) $result['exam_id']]);
        $this->audit->record('result.delete', 'exam_result', $resultId, $result, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }
}
