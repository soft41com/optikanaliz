<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\AcademicYearRepository;
use App\Repositories\ClassRepository;
use App\Repositories\ExamRepository;
use App\Repositories\FormTemplateRepository;
use App\Repositories\OutcomeRepository;
use App\Repositories\StudentRepository;
use App\Repositories\SubjectRepository;
use App\Services\AuditService;
use App\Services\FormGeneratorService;
use App\Services\ScoringService;
use Medoo\Medoo;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ExamController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly AcademicYearRepository $years,
        private readonly ClassRepository $classes,
        private readonly SubjectRepository $subjects,
        private readonly OutcomeRepository $outcomes,
        private readonly FormTemplateRepository $templates,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly ?ScoringService $scoring = null,
        private readonly ?StudentRepository $students = null,
        private readonly ?FormGeneratorService $formGenerator = null
    ) {
    }

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $q = $request->query('q');
        $role = $this->context->role();

        if ($role === 'student' && $this->students !== null) {
            $me = $this->students->findByUserId((int) $this->context->userId());
            if (!$me) {
                return Response::ok([]);
            }
            $items = $this->students->listExamsForStudents(
                [(int) $me['id']],
                is_string($q) ? $q : null,
                is_string($status) ? $status : null
            );
            return Response::ok($items, ['student' => $me]);
        }

        if ($role === 'parent' && $this->students !== null) {
            $children = $this->students->findForParentUser((int) $this->context->userId());
            $childIds = array_map(static fn (array $c): int => (int) $c['id'], $children);
            $filterStudentParam = $request->query('student_id');
            if ($filterStudentParam !== null && ctype_digit((string) $filterStudentParam)) {
                $targetId = (int) $filterStudentParam;
                if (!in_array($targetId, $childIds, true)) {
                    return Response::error('FORBIDDEN', 'Yalnizca size bagli ogrencilerin sinavlarini gorebilirsiniz.', 403);
                }
                $childIds = [$targetId];
            }
            $items = $this->students->listExamsForStudents(
                $childIds,
                is_string($q) ? $q : null,
                is_string($status) ? $status : null
            );
            return Response::ok($items, ['children' => $children]);
        }

        $items = $this->exams->listDetailed(
            is_string($status) ? $status : null,
            is_string($q) ? $q : null
        );
        return Response::ok($items);
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id');
        $exam = $this->exams->findDetailedById($id);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }
        return Response::ok($exam);
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:191',
            'exam_type' => 'required|in:LGS,TYT,AYT,KPSS,deneme,yazili,quiz,ozel',
            'exam_date' => 'required|date',
            'question_count' => 'required|integer',
            'wrong_penalty_ratio' => 'numeric',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sinav bilgileri gecersiz.', 422, $errors);
        }

        $qCount = (int) $input['question_count'];
        if ($qCount < 1 || $qCount > 200) {
            return Response::error('VALIDATION_ERROR', 'Soru sayisi 1 ile 200 arasinda olmalidir.', 422, ['question_count' => '1-200 arasi olmalidir.']);
        }

        $schoolId = $this->context->requireSchoolId();

        $yearId = !empty($input['academic_year_id']) ? (int) $input['academic_year_id'] : null;
        if (!$yearId) {
            $currentYear = $this->years->findCurrent();
            if (!$currentYear) {
                return Response::error('NO_ACTIVE_YEAR', 'Once aktif bir egitim-ogretim yili tanimlayin.', 422);
            }
            $yearId = (int) $currentYear['id'];
        } elseif (!$this->years->findById($yearId)) {
            return Response::error('NOT_FOUND', 'Secilen egitim yili bulunamadi.', 404);
        }

        $templateId = !empty($input['template_id']) ? (int) $input['template_id'] : null;
        if ($templateId !== null && !$this->templates->findAccessible($templateId, $schoolId)) {
            return Response::error('NOT_FOUND', 'Secilen form sablonu bulunamadi.', 404);
        }

        $wrongRatio = isset($input['wrong_penalty_ratio']) ? max(0.0, min(1.0, (float) $input['wrong_penalty_ratio'])) : 0.25;
        $scoring = is_array($input['scoring'] ?? null) ? $input['scoring'] : [
            'mode' => 'percent_100',
            'base_score' => 0,
            'max_score' => 100,
        ];
        $openEnded = is_array($input['open_ended'] ?? null) ? $input['open_ended'] : [];

        $bookletCodes = is_array($input['booklets'] ?? null) && !empty($input['booklets'])
            ? array_values(array_unique(array_map(static fn ($b) => strtoupper(trim((string) $b)), $input['booklets'])))
            : ['A'];
        $bookletCodes = array_values(array_filter($bookletCodes, static fn ($b) => $b !== '' && strlen($b) <= 5));
        if (empty($bookletCodes)) {
            $bookletCodes = ['A'];
        }

        $sections = is_array($input['sections'] ?? null) ? $input['sections'] : [];
        $classIds = is_array($input['class_ids'] ?? null) ? array_map('intval', $input['class_ids']) : [];

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $examId = $this->exams->insert([
                'school_id' => $schoolId,
                'academic_year_id' => $yearId,
                'name' => trim((string) $input['name']),
                'exam_type' => (string) $input['exam_type'],
                'exam_date' => (string) $input['exam_date'],
                'template_id' => $templateId,
                'question_count' => $qCount,
                'wrong_penalty_ratio' => $wrongRatio,
                'scoring_json' => json_encode($scoring, JSON_UNESCAPED_UNICODE),
                'open_ended_json' => json_encode($openEnded, JSON_UNESCAPED_UNICODE),
                'status' => 'draft',
                'created_by' => $this->context->userId(),
            ]);

            // Attach classes (verify tenant ownership)
            foreach (array_unique($classIds) as $cid) {
                if ($this->classes->findById($cid)) {
                    $this->db->insert('exam_classes', ['exam_id' => $examId, 'class_id' => $cid]);
                }
            }

            // Attach sections and map q_no -> subject_id
            $subjectByQ = [];
            foreach ($sections as $sec) {
                $subId = (int) ($sec['subject_id'] ?? 0);
                $fromQ = max(1, (int) ($sec['from_q'] ?? 1));
                $toQ = min($qCount, (int) ($sec['to_q'] ?? $qCount));
                $coef = isset($sec['coefficient']) ? max(0.01, (float) $sec['coefficient']) : 1.0;

                if ($subId > 0 && $fromQ <= $toQ && $this->subjects->findById($subId)) {
                    $this->db->insert('exam_sections', [
                        'exam_id' => $examId,
                        'subject_id' => $subId,
                        'from_q' => $fromQ,
                        'to_q' => $toQ,
                        'coefficient' => $coef,
                    ]);
                    for ($q = $fromQ; $q <= $toQ; $q++) {
                        $subjectByQ[$q] = $subId;
                    }
                }
            }

            // Create booklets and initialize placeholder question rows
            foreach ($bookletCodes as $idx => $code) {
                $this->db->insert('exam_booklets', [
                    'exam_id' => $examId,
                    'code' => $code,
                    'is_base' => $idx === 0 ? 1 : 0,
                ]);
                $bookletId = (int) $this->db->id();

                $rowsToInsert = [];
                for ($q = 1; $q <= $qCount; $q++) {
                    $rowsToInsert[] = [
                        'exam_id' => $examId,
                        'booklet_id' => $bookletId,
                        'q_no' => $q,
                        'base_q_no' => $q,
                        'subject_id' => $subjectByQ[$q] ?? null,
                        'outcome_id' => null,
                        'correct_option' => null,
                        'points' => 1.0,
                        'is_cancelled' => 0,
                        'accepted_options_json' => null,
                    ];
                }
                if (!empty($rowsToInsert)) {
                    $this->db->insert('exam_questions', $rowsToInsert);
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('exam.create', 'exam', $examId, null, [
            'name' => $input['name'],
            'question_count' => $qCount,
            'booklets' => $bookletCodes,
        ], $request->ip());

        return Response::created($this->exams->findDetailedById($examId));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->exams->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'min:2|max:191',
            'exam_type' => 'in:LGS,TYT,AYT,KPSS,deneme,yazili,quiz,ozel',
            'exam_date' => 'date',
            'wrong_penalty_ratio' => 'numeric',
            'status' => 'in:draft,key_ready,scanning,review,published,archived',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sinav guncelleme verileri gecersiz.', 422, $errors);
        }

        $update = [];
        foreach (['name', 'exam_type', 'exam_date', 'status'] as $field) {
            if (isset($input[$field])) {
                $update[$field] = trim((string) $input[$field]);
            }
        }
        if (isset($input['wrong_penalty_ratio'])) {
            $update['wrong_penalty_ratio'] = max(0.0, min(1.0, (float) $input['wrong_penalty_ratio']));
        }
        if (array_key_exists('template_id', $input)) {
            $tplId = !empty($input['template_id']) ? (int) $input['template_id'] : null;
            if ($tplId !== null && !$this->templates->findAccessible($tplId, $this->context->requireSchoolId())) {
                return Response::error('NOT_FOUND', 'Secilen form sablonu bulunamadi.', 404);
            }
            $update['template_id'] = $tplId;
        }
        if (isset($input['scoring']) && is_array($input['scoring'])) {
            $update['scoring_json'] = json_encode($input['scoring'], JSON_UNESCAPED_UNICODE);
        }
        if (isset($input['open_ended']) && is_array($input['open_ended'])) {
            $update['open_ended_json'] = json_encode($input['open_ended'], JSON_UNESCAPED_UNICODE);
        }

        if (!empty($update)) {
            $this->exams->updateById($id, $update);
            $this->audit->record('exam.update', 'exam', $id, $existing, $update, $request->ip());
        }

        if (isset($input['class_ids']) && is_array($input['class_ids'])) {
            $this->db->delete('exam_classes', ['exam_id' => $id]);
            foreach (array_unique(array_map('intval', $input['class_ids'])) as $cid) {
                if ($cid > 0 && $this->classes->findById($cid)) {
                    $this->db->insert('exam_classes', ['exam_id' => $id, 'class_id' => $cid]);
                }
            }
        }

        return Response::ok($this->exams->findDetailedById($id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->exams->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $this->exams->deleteById($id);
        $this->audit->record('exam.delete', 'exam', $id, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }

    /**
     * Saves answer key, booklet question permutation (base_q_no), subject/outcome links,
     * points, accepted multiple options, and cancellation status for a specific booklet.
     */
    public function updateAnswerKey(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $exam = $this->exams->findById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $input = $request->json();
        $bookletCode = strtoupper(trim((string) ($input['booklet'] ?? 'A')));
        $booklet = $this->db->get('exam_booklets', '*', ['exam_id' => $examId, 'code' => $bookletCode]);
        if (!$booklet) {
            return Response::error('NOT_FOUND', "'{$bookletCode}' kitapcigi bu sinavda bulunamadi.", 404);
        }
        $bookletId = (int) $booklet['id'];
        $qCount = (int) $exam['question_count'];

        $items = $input['questions'] ?? null;

        // Also support shorthand bulk string: { "booklet": "A", "bulk_string": "ABCDE..." }
        if ($items === null && isset($input['bulk_string']) && is_string($input['bulk_string'])) {
            $chars = preg_replace('/[^A-Ea-e]/', '', $input['bulk_string']);
            $items = [];
            $len = min($qCount, strlen((string) $chars));
            for ($i = 0; $i < $len; $i++) {
                $items[] = [
                    'q_no' => $i + 1,
                    'correct_option' => strtoupper($chars[$i]),
                ];
            }
        }

        if (!is_array($items) || empty($items)) {
            return Response::error('VALIDATION_ERROR', 'Guncellenecek cevap anahtari sorulari bos olamaz.', 422);
        }

        $allowedOpts = ['A', 'B', 'C', 'D', 'E'];
        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            foreach ($items as $item) {
                $qNo = (int) ($item['q_no'] ?? 0);
                if ($qNo < 1 || $qNo > $qCount) {
                    continue;
                }

                $update = [];
                if (array_key_exists('correct_option', $item)) {
                    $opt = $item['correct_option'] !== null ? strtoupper(trim((string) $item['correct_option'])) : null;
                    $update['correct_option'] = ($opt !== null && in_array($opt, $allowedOpts, true)) ? $opt : null;
                }
                if (isset($item['base_q_no'])) {
                    $baseQ = (int) $item['base_q_no'];
                    if ($baseQ >= 1 && $baseQ <= $qCount) {
                        $update['base_q_no'] = $baseQ;
                    }
                }
                if (array_key_exists('subject_id', $item)) {
                    $subId = !empty($item['subject_id']) ? (int) $item['subject_id'] : null;
                    if ($subId === null || $this->subjects->findById($subId)) {
                        $update['subject_id'] = $subId;
                    }
                }
                if (array_key_exists('outcome_id', $item)) {
                    $ocId = !empty($item['outcome_id']) ? (int) $item['outcome_id'] : null;
                    if ($ocId === null || $this->outcomes->findById($ocId)) {
                        $update['outcome_id'] = $ocId;
                    }
                }
                if (isset($item['points']) && is_numeric($item['points'])) {
                    $update['points'] = max(0.0, (float) $item['points']);
                }
                if (isset($item['is_cancelled'])) {
                    $update['is_cancelled'] = (int) (bool) $item['is_cancelled'];
                }
                if (array_key_exists('accepted_options', $item)) {
                    $acc = is_array($item['accepted_options'])
                        ? array_values(array_intersect($allowedOpts, array_map(static fn ($x) => strtoupper((string) $x), $item['accepted_options'])))
                        : [];
                    $update['accepted_options_json'] = !empty($acc) ? json_encode($acc) : null;
                }

                if (!empty($update)) {
                    $this->db->update('exam_questions', $update, [
                        'exam_id' => $examId,
                        'booklet_id' => $bookletId,
                        'q_no' => $qNo,
                    ]);
                }
            }

            // If base booklet has all correct_options filled and exam is still draft, advance to key_ready
            if ($exam['status'] === 'draft') {
                $filled = (int) $this->db->count('exam_questions', [
                    'exam_id' => $examId,
                    'booklet_id' => $bookletId,
                    'correct_option[!]' => null,
                ]);
                if ($filled >= $qCount) {
                    $this->exams->updateById($examId, ['status' => 'key_ready']);
                }
            }

            // Invalidate analysis cache when answer key changes
            $this->db->delete('analysis_cache', ['exam_id' => $examId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('exam.answer_key.update', 'exam', $examId, null, [
            'booklet' => $bookletCode,
            'updated_count' => count($items),
        ], $request->ip());

        return Response::ok($this->exams->findDetailedById($examId));
    }

    /**
     * Cancel or uncancel a question across all booklets by base_q_no (or q_no) and optionally set multiple accepted options.
     */
    public function toggleQuestionCancel(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $qNo = (int) $request->param('q');
        $exam = $this->exams->findById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $input = $request->json();
        $isCancelled = isset($input['is_cancelled']) ? (int) (bool) $input['is_cancelled'] : 1;

        $this->db->update('exam_questions', ['is_cancelled' => $isCancelled], [
            'exam_id' => $examId,
            'base_q_no' => $qNo,
        ]);

        $this->db->delete('analysis_cache', ['exam_id' => $examId]);
        if ($this->scoring !== null) {
            $this->scoring->recalculateExam($examId);
        }
        $this->audit->record('exam.question.cancel', 'exam_question', $examId, null, [
            'base_q_no' => $qNo,
            'is_cancelled' => $isCancelled,
        ], $request->ip());

        return Response::ok([
            'exam_id' => $examId,
            'base_q_no' => $qNo,
            'is_cancelled' => (bool) $isCancelled,
        ]);
    }

    /**
     * Downloads an .xlsx answer-key template for this exam.
     */
    public function answerKeyTemplate(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $exam = $this->exams->findById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('CevapAnahtari');
        $sheet->fromArray(['soru_no', 'dogru_sik', 'baz_soru_no', 'puan', 'kazanim_kodu'], null, 'A1');
        $qCount = (int) $exam['question_count'];
        $opts = ['A', 'B', 'C', 'D', 'E'];
        for ($i = 1; $i <= min($qCount, 10); $i++) {
            $sheet->fromArray([$i, $opts[($i - 1) % 5], $i, 1, ''], null, 'A' . ($i + 1));
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $binary = (string) ob_get_clean();

        return Response::raw(
            $binary,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            200,
            ['Content-Disposition' => "attachment; filename=\"sinav_{$examId}_cevap_anahtari.xlsx\""]
        );
    }

    /**
     * Imports an Excel/CSV answer key into the selected booklet.
     */
    public function importAnswerKey(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $exam = $this->exams->findById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $bookletCode = strtoupper(trim((string) ($request->query('booklet') ?? $_POST['booklet'] ?? 'A')));
        $booklet = $this->db->get('exam_booklets', '*', ['exam_id' => $examId, 'code' => $bookletCode]);
        if (!$booklet) {
            return Response::error('NOT_FOUND', 'Secilen kitapcik bulunamadi.', 404);
        }

        $file = $request->files['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return Response::error('UPLOAD_MISSING', 'Cevap anahtari dosyasi yuklenmedi.', 422);
        }

        try {
            $spreadsheet = IOFactory::load((string) $file['tmp_name']);
        } catch (\Throwable $e) {
            return Response::error('INVALID_SPREADSHEET', 'Dosya okunamadi: ' . $e->getMessage(), 422);
        }

        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        if (count($rows) < 2) {
            return Response::error('EMPTY_FILE', 'Dosyada veri satiri bulunamadi.', 422);
        }

        $headers = array_map(static fn ($h) => strtolower(trim((string) $h)), array_shift($rows));
        $qCount = (int) $exam['question_count'];
        $allowedOpts = ['A', 'B', 'C', 'D', 'E'];

        // Map outcome codes -> IDs for quick lookup
        $outcomeMap = [];
        foreach ($this->outcomes->findAll(['id', 'code']) as $oc) {
            $outcomeMap[strtoupper((string) $oc['code'])] = (int) $oc['id'];
        }

        $updated = 0;
        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            foreach ($rows as $vals) {
                $assoc = [];
                foreach ($headers as $ci => $key) {
                    if ($key !== '') {
                        $assoc[$key] = isset($vals[$ci]) ? trim((string) $vals[$ci]) : '';
                    }
                }
                $qNo = (int) ($assoc['soru_no'] ?? $assoc['q_no'] ?? 0);
                if ($qNo < 1 || $qNo > $qCount) {
                    continue;
                }
                $opt = strtoupper((string) ($assoc['dogru_sik'] ?? $assoc['correct_option'] ?? ''));
                $baseQ = (int) ($assoc['baz_soru_no'] ?? $assoc['base_q_no'] ?? $qNo);
                $pts = is_numeric($assoc['puan'] ?? $assoc['points'] ?? null) ? (float) ($assoc['puan'] ?? $assoc['points']) : 1.0;
                $ocCode = strtoupper((string) ($assoc['kazanim_kodu'] ?? $assoc['outcome_code'] ?? ''));

                $upd = [
                    'correct_option' => in_array($opt, $allowedOpts, true) ? $opt : null,
                    'base_q_no' => ($baseQ >= 1 && $baseQ <= $qCount) ? $baseQ : $qNo,
                    'points' => max(0.0, $pts),
                ];
                if ($ocCode !== '' && isset($outcomeMap[$ocCode])) {
                    $upd['outcome_id'] = $outcomeMap[$ocCode];
                }

                $this->db->update('exam_questions', $upd, [
                    'exam_id' => $examId,
                    'booklet_id' => (int) $booklet['id'],
                    'q_no' => $qNo,
                ]);
                $updated++;
            }

            $this->db->delete('analysis_cache', ['exam_id' => $examId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('exam.answer_key.import', 'exam', $examId, null, [
            'booklet' => $bookletCode,
            'updated' => $updated,
        ], $request->ip());

        return Response::ok([
            'updated' => $updated,
            'exam' => $this->exams->findDetailedById($examId),
        ]);
    }

    /**
     * Generates a multi-page personalized optical form PDF for all students in the selected classes of an exam.
     * POST /api/v1/exams/{id}/personalized-forms/pdf
     * Body: { class_ids?: int[], template_id?: int, pre_bubble_student_no?: bool, exam_name?: string, exam_date?: string }
     */
    public function personalizedFormsPdf(Request $request): Response
    {
        if ($this->formGenerator === null) {
            return Response::error('SERVICE_UNAVAILABLE', 'PDF olusturma servisi yapilandirilmamis.', 500);
        }

        $examId = (int) $request->param('id');
        $exam = $this->exams->findDetailedById($examId);
        if (!$exam) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $schoolId = $this->context->requireSchoolId();
        $input = $request->json();

        // Determine class IDs (from request body if supplied, otherwise from saved exam classes)
        $classIds = [];
        if (isset($input['class_ids']) && is_array($input['class_ids'])) {
            $classIds = array_values(array_unique(array_filter(array_map('intval', $input['class_ids']), static fn (int $v) => $v > 0)));
        } else {
            $classIds = array_values(array_unique(array_map(static fn (array $c): int => (int) $c['id'], $exam['classes'] ?? [])));
        }

        if (empty($classIds)) {
            return Response::error('NO_CLASSES_SELECTED', 'Kisiye ozel optik form hazirlamak icin once en az bir katilimci sube secin.', 422);
        }

        // Verify all selected classes belong to the current school
        $validClassesCount = (int) $this->db->count('classes', [
            'id' => $classIds,
            'school_id' => $schoolId,
        ]);
        if ($validClassesCount !== count($classIds)) {
            return Response::error('NOT_FOUND', 'Secilen subelerden biri okulunuza ait degil.', 404);
        }

        // Resolve template (explicit -> exam's template -> fallback by exam_type -> first accessible)
        $tplId = !empty($input['template_id'])
            ? (int) $input['template_id']
            : (!empty($exam['template_id']) ? (int) $exam['template_id'] : null);
        $template = $tplId ? $this->templates->findAccessible($tplId, $schoolId) : null;
        if (!$template) {
            $available = $this->templates->listAvailableForSchool($schoolId);
            $examType = strtoupper((string) ($exam['exam_type'] ?? ''));
            foreach ($available as $cand) {
                $candType = strtoupper((string) ($cand['definition']['examType'] ?? ''));
                if ($candType !== '' && $candType === $examType) {
                    $template = $cand;
                    break;
                }
            }
            if (!$template && !empty($available)) {
                $template = $available[0];
            }
        }
        if (!$template) {
            return Response::error('NO_TEMPLATE', 'Lutfen once sinav icin bir optik form sablonu secin.', 422);
        }

        // Fetch all students in the selected classes (tenant-scoped, ordered by class & student_no)
        $inList = implode(',', $classIds);
        $rows = $this->db->query(
            "SELECT s.id, s.student_no, s.name, s.surname, c.grade, c.section
             FROM students s
             INNER JOIN classes c ON c.id = s.class_id
             WHERE s.school_id = :school_id
               AND s.class_id IN ({$inList})
               AND s.is_anonymized = 0
             ORDER BY c.grade ASC, c.section ASC, s.student_no ASC, s.name ASC",
            [':school_id' => $schoolId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (empty($rows)) {
            return Response::error('NO_STUDENTS_IN_CLASSES', 'Secili subelerde kayitli ogrenci bulunamadi.', 422);
        }

        $students = array_map(static fn (array $r): array => [
            'student_no' => (string) $r['student_no'],
            'name' => (string) $r['name'],
            'surname' => (string) $r['surname'],
            'class_label' => $r['grade'] . '-' . $r['section'],
        ], $rows);

        $school = $this->db->get('schools', ['name'], ['id' => $schoolId]);
        $schoolName = (string) ($school['name'] ?? 'OptikAnaliz');
        $examTitle = !empty($input['exam_name']) ? trim((string) $input['exam_name']) : (string) $exam['name'];
        $examDate = !empty($input['exam_date']) ? trim((string) $input['exam_date']) : (string) ($exam['exam_date'] ?? '');
        $preBubble = !array_key_exists('pre_bubble_student_no', $input) || (bool) $input['pre_bubble_student_no'];

        $pdf = $this->formGenerator->generatePersonalizedBatchPdf(
            $template,
            $schoolName,
            $examTitle,
            $examDate,
            $students,
            $preBubble
        );

        $this->audit->record('exam.personalized_forms.pdf', 'exam', $examId, null, [
            'class_ids' => $classIds,
            'template_id' => (int) $template['id'],
            'student_count' => count($students),
            'pre_bubble_student_no' => $preBubble,
        ], $request->ip());

        return Response::raw($pdf, 'application/pdf', 200, [
            'Content-Disposition' => "attachment; filename=\"kisiye_ozel_optik_formlar_sinav_{$examId}.pdf\"",
            'X-Student-Count' => (string) count($students),
        ]);
    }
}
