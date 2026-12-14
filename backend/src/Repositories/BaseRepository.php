<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\RequestContext;
use Medoo\Medoo;

/**
 * Base repository enforcing centralized multi-tenant isolation (school_id) via Medoo.
 */
abstract class BaseRepository
{
    protected bool $tenantScoped = true;

    public function __construct(
        protected readonly Medoo $db,
        protected readonly RequestContext $context
    ) {
    }

    abstract protected function table(): string;

    protected function applyTenantScope(array $where): array
    {
        if (!$this->tenantScoped) {
            return $where;
        }

        $schoolId = $this->context->requireSchoolId();

        if (isset($where['AND']) && is_array($where['AND'])) {
            $where['AND']['school_id'] = $schoolId;
            return $where;
        }

        $where['school_id'] = $schoolId;
        return $where;
    }

    public function findAll(array|string $columns = '*', array $where = []): array
    {
        $scoped = $this->applyTenantScope($where);
        return $this->db->select($this->table(), $columns, $scoped) ?: [];
    }

    public function findOne(array|string $columns = '*', array $where = []): ?array
    {
        $scoped = $this->applyTenantScope($where);
        $row = $this->db->get($this->table(), $columns, $scoped);
        return is_array($row) ? $row : null;
    }

    public function findById(int $id, array|string $columns = '*'): ?array
    {
        return $this->findOne($columns, ['id' => $id]);
    }

    public function count(array $where = []): int
    {
        $scoped = $this->applyTenantScope($where);
        return (int) $this->db->count($this->table(), $scoped);
    }

    public function insert(array $data): int
    {
        if ($this->tenantScoped && !array_key_exists('school_id', $data)) {
            $data['school_id'] = $this->context->requireSchoolId();
        }
        $this->db->insert($this->table(), $data);
        return (int) $this->db->id();
    }

    public function updateById(int $id, array $data): int
    {
        unset($data['school_id'], $data['id']);
        $scoped = $this->applyTenantScope(['id' => $id]);
        $stmt = $this->db->update($this->table(), $data, $scoped);
        return $stmt ? $stmt->rowCount() : 0;
    }

    public function deleteById(int $id): int
    {
        $scoped = $this->applyTenantScope(['id' => $id]);
        $stmt = $this->db->delete($this->table(), $scoped);
        return $stmt ? $stmt->rowCount() : 0;
    }
}
