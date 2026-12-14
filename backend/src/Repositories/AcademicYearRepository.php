<?php

declare(strict_types=1);

namespace App\Repositories;

final class AcademicYearRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'academic_years';
    }

    public function listAll(): array
    {
        return $this->findAll('*', ['ORDER' => ['start_date' => 'DESC', 'id' => 'DESC']]);
    }

    public function findCurrent(): ?array
    {
        return $this->findOne('*', ['is_current' => 1]);
    }

    public function setCurrent(int $yearId): void
    {
        $schoolId = $this->context->requireSchoolId();
        $this->db->update('academic_years', ['is_current' => 0], ['school_id' => $schoolId]);
        $this->db->update('academic_years', ['is_current' => 1], ['school_id' => $schoolId, 'id' => $yearId]);
    }
}
