<?php

declare(strict_types=1);

namespace App\Repositories;

final class SubjectRepository extends BaseRepository
{
    protected bool $tenantScoped = true;

    protected function table(): string
    {
        return 'subjects';
    }

    public function listAll(): array
    {
        return $this->findAll('*', ['ORDER' => ['name' => 'ASC']]);
    }

    public function findByCode(string $code): ?array
    {
        return $this->findOne('*', ['code' => strtoupper(trim($code))]);
    }
}
