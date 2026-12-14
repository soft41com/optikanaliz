<?php

declare(strict_types=1);

namespace App\Repositories;

/**
 * Tenant-scoped Student repository (supports pagination, teacher class-scoping, and student/parent portal lookups).
 */
final class StudentRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'students';
    }

    public function findByUserId(int $userId): ?array
    {
        $schoolId = $this->context->requireSchoolId();
        $sql = '
            SELECT s.*, c.grade AS class_grade, c.section AS class_section
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            WHERE s.school_id = :school_id AND s.user_id = :user_id
            LIMIT 1
        ';
        $row = $this->db->query($sql, [':school_id' => $schoolId, ':user_id' => $userId])->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['class_label'] = ($row['class_grade'] && $row['class_section'])
            ? ($row['class_grade'] . '-' . $row['class_section'])
            : '—';
        return $row;
    }

    public function findByStudentNo(string $studentNo): ?array
    {
        return $this->findOne('*', ['student_no' => trim($studentNo)]);
    }

    /**
     * Server-side paginated and filtered student listing within tenant scope.
     * Optional $allowedClassIds restricts visibility (used for teacher class-scoped access).
     * @param int[]|null $allowedClassIds
     * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(
        int $page = 1,
        int $perPage = 25,
        ?string $q = null,
        ?int $classId = null,
        string $sortBy = 'student_no',
        string $sortDir = 'ASC',
        ?array $allowedClassIds = null
    ): array {
        $schoolId = $this->context->requireSchoolId();
        $page = max(1, $page);
        $perPage = min(200, max(5, $perPage));
        $offset = ($page - 1) * $perPage;

        if ($allowedClassIds !== null && empty($allowedClassIds)) {
            return [
                'items' => [],
                'total' => 0,
                'page' => $page,
                'per_page' => $perPage,
                'total_pages' => 1,
            ];
        }

        $allowedSort = [
            'student_no' => 's.student_no',
            'name' => 's.name',
            'surname' => 's.surname',
            'class' => 'c.grade',
            'created_at' => 's.created_at',
        ];
        $orderCol = $allowedSort[$sortBy] ?? 's.student_no';
        $dir = strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC';

        $whereSql = 'WHERE s.school_id = :school_id';
        $params = [':school_id' => $schoolId];

        if ($allowedClassIds !== null) {
            $safeIds = array_values(array_unique(array_map('intval', $allowedClassIds)));
            $inList = implode(',', $safeIds);
            $whereSql .= " AND s.class_id IN ({$inList})";
        }

        if ($classId !== null) {
            $whereSql .= ' AND s.class_id = :class_id';
            $params[':class_id'] = $classId;
        }

        if ($q !== null && trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $whereSql .= " AND (s.student_no LIKE :q1 OR s.name LIKE :q2 OR s.surname LIKE :q3 OR CONCAT(s.name, ' ', s.surname) LIKE :q4)";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $countSql = "SELECT COUNT(*) FROM students s {$whereSql}";
        $total = (int) $this->db->query($countSql, $params)->fetchColumn();

        $sql = "
            SELECT s.id, s.school_id, s.user_id, s.student_no, s.name, s.surname, s.class_id,
                   s.birth_year, s.phone_student, s.phone_parent1, s.phone_parent2,
                   s.kvkk_consent_at, s.is_anonymized, s.created_at,
                   c.grade AS class_grade, c.section AS class_section,
                   u.email AS user_email, u.phone AS user_phone
            FROM students s
            LEFT JOIN classes c ON c.id = s.class_id
            LEFT JOIN users u ON u.id = s.user_id
            {$whereSql}
            ORDER BY {$orderCol} {$dir}, s.id ASC
            LIMIT {$perPage} OFFSET {$offset}
        ";
        $items = $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (!empty($items)) {
            $studentIds = array_map(static fn (array $r): int => (int) $r['id'], $items);
            $idList = implode(',', $studentIds);
            $pRows = $this->db->query(
                "SELECT p.id AS link_id, p.student_id, p.user_id, p.relation,
                        u.name, u.surname, u.phone, u.email, u.is_active
                 FROM parents p
                 INNER JOIN users u ON u.id = p.user_id
                 WHERE p.school_id = :school_id AND p.student_id IN ({$idList})
                 ORDER BY p.id ASC",
                [':school_id' => $schoolId]
            )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

            $byStudent = [];
            foreach ($pRows as $pr) {
                $sid = (int) $pr['student_id'];
                $byStudent[$sid][] = [
                    'link_id' => (int) $pr['link_id'],
                    'user_id' => (int) $pr['user_id'],
                    'name' => $pr['name'],
                    'surname' => $pr['surname'],
                    'full_name' => trim($pr['name'] . ' ' . $pr['surname']),
                    'phone' => $pr['phone'],
                    'email' => $pr['email'],
                    'relation' => $pr['relation'],
                    'is_active' => (int) $pr['is_active'],
                ];
            }
            foreach ($items as &$item) {
                $item['linked_parents'] = $byStudent[(int) $item['id']] ?? [];
            }
            unset($item);
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public function findForParentUser(int $parentUserId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $sql = '
            SELECT s.id, s.student_no, s.name, s.surname, s.class_id,
                   c.grade AS class_grade, c.section AS class_section,
                   p.relation
            FROM parents p
            INNER JOIN students s ON s.id = p.student_id
            LEFT JOIN classes c ON c.id = s.class_id
            WHERE p.school_id = :school_id AND p.user_id = :user_id
            ORDER BY s.name ASC, s.surname ASC
        ';
        $rows = $this->db->query($sql, [
            ':school_id' => $schoolId,
            ':user_id' => $parentUserId,
        ])->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['class_id'] = $r['class_id'] !== null ? (int) $r['class_id'] : null;
            $r['full_name'] = trim($r['name'] . ' ' . $r['surname']);
            $r['class_label'] = ($r['class_grade'] && $r['class_section'])
                ? ($r['class_grade'] . '-' . $r['class_section'])
                : '—';
        }
        unset($r);
        return $rows;
    }

    /**
     * Returns all scored/participated exams for a list of student IDs (for Student & Parent portals).
     * @param int[] $studentIds
     */
    public function listExamsForStudents(array $studentIds, ?string $q = null, ?string $status = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn ($v) => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $schoolId = $this->context->requireSchoolId();
        $inList = implode(',', $ids);
        $where = "WHERE er.school_id = :school_id AND er.student_id IN ({$inList})";
        $params = [':school_id' => $schoolId];

        if ($status !== null && trim($status) !== '') {
            $where .= ' AND e.status = :status';
            $params[':status'] = trim($status);
        }
        if ($q !== null && trim($q) !== '') {
            $where .= ' AND (e.name LIKE :q OR s.name LIKE :q2 OR s.surname LIKE :q3)';
            $like = '%' . trim($q) . '%';
            $params[':q'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }

        $sql = "
            SELECT e.id, e.name, e.exam_type, e.exam_date, e.question_count, e.status,
                   er.id AS result_id, er.student_id, er.correct_count, er.wrong_count, er.blank_count,
                   er.net, er.score, er.rank_school, er.rank_class, er.percentile,
                   s.student_no, s.name AS student_name, s.surname AS student_surname,
                   c.grade AS class_grade, c.section AS class_section
            FROM exam_results er
            INNER JOIN exams e ON e.id = er.exam_id
            INNER JOIN students s ON s.id = er.student_id
            LEFT JOIN classes c ON c.id = s.class_id
            {$where}
            ORDER BY e.exam_date DESC, e.id DESC, s.name ASC
        ";
        $rows = $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['result_id'] = (int) $r['result_id'];
            $r['student_id'] = (int) $r['student_id'];
            $r['question_count'] = (int) $r['question_count'];
            $r['correct_count'] = (int) $r['correct_count'];
            $r['wrong_count'] = (int) $r['wrong_count'];
            $r['blank_count'] = (int) $r['blank_count'];
            $r['net'] = (float) $r['net'];
            $r['score'] = (float) $r['score'];
            $r['rank_school'] = $r['rank_school'] !== null ? (int) $r['rank_school'] : null;
            $r['rank_class'] = $r['rank_class'] !== null ? (int) $r['rank_class'] : null;
            $r['percentile'] = $r['percentile'] !== null ? (float) $r['percentile'] : null;
            $r['student_full_name'] = trim($r['student_name'] . ' ' . $r['student_surname']);
            $r['class_label'] = ($r['class_grade'] && $r['class_section'])
                ? ($r['class_grade'] . '-' . $r['class_section'])
                : '—';
        }
        unset($r);
        return $rows;
    }
}
