<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

final class SecurityHeadersMiddleware
{
    public function __construct(private readonly bool $isProduction = false)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $res = $next($request)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->withHeader('Permissions-Policy', 'camera=(self), microphone=()')
            ->withHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        if ($this->isProduction) {
            $res = $res->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $res;
    }
}
