<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class Phase6ShareSmsTest extends TestCase
{
    private function makeApp(): Application
    {
        return new Application(require dirname(__DIR__) . '/config/app.php');
    }

    private function tokenFor(string $email): string
    {
        $res = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/auth/login',
            [],
            ['content-type' => 'application/json'],
            [],
            [],
            json_encode(['email' => $email, 'password' => 'Demo1234!'])
        ));
        $this->assertSame(200, $res->getStatus());
        return $res->getBody()['data']['access_token'];
    }

    public function testShareLinkVerificationViewLimitSmsQueueAndDlr(): void
    {
        $adminToken = $this->tokenFor('mudur@ornekokul.test');

        // 1. Create quick exam + answer key + 1 student result (20260001 - Deniz Kaya)
        $examRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Faz 6 Paylasim Test Sinavi',
                'exam_type' => 'quiz',
                'exam_date' => '2026-12-10',
                'question_count' => 3,
                'booklets' => ['A'],
            ])
        ));
        $this->assertSame(201, $examRes->getStatus());
        $examId = (int) $examRes->getBody()['data']['id'];

        try {
            $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/exams/{$examId}/answer-key",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['booklet' => 'A', 'bulk_string' => 'ABC'])
            ));

            $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/results/bulk",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'results' => [[
                        'pageIndex' => 0,
                        'studentNo' => ['value' => '20260001', 'confidence' => 0.99],
                        'booklet' => ['value' => 'A', 'confidence' => 0.99],
                        'quality' => ['blur' => 0.95, 'alignment' => 'ok'],
                        'answers' => [
                            ['q' => 1, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.99],
                            ['q' => 2, 'marked' => 'B', 'state' => 'MARKED', 'confidence' => 0.99],
                            ['q' => 3, 'marked' => 'D', 'state' => 'MARKED', 'confidence' => 0.99],
                        ],
                    ]],
                ])
            ));

            // 2. Generate secure share link with student_no_last4 verification & max_views = 2
            $genRes = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/share/generate",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'expires_days' => 7,
                    'max_views' => 2,
                    'verify_mode' => 'student_no_last4',
                    'publish_exam' => true,
                ])
            ));
            $this->assertSame(201, $genRes->getStatus());
            $links = $genRes->getBody()['data']['links'];
            $this->assertCount(1, $links);
            $code = $links[0]['short_code'];

            // 3. Public GET without verify code -> gate active, NO student data leaked
            $gateRes = $this->makeApp()->handle(new Request('GET', "/api/v1/public/s/{$code}"));
            $this->assertSame(200, $gateRes->getStatus());
            $this->assertTrue($gateRes->getBody()['data']['requires_verification']);
            $this->assertArrayNotHasKey('report', $gateRes->getBody()['data']);

            // 4. Wrong verification code -> 403
            $badVerify = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/public/s/{$code}/verify",
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['code' => '9999'])
            ));
            $this->assertSame(403, $badVerify->getStatus());

            // 5. Correct last-4 ('0001') succeeds for view #1 and #2, blocked on #3 (410 LINK_VIEW_LIMIT)
            $ok1 = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/public/s/{$code}/verify",
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['code' => '0001'])
            ));
            $this->assertSame(200, $ok1->getStatus());
            $this->assertFalse($ok1->getBody()['data']['requires_verification']);
            $this->assertSame('20260001', $ok1->getBody()['data']['report']['student']['student_no']);

            $ok2 = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/public/s/{$code}/verify",
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['code' => '0001'])
            ));
            $this->assertSame(200, $ok2->getStatus());

            $blocked3 = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/public/s/{$code}/verify",
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['code' => '0001'])
            ));
            $this->assertSame(410, $blocked3->getStatus());
            $this->assertSame('LINK_VIEW_LIMIT', $blocked3->getBody()['error']['code']);

            // 6. SMS Preview (KVKK masking check) + Send + Dedupe + DLR webhook
            $prevRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/sms/preview',
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'exam_id' => $examId,
                    'target' => 'parent',
                    'template' => 'Sayin veli, {ad} adli ogrencinin {sinav} sonucu: {link}',
                ])
            ));
            $this->assertSame(200, $prevRes->getStatus());
            $prevData = $prevRes->getBody()['data'];
            $this->assertSame(1, $prevData['recipient_count']);
            $this->assertStringContainsString('D****', $prevData['samples'][0]['message']);

            $sendRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/sms/send',
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'exam_id' => $examId,
                    'target' => 'parent',
                    'template' => 'Sayin veli, {ad} adli ogrencinin {sinav} sonucu: {link}',
                    'process_now' => true,
                ])
            ));
            $this->assertSame(200, $sendRes->getStatus());
            $this->assertSame(1, $sendRes->getBody()['data']['queued']);
            $this->assertSame(1, $sendRes->getBody()['data']['processed']['sent']);

            // Second identical send is deduplicated!
            $dupSend = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/sms/send',
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'exam_id' => $examId,
                    'target' => 'parent',
                    'template' => 'Sayin veli, {ad} adli ogrencinin {sinav} sonucu: {link}',
                    'process_now' => true,
                ])
            ));
            $this->assertSame(0, $dupSend->getBody()['data']['queued']);
            $this->assertSame(1, $dupSend->getBody()['data']['deduped']);

            // DLR webhook updates log status to delivered
            $logsRes = $this->makeApp()->handle(new Request('GET', '/api/v1/sms/logs', [], ['authorization' => "Bearer {$adminToken}"]));
            $latestLog = $logsRes->getBody()['data'][0];
            $dlrRes = $this->makeApp()->handle(new Request(
                'POST',
                '/api/v1/webhooks/sms/dlr',
                [],
                ['content-type' => 'application/json'],
                [],
                [],
                json_encode(['provider_msg_id' => $latestLog['provider_msg_id'], 'status' => 'delivered'])
            ));
            $this->assertSame(200, $dlrRes->getStatus());
            $this->assertTrue($dlrRes->getBody()['data']['updated']);
        } finally {
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/exams/{$examId}", [], ['authorization' => "Bearer {$adminToken}"]));
        }
    }
}
