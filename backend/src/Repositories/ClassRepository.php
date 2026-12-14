<?php

declare(strict_types=1);

namespace App\Repositories;

final class ClassRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'classes';
    }

    public function listWithStats(?int $academicYearId = null): array
    {
        $schoolId = $this->context->requireSchoolId();
        $sql = '
            SELECT c.id, c.school_id, c.grade, c.section, c.academic_year_id,
                   ay.name AS academic_year_name,
                   COUNT(s.id) AS student_count
            FROM classes c
            INNER JOIN academic_years ay ON ay.id = c.academic_year_id
            LEFT JOIN students s ON s.class_id = c.id AND s.school_id = c.school_id
            WHERE c.school_id = :school_id
        ';
        $params = [':school_id' => $schoolId];

        if ($academicYearId !== null) {
            $sql .= ' AND c.academic_year_id = :year_id';
            $params[':year_id'] = $academicYearId;
        }

        $sql .= ' GROUP BY c.id, c.school_id, c.grade, c.section, c.academic_year_id, ay.name
                  ORDER BY c.grade ASC, c.section ASC';

        return $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    public function findByGradeSection(int $academicYearId, int $grade, string $section): ?array
    {
        return $this->findOne('*', [
            'academic_year_id' => $academicYearId,
            'grade' => $grade,
            'section' => strtoupper(trim($section)),
        ]);
    }
}
