<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;

final class RateLimitMiddleware
{
    public function __construct(
        private readonly string $cacheDir,
        private readonly string $bucket,
        private readonly int $maxAttempts = 60,
        private readonly int $windowSeconds = 60
    ) {
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
    }

    public function __invoke(Request $request, callable $next): Response
    {
        $key = hash('sha256', $this->bucket . '|' . $request->ip());
        $file = rtrim($this->cacheDir, '/\\') . '/rl_' . $key . '.json';
        $now = time();

        $data = ['count' => 0, 'reset' => $now + $this->windowSeconds];
        if (is_file($file)) {
            $decoded = json_decode((string) @file_get_contents($file), true);
            if (is_array($decoded) && isset($decoded['reset']) && (int) $decoded['reset'] > $now) {
                $data = $decoded;
            }
        }

        if ((int) $data['count'] >= $this->maxAttempts) {
            $retryAfter = max(1, (int) $data['reset'] - $now);
            return Response::error(
                'RATE_LIMIT_EXCEEDED',
                'Cok fazla istek gonderdiniz. Lutfen biraz sonra tekrar deneyin.',
                429,
                ['retry_after' => $retryAfter]
            )->withHeader('Retry-After', (string) $retryAfter);
        }

        $data['count'] = (int) $data['count'] + 1;
        @file_put_contents($file, json_encode($data), LOCK_EX);

        return $next($request)
            ->withHeader('X-RateLimit-Limit', (string) $this->maxAttempts)
            ->withHeader('X-RateLimit-Remaining', (string) max(0, $this->maxAttempts - $data['count']));
    }
}
