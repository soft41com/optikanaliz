<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\MailService;
use App\Services\ShareLinkService;

final class ShareController
{
    public function __construct(
        private readonly ShareLinkService $shareLinks,
        private readonly MailService $mail
    ) {
    }

    public function generate(Request $request): Response
    {
        $examId = (int) $request->param('id');
        $input = $request->json();

        $expiresDays = isset($input['expires_days']) ? (int) $input['expires_days'] : 14;
        $maxViews = isset($input['max_views']) ? (int) $input['max_views'] : 50;
        $verifyMode = (string) ($input['verify_mode'] ?? 'none');
        $sentVia = (string) ($input['sent_via'] ?? 'sms');
        $publish = !array_key_exists('publish_exam', $input) || (bool) $input['publish_exam'];

        $result = $this->shareLinks->generateForExam(
            $examId,
            $expiresDays,
            $maxViews,
            $verifyMode,
            $sentVia,
            $publish,
            $request->ip()
        );

        return Response::created($result);
    }

    public function listLinks(Request $request): Response
    {
        $examId = (int) $request->param('id');
        return Response::ok($this->shareLinks->listByExam($examId));
    }

    public function sendEmail(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'email' => 'required|email',
            'exam_name' => 'required|min:2',
            'url' => 'required|min:10',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'E-posta gonderim bilgileri gecersiz.', 422, $errors);
        }

        $res = $this->mail->sendResultLink(
            (string) $input['email'],
            (string) $input['exam_name'],
            (string) $input['url']
        );
        return Response::ok($res);
    }
}
