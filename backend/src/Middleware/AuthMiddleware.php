<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuthService;

final class AuthMiddleware
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly UserRepository $users,
        private readonly RequestContext $context
    ) {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return Response::error('UNAUTHORIZED', 'Oturum dogrulama anahtari eksik.', 401);
        }

        try {
            $claims = $this->authService->verifyAccessToken($token);
        } catch (\Throwable $e) {
            return Response::error('TOKEN_INVALID', 'Oturum suresi dolmus veya gecersiz.', 401);
        }

        $user = $this->users->findById((int) ($claims['sub'] ?? 0));
        if (!$user || !(int) $user['is_active']) {
            return Response::error('ACCOUNT_INACTIVE', 'Kullanici hesabi aktif degil.', 401);
        }

        $impersonatedBy = !empty($claims['imp_by']) ? (int) $claims['imp_by'] : null;
        $ctxIds = isset($claims['ctx_ids']) && is_array($claims['ctx_ids'])
            ? array_map('intval', $claims['ctx_ids'])
            : [];
        $this->authService->assertSchoolLicenseActive($user, $impersonatedBy);

        unset($user['password_hash']);
        $this->context->setUser($user, $impersonatedBy, $ctxIds);

        return $next($request);
    }
}
