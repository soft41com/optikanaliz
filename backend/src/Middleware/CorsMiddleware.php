<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

final class CorsMiddleware
{
    /** @param string[] $allowedOrigins */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $origin = $request->header('origin');
        $isAllowed = $origin !== null && in_array($origin, $this->allowedOrigins, true);

        if ($request->method === 'OPTIONS') {
            $res = new Response(null, 204);
        } else {
            $res = $next($request);
        }

        if ($isAllowed) {
            $res = $res
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withHeader('Access-Control-Allow-Credentials', 'true')
                ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS')
                ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-CSRF-Token, X-School-Id')
                ->withHeader('Access-Control-Expose-Headers', 'Content-Disposition, X-Student-Count')
                ->withHeader('Vary', 'Origin');
        }

        return $res;
    }
}
