<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Data\StaticOutcomesCatalog;

/**
 * Global, read-only curriculum outcomes repository (LGS, TYT, AYT, KPSS).
 */
final class OutcomeRepository extends BaseRepository
{
    protected bool $tenantScoped = false;
    private static bool $checkedSeed = false;

    protected function table(): string
    {
        return 'outcomes';
    }

    public function ensureSeeded(): void
    {
        if (self::$checkedSeed) {
            return;
        }
        $count = (int) ($this->db->count('outcomes', ['is_system' => 1]) ?? 0);
        if ($count === 0) {
            StaticOutcomesCatalog::syncToDatabase($this->db->pdo);
        }
        self::$checkedSeed = true;
    }

    /**
     * Searches the static curriculum catalog with optional exam_type, subject_name, and keyword filters.
     *
     * @return list<array<string, mixed>>
     */
    public function search(?string $examType = null, ?string $subjectName = null, ?string $q = null): array
    {
        $this->ensureSeeded();

        $sql = '
            SELECT o.id, o.exam_type, o.subject_name, o.unit_name, o.grade, o.code, o.title, o.sort_order, o.is_system
            FROM outcomes o
            WHERE o.is_system = 1
        ';
        $params = [];

        if ($examType !== null && trim($examType) !== '') {
            $sql .= ' AND o.exam_type = :exam_type';
            $params[':exam_type'] = strtoupper(trim($examType));
        }
        if ($subjectName !== null && trim($subjectName) !== '') {
            $sql .= ' AND o.subject_name = :subject_name';
            $params[':subject_name'] = trim($subjectName);
        }
        if ($q !== null && trim($q) !== '') {
            $sql .= ' AND (o.code LIKE :q1 OR o.title LIKE :q2 OR o.subject_name LIKE :q3 OR o.unit_name LIKE :q4)';
            $like = '%' . trim($q) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $sql .= " ORDER BY FIELD(o.exam_type, 'LGS', 'TYT', 'AYT', 'KPSS'), o.sort_order ASC, o.id ASC";
        return $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Returns structured exam type headings (LGS, TYT, AYT, KPSS) with their ordered subjects and counts.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogSummary(): array
    {
        $this->ensureSeeded();

        $rows = $this->db->query("
            SELECT exam_type, subject_name, COUNT(*) AS outcome_count, MIN(sort_order) AS min_order
            FROM outcomes
            WHERE is_system = 1
            GROUP BY exam_type, subject_name
            ORDER BY FIELD(exam_type, 'LGS', 'TYT', 'AYT', 'KPSS'), min_order ASC
        ")->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $grouped = [];
        foreach (StaticOutcomesCatalog::EXAM_TYPES as $code => $meta) {
            $grouped[$code] = [
                'code' => $code,
                'label' => $meta['label'],
                'full_name' => $meta['full_name'],
                'description' => $meta['description'],
                'subject_count' => 0,
                'outcome_count' => 0,
                'subjects' => [],
            ];
        }

        foreach ($rows as $row) {
            $type = (string) $row['exam_type'];
            if (!isset($grouped[$type])) {
                continue;
            }
            $cnt = (int) $row['outcome_count'];
            $grouped[$type]['subjects'][] = [
                'name' => (string) $row['subject_name'],
                'outcome_count' => $cnt,
            ];
            $grouped[$type]['subject_count']++;
            $grouped[$type]['outcome_count'] += $cnt;
        }

        return array_values($grouped);
    }
}
