<?php

declare(strict_types=1);

namespace App\Repositories;

final class FormTemplateRepository extends BaseRepository
{
    protected bool $tenantScoped = false;

    protected function table(): string
    {
        return 'form_templates';
    }

    /**
     * Lists templates visible to a specific school:
     * - Global / Super Admin system templates (is_system = 1)
     * - Private templates belonging ONLY to this school (school_id = $schoolId)
     */
    public function listAvailableForSchool(int $schoolId): array
    {
        $sql = '
            SELECT ft.id, ft.school_id, ft.code, ft.name, ft.definition_json, ft.preview_image, ft.is_system, ft.created_at,
                   s.name AS school_name
            FROM form_templates ft
            LEFT JOIN schools s ON s.id = ft.school_id
            WHERE ft.is_system = 1 OR ft.school_id = :school_id
            ORDER BY ft.is_system DESC, ft.id DESC
        ';
        $rows = $this->db->query($sql, [':school_id' => $schoolId])->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'hydrate'], $rows);
    }

    /**
     * Lists templates for Super Admin (all system templates first, plus school-owned templates with school names).
     */
    public function listAllForSuperAdmin(): array
    {
        $sql = '
            SELECT ft.id, ft.school_id, ft.code, ft.name, ft.definition_json, ft.preview_image, ft.is_system, ft.created_at,
                   s.name AS school_name
            FROM form_templates ft
            LEFT JOIN schools s ON s.id = ft.school_id
            ORDER BY ft.is_system DESC, ft.id DESC
        ';
        $rows = $this->db->query($sql)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return array_map([$this, 'hydrate'], $rows);
    }

    public function findAccessible(int $id, int $schoolId): ?array
    {
        $sql = '
            SELECT ft.id, ft.school_id, ft.code, ft.name, ft.definition_json, ft.preview_image, ft.is_system, ft.created_at,
                   s.name AS school_name
            FROM form_templates ft
            LEFT JOIN schools s ON s.id = ft.school_id
            WHERE ft.id = :id AND (ft.is_system = 1 OR ft.school_id = :school_id)
            LIMIT 1
        ';
        $row = $this->db->query($sql, [':id' => $id, ':school_id' => $schoolId])->fetch(\PDO::FETCH_ASSOC);
        return $row ? $this->hydrate($row) : null;
    }

    public function findByIdDecoded(int $id): ?array
    {
        $sql = '
            SELECT ft.id, ft.school_id, ft.code, ft.name, ft.definition_json, ft.preview_image, ft.is_system, ft.created_at,
                   s.name AS school_name
            FROM form_templates ft
            LEFT JOIN schools s ON s.id = ft.school_id
            WHERE ft.id = :id
            LIMIT 1
        ';
        $row = $this->db->query($sql, [':id' => $id])->fetch(\PDO::FETCH_ASSOC);
        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['school_id'] = $row['school_id'] !== null ? (int) $row['school_id'] : null;
        $row['is_system'] = (int) $row['is_system'];
        $row['definition'] = is_string($row['definition_json'])
            ? (json_decode($row['definition_json'], true) ?: [])
            : ($row['definition_json'] ?? []);
        unset($row['definition_json']);
        return $row;
    }
}
