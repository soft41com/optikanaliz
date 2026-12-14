<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;

final class TenantMiddleware
{
    public function __construct(
        private readonly RequestContext $context,
        private readonly bool $requireSchool = true
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        if ($this->context->isSuperAdmin()) {
            $headerSchoolId = $request->header('x-school-id') ?? $request->query('school_id');
            if ($headerSchoolId !== null && ctype_digit((string) $headerSchoolId)) {
                $this->context->setSchoolId((int) $headerSchoolId);
            }
        }

        if ($this->requireSchool && $this->context->schoolId() === null) {
            return Response::error(
                'SCHOOL_CONTEXT_REQUIRED',
                'Bu islem icin aktif bir okul secilmis olmalidir.',
                403
            );
        }

        return $next($request);
    }
}
