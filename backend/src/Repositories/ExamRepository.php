<?php

declare(strict_types=1);

namespace App\Repositories;

final class ExamRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'exams';
    }

    public function listDetailed(?string $status = null, ?string $q = null): array
    {
        $schoolId = $this->context->requireSchoolId();
        $sql = '
            SELECT e.id, e.school_id, e.academic_year_id, e.name, e.exam_type, e.exam_date,
                   e.template_id, e.question_count, e.wrong_penalty_ratio, e.status, e.created_at,
                   ay.name AS academic_year_name,
                   ft.name AS template_name,
                   (SELECT COUNT(*) FROM exam_results er WHERE er.exam_id = e.id) AS result_count,
                   (SELECT COUNT(*) FROM exam_results er WHERE er.exam_id = e.id AND er.needs_review = 1) AS pending_review_count
            FROM exams e
            LEFT JOIN academic_years ay ON ay.id = e.academic_year_id
            LEFT JOIN form_templates ft ON ft.id = e.template_id
            WHERE e.school_id = :school_id
        ';
        $params = [':school_id' => $schoolId];

        if ($status !== null && $status !== '') {
            $sql .= ' AND e.status = :status';
            $params[':status'] = $status;
        }
        if ($q !== null && trim($q) !== '') {
            $sql .= ' AND e.name LIKE :q';
            $params[':q'] = '%' . trim($q) . '%';
        }

        $sql .= ' ORDER BY e.exam_date DESC, e.id DESC LIMIT 200';
        return $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function findDetailedById(int $examId): ?array
    {
        $exam = $this->findById($examId);
        if (!$exam) {
            return null;
        }

        $exam['scoring'] = is_string($exam['scoring_json'])
            ? (json_decode($exam['scoring_json'], true) ?: [])
            : ($exam['scoring_json'] ?? []);
        $exam['open_ended'] = is_string($exam['open_ended_json'])
            ? (json_decode($exam['open_ended_json'], true) ?: [])
            : ($exam['open_ended_json'] ?? []);
        unset($exam['scoring_json'], $exam['open_ended_json']);

        $exam['sections'] = $this->db->query(
            'SELECT es.id, es.subject_id, es.from_q, es.to_q, es.coefficient, s.name AS subject_name, s.code AS subject_code
             FROM exam_sections es
             INNER JOIN subjects s ON s.id = es.subject_id
             WHERE es.exam_id = :exam_id
             ORDER BY es.from_q ASC',
            [':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $exam['booklets'] = $this->db->select('exam_booklets', ['id', 'code', 'is_base'], [
            'exam_id' => $examId,
            'ORDER' => ['is_base' => 'DESC', 'code' => 'ASC'],
        ]) ?: [];

        $exam['classes'] = $this->db->query(
            'SELECT c.id, c.grade, c.section
             FROM exam_classes ec
             INNER JOIN classes c ON c.id = ec.class_id
             WHERE ec.exam_id = :exam_id
             ORDER BY c.grade ASC, c.section ASC',
            [':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $questions = $this->db->query(
            'SELECT eq.id, eq.booklet_id, eb.code AS booklet_code, eq.q_no, eq.base_q_no,
                    eq.subject_id, eq.outcome_id, eq.correct_option, eq.points, eq.is_cancelled,
                    eq.accepted_options_json,
                    s.name AS subject_name,
                    o.code AS outcome_code, o.title AS outcome_title
             FROM exam_questions eq
             INNER JOIN exam_booklets eb ON eb.id = eq.booklet_id
             LEFT JOIN subjects s ON s.id = eq.subject_id
             LEFT JOIN outcomes o ON o.id = eq.outcome_id
             WHERE eq.exam_id = :exam_id
             ORDER BY eb.is_base DESC, eb.code ASC, eq.q_no ASC',
            [':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $sectionMap = \App\Core\SectionNumbering::buildMap($exam['sections']);
        foreach ($questions as &$q) {
            $q['accepted_options'] = is_string($q['accepted_options_json'])
                ? (json_decode($q['accepted_options_json'], true) ?: [])
                : [];
            unset($q['accepted_options_json']);

            $secInfo = \App\Core\SectionNumbering::resolve($sectionMap, (int) $q['q_no'], $q['subject_name'] ?? null);
            $q['section_q_no'] = $secInfo['section_q_no'];
            if (empty($q['subject_name'])) {
                $q['subject_name'] = $secInfo['subject_name'];
            }
        }
        $exam['questions'] = $questions;

        return $exam;
    }
}
