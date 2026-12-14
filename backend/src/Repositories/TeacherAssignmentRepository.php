<?php

declare(strict_types=1);

namespace App\Repositories;

final class TeacherAssignmentRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'teachers_classes_subjects';
    }

    public function listDetailed(): array
    {
        $schoolId = $this->context->requireSchoolId();
        $sql = '
            SELECT tcs.id, tcs.teacher_id, tcs.class_id, tcs.subject_id,
                   u.name AS teacher_name, u.surname AS teacher_surname, u.email AS teacher_email,
                   c.grade, c.section,
                   s.name AS subject_name, s.code AS subject_code
            FROM teachers_classes_subjects tcs
            INNER JOIN users u ON u.id = tcs.teacher_id
            INNER JOIN classes c ON c.id = tcs.class_id
            LEFT JOIN subjects s ON s.id = tcs.subject_id
            WHERE tcs.school_id = :school_id
            ORDER BY u.name ASC, c.grade ASC, c.section ASC, s.name ASC
        ';
        return $this->db->query($sql, [':school_id' => $schoolId])->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Returns unique class IDs assigned to a teacher within the current school.
     * @return int[]
     */
    public function getAssignedClassIds(int $teacherId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $rows = $this->db->query(
            'SELECT DISTINCT class_id FROM teachers_classes_subjects WHERE school_id = :school_id AND teacher_id = :teacher_id',
            [':school_id' => $schoolId, ':teacher_id' => $teacherId]
        )->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        return array_values(array_map('intval', $rows));
    }

    /**
     * Returns detailed class assignments (grade, section, subject names) for a teacher.
     */
    public function getAssignedClassesDetailed(int $teacherId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $rows = $this->db->query(
            'SELECT c.id, c.grade, c.section, GROUP_CONCAT(DISTINCT s.name ORDER BY s.name SEPARATOR \', \') AS subjects
             FROM teachers_classes_subjects tcs
             INNER JOIN classes c ON c.id = tcs.class_id
             LEFT JOIN subjects s ON s.id = tcs.subject_id
             WHERE tcs.school_id = :school_id AND tcs.teacher_id = :teacher_id
             GROUP BY c.id, c.grade, c.section
             ORDER BY c.grade ASC, c.section ASC',
            [':school_id' => $schoolId, ':teacher_id' => $teacherId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'grade' => (int) $r['grade'],
            'section' => (string) $r['section'],
            'label' => $r['grade'] . '-' . $r['section'],
            'subjects' => (string) ($r['subjects'] ?? ''),
        ], $rows);
    }

    /**
     * Synchronizes multiple teachers assigned to a single class.
     * Unselected teachers are removed from this class; selected teachers without an existing assignment are added.
     *
     * @param int[] $teacherIds
     */
    public function syncTeachersForClass(int $classId, array $teacherIds, ?int $subjectId = null): void
    {
        $schoolId = $this->context->requireSchoolId();
        $teacherIds = array_values(array_unique(array_filter(array_map('intval', $teacherIds), static fn (int $x) => $x > 0)));

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $existing = $this->db->select('teachers_classes_subjects', ['id', 'teacher_id', 'subject_id'], [
                'school_id' => $schoolId,
                'class_id' => $classId,
            ]) ?: [];

            $keptTeachers = [];
            $keptPairs = [];
            foreach ($existing as $row) {
                $tid = (int) $row['teacher_id'];
                if (!in_array($tid, $teacherIds, true)) {
                    $this->db->delete('teachers_classes_subjects', [
                        'id' => (int) $row['id'],
                        'school_id' => $schoolId,
                    ]);
                } else {
                    $keptTeachers[$tid] = true;
                    $sidKey = $row['subject_id'] === null ? 'null' : (string) $row['subject_id'];
                    $keptPairs[$tid . ':' . $sidKey] = true;
                }
            }

            foreach ($teacherIds as $tid) {
                if ($subjectId !== null) {
                    if (!isset($keptPairs[$tid . ':' . $subjectId])) {
                        $this->db->insert('teachers_classes_subjects', [
                            'school_id' => $schoolId,
                            'teacher_id' => $tid,
                            'class_id' => $classId,
                            'subject_id' => $subjectId,
                        ]);
                    }
                } elseif (!isset($keptTeachers[$tid])) {
                    $this->db->insert('teachers_classes_subjects', [
                        'school_id' => $schoolId,
                        'teacher_id' => $tid,
                        'class_id' => $classId,
                        'subject_id' => null,
                    ]);
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Synchronizes multiple classes assigned to a single teacher.
     * Unselected classes are removed for this teacher; selected classes without an existing assignment are added.
     *
     * @param int[] $classIds
     */
    public function syncClassesForTeacher(int $teacherId, array $classIds, ?int $subjectId = null): void
    {
        $schoolId = $this->context->requireSchoolId();
        $classIds = array_values(array_unique(array_filter(array_map('intval', $classIds), static fn (int $x) => $x > 0)));

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $existing = $this->db->select('teachers_classes_subjects', ['id', 'class_id', 'subject_id'], [
                'school_id' => $schoolId,
                'teacher_id' => $teacherId,
            ]) ?: [];

            $keptClasses = [];
            $keptPairs = [];
            foreach ($existing as $row) {
                $cid = (int) $row['class_id'];
                if (!in_array($cid, $classIds, true)) {
                    $this->db->delete('teachers_classes_subjects', [
                        'id' => (int) $row['id'],
                        'school_id' => $schoolId,
                    ]);
                } else {
                    $keptClasses[$cid] = true;
                    $sidKey = $row['subject_id'] === null ? 'null' : (string) $row['subject_id'];
                    $keptPairs[$cid . ':' . $sidKey] = true;
                }
            }

            foreach ($classIds as $cid) {
                if ($subjectId !== null) {
                    if (!isset($keptPairs[$cid . ':' . $subjectId])) {
                        $this->db->insert('teachers_classes_subjects', [
                            'school_id' => $schoolId,
                            'teacher_id' => $teacherId,
                            'class_id' => $cid,
                            'subject_id' => $subjectId,
                        ]);
                    }
                } elseif (!isset($keptClasses[$cid])) {
                    $this->db->insert('teachers_classes_subjects', [
                        'school_id' => $schoolId,
                        'teacher_id' => $teacherId,
                        'class_id' => $cid,
                        'subject_id' => null,
                    ]);
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
