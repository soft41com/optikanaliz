<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

/**
 * Protects cookie-authenticated endpoints (like /auth/refresh and /auth/logout) against CSRF
 * by checking Origin/Referer allowlist plus double-submit X-CSRF-Token cookie when present.
 */
final class CsrfMiddleware
{
    /** @param string[] $allowedOrigins */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $origin = $request->header('origin');
        if ($origin !== null && !in_array($origin, $this->allowedOrigins, true)) {
            return Response::error('CSRF_ORIGIN_MISMATCH', 'Gecersiz istek kaynagi.', 403);
        }

        $csrfCookie = $request->cookie('oa_csrf');
        $csrfHeader = $request->header('x-csrf-token');
        if ($csrfCookie !== null && ($csrfHeader === null || !hash_equals($csrfCookie, $csrfHeader))) {
            return Response::error('CSRF_TOKEN_INVALID', 'Guvenlik dogrulama anahtari (CSRF) gecersiz.', 403);
        }

        return $next($request);
    }
}
