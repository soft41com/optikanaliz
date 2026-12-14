<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Services\SmsService;

final class SmsController
{
    public function __construct(
        private readonly SmsService $sms,
        private readonly RequestContext $context
    ) {
    }

    public function preview(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'exam_id' => 'required|integer',
            'target' => 'required|in:parent,student,both',
            'template' => 'required|min:5|max:600',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'SMS onizleme parametreleri gecersiz.', 422, $errors);
        }

        $preview = $this->sms->previewBatch(
            (int) $input['exam_id'],
            (string) $input['target'],
            (string) $input['template']
        );
        unset($preview['recipients']); // Keep response lightweight (samples included)
        return Response::ok($preview);
    }

    public function send(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'exam_id' => 'required|integer',
            'target' => 'required|in:parent,student,both',
            'template' => 'required|min:5|max:600',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'SMS gonderim parametreleri gecersiz.', 422, $errors);
        }

        $processNow = !array_key_exists('process_now', $input) || (bool) $input['process_now'];
        $res = $this->sms->enqueueBatch(
            (int) $input['exam_id'],
            (string) $input['target'],
            (string) $input['template'],
            $processNow,
            $request->ip()
        );
        return Response::ok($res);
    }

    public function processQueue(Request $request): Response
    {
        $res = $this->sms->processQueue(100, $this->context->schoolId());
        return Response::ok($res);
    }

    public function logs(Request $request): Response
    {
        $limit = (int) ($request->query('limit', 100));
        return Response::ok($this->sms->listLogs($limit));
    }

    public function getConfig(Request $request): Response
    {
        return Response::ok($this->sms->getSchoolConfig());
    }

    public function updateConfig(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'provider' => 'required|in:mock,netgsm,vatansms,iletimerkezi,verimor',
            'sender_header' => 'max:64',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'SMS yapilandirma verileri gecersiz.', 422, $errors);
        }

        $saved = $this->sms->saveSchoolConfig($input, $request->ip());
        return Response::ok($saved);
    }

    public function testConfig(Request $request): Response
    {
        $input = $request->json();
        $testPhone = isset($input['phone']) ? trim((string) $input['phone']) : null;
        $res = $this->sms->testSchoolConfig($testPhone, $request->ip());
        return Response::ok($res);
    }

    public function dlrWebhook(Request $request): Response
    {
        $input = $request->json();
        $msgId = (string) ($input['provider_msg_id'] ?? $request->query('bulkid') ?? '');
        $status = (string) ($input['status'] ?? $request->query('status') ?? 'delivered');

        if ($msgId === '') {
            return Response::error('VALIDATION_ERROR', 'provider_msg_id zorunludur.', 422);
        }

        $updated = $this->sms->handleDlrWebhook($msgId, $status);
        return Response::ok(['updated' => $updated]);
    }
}
