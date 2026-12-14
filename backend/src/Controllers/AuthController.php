<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly RequestContext $context,
        private readonly array $config
    ) {
    }

    public function login(Request $request): Response
    {
        $input = $request->json();
        $identifier = trim((string) ($input['phone'] ?? $input['identifier'] ?? $input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($identifier === '' || mb_strlen($password) < 6) {
            return Response::error('VALIDATION_ERROR', 'Lutfen telefon numarasi ve en az 6 karakterli parolanizi girin.', 422, [
                'phone' => $identifier === '' ? 'Telefon numarasi zorunludur.' : null,
                'password' => mb_strlen($password) < 6 ? 'Parola en az 6 karakter olmalidir.' : null,
            ]);
        }

        $selectedUserId = !empty($input['user_id']) ? (int) $input['user_id'] : null;

        $result = $this->auth->login(
            $identifier,
            $password,
            $request->ip(),
            $request->userAgent(),
            $selectedUserId
        );

        if (!empty($result['requires_context_selection'])) {
            return Response::ok($result);
        }

        return $this->respondWithAuthCookies($result);
    }

    public function selectContext(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'selection_token' => 'required',
            'user_id' => 'required|integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Kurum secim bilgileri gecersiz.', 422, $errors);
        }

        $result = $this->auth->selectContext(
            (string) $input['selection_token'],
            (int) $input['user_id'],
            $request->ip(),
            $request->userAgent()
        );

        return $this->respondWithAuthCookies($result);
    }

    public function switchContext(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'user_id' => 'required|integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Gecersiz kurum/hesap secimi.', 422, $errors);
        }

        $result = $this->auth->switchContext(
            (int) $this->context->userId(),
            $this->context->allowedContextUserIds(),
            (int) $input['user_id'],
            $request->cookie('oa_refresh'),
            $request->ip(),
            $request->userAgent()
        );

        return $this->respondWithAuthCookies($result);
    }

    public function refresh(Request $request): Response
    {
        $rawRefresh = $request->cookie('oa_refresh');
        $result = $this->auth->refresh($rawRefresh, $request->ip(), $request->userAgent());
        return $this->respondWithAuthCookies($result);
    }

    public function logout(Request $request): Response
    {
        $rawRefresh = $request->cookie('oa_refresh');
        $this->auth->logout($rawRefresh, $this->context->userId(), $request->ip());

        $secure = (bool) $this->config['jwt']['cookie_secure'];
        $sameSite = (string) $this->config['jwt']['cookie_samesite'];

        return Response::ok(['message' => 'Oturum basariyla kapatildi.'])
            ->withCookie('oa_refresh', '', time() - 3600, '/api/v1/auth', $secure, true, $sameSite)
            ->withCookie('oa_csrf', '', time() - 3600, '/', $secure, false, $sameSite);
    }

    public function me(Request $request): Response
    {
        $user = $this->context->user();
        if (!$user) {
            return Response::error('UNAUTHORIZED', 'Oturum bulunamadi.', 401);
        }
        return Response::ok([
            'user' => $this->auth->buildUserProfile(
                $user,
                $this->context->impersonatedBy(),
                $this->context->allowedContextUserIds()
            ),
        ]);
    }

    public function impersonate(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'school_id' => 'required|integer',
            'principal_id' => 'integer',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Gecersiz okul veya mudur secimi.', 422, $errors);
        }

        $superAdminId = (int) $this->context->userId();
        $schoolId = (int) $input['school_id'];
        $principalId = !empty($input['principal_id']) ? (int) $input['principal_id'] : null;

        $result = $this->auth->impersonateSchoolPrincipal(
            $superAdminId,
            $schoolId,
            $principalId,
            $request->ip(),
            $request->userAgent()
        );

        return $this->respondWithAuthCookies($result);
    }

    public function stopImpersonation(Request $request): Response
    {
        $superAdminId = $this->context->impersonatedBy();
        if (!$superAdminId) {
            return Response::error('NOT_IMPERSONATING', 'Aktif bir mudur oturumu devralinmamis.', 400);
        }

        $rawRefresh = $request->cookie('oa_refresh');
        $result = $this->auth->stopImpersonation(
            $superAdminId,
            $rawRefresh,
            $request->ip(),
            $request->userAgent()
        );

        return $this->respondWithAuthCookies($result);
    }

    private function respondWithAuthCookies(array $result): Response
    {
        $refreshTtl = (int) $this->config['jwt']['refresh_ttl'];
        $secure = (bool) $this->config['jwt']['cookie_secure'];
        $sameSite = (string) $this->config['jwt']['cookie_samesite'];
        $expires = time() + $refreshTtl;

        return Response::ok([
            'access_token' => $result['access_token'],
            'expires_in' => $result['expires_in'],
            'csrf_token' => $result['csrf_token'],
            'user' => $result['user'],
        ])
            ->withCookie('oa_refresh', $result['refresh_token'], $expires, '/api/v1/auth', $secure, true, $sameSite)
            ->withCookie('oa_csrf', $result['csrf_token'], $expires, '/', $secure, false, $sameSite);
    }
}
