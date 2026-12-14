<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;

final class RoleMiddleware
{
    /** @param string[] $allowedRoles */
    public function __construct(
        private readonly RequestContext $context,
        private readonly array $allowedRoles
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $role = $this->context->role();
        if ($role === null || !in_array($role, $this->allowedRoles, true)) {
            return Response::error(
                'FORBIDDEN',
                'Bu islemi gerceklestirmek icin yetkiniz bulunmuyor.',
                403
            );
        }

        return $next($request);
    }
}
