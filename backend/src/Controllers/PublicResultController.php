<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ShareLinkService;

final class PublicResultController
{
    public function __construct(private readonly ShareLinkService $shareLinks)
    {
    }

    public function show(Request $request): Response
    {
        $code = (string) $request->param('code');
        $verify = $request->query('verify');
        $data = $this->shareLinks->resolvePublic(
            $code,
            is_string($verify) ? $verify : null,
            $request->ip(),
            $request->userAgent()
        );

        return Response::ok($data)->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function verify(Request $request): Response
    {
        $code = (string) $request->param('code');
        $input = $request->json();
        $verifyCode = (string) ($input['code'] ?? $input['verify'] ?? '');

        $data = $this->shareLinks->resolvePublic(
            $code,
            $verifyCode,
            $request->ip(),
            $request->userAgent()
        );

        return Response::ok($data)->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
