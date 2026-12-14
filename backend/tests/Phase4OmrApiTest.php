<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PHPUnit\Framework\TestCase;

final class Phase4OmrApiTest extends TestCase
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

    public function testPrintablePdfGenerationAndSecureUploadReviewFlow(): void
    {
        $token1 = $this->tokenFor('mudur@ornekokul.test');
        $token2 = $this->tokenFor('mudur@denemefen.test');

        // 1. Download printable A4 optical form PDFs for all system templates (including LGS, TYT, AYT)
        $templates = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $codes = array_column($templates, 'code');
        $this->assertContains('lgs-90q-v1', $codes);
        $this->assertContains('tyt-120q-v1', $codes);
        $this->assertContains('ayt-160q-v1', $codes);

        foreach ($templates as $tpl) {
            if (in_array($tpl['code'], ['lgs-90q-v1', 'tyt-120q-v1', 'ayt-160q-v1'], true)) {
                $pdfRes = $this->makeApp()->handle(new Request('GET', '/api/v1/templates/' . (int) $tpl['id'] . '/pdf', [], ['authorization' => "Bearer {$token1}"]));
                $this->assertSame(200, $pdfRes->getStatus(), "PDF uretimi basarisiz: {$tpl['code']}");
                $this->assertStringStartsWith('%PDF', (string) $pdfRes->getBody());
            }
        }
        $tplId = (int) $templates[0]['id'];

        // 2. Create temporary exam
        $createExam = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Faz 4 OMR Test Sinavi',
                'exam_type' => 'quiz',
                'exam_date' => '2026-12-10',
                'template_id' => $tplId,
                'question_count' => 5,
                'booklets' => ['A'],
            ])
        ));
        $this->assertSame(201, $createExam->getStatus());
        $examId = (int) $createExam->getBody()['data']['id'];

        $fakeJpg = sys_get_temp_dir() . '/oa_fake_' . uniqid() . '.jpg';
        file_put_contents($fakeJpg, 'THIS IS NOT A REAL JPEG');

        $realPng = sys_get_temp_dir() . '/oa_real_' . uniqid() . '.png';
        $im = imagecreatetruecolor(20, 20);
        imagepng($im, $realPng);
        imagedestroy($im);

        try {
            // 3. Reject spoofed magic-byte upload
            $badUp = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/uploads",
                [],
                ['authorization' => "Bearer {$token1}"],
                [],
                ['file' => ['name' => 'spoof.jpg', 'tmp_name' => $fakeJpg, 'size' => filesize($fakeJpg), 'error' => UPLOAD_ERR_OK]]
            ));
            $this->assertSame(422, $badUp->getStatus());
            $this->assertSame('INVALID_FILE_SIGNATURE', $badUp->getBody()['error']['code']);

            // 4. Accept real PNG upload & verify tenant-protected streaming
            $goodUp = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/uploads",
                [],
                ['authorization' => "Bearer {$token1}"],
                [],
                ['file' => ['name' => 'sheet.png', 'tmp_name' => $realPng, 'size' => filesize($realPng), 'error' => UPLOAD_ERR_OK]]
            ));
            $this->assertSame(201, $goodUp->getStatus());
            $uploadId = (int) $goodUp->getBody()['data']['id'];

            $serveOk = $this->makeApp()->handle(new Request('GET', "/api/v1/uploads/{$uploadId}/file", [], ['authorization' => "Bearer {$token1}"]));
            $this->assertSame(200, $serveOk->getStatus());
            $this->assertStringStartsWith("\x89PNG", (string) $serveOk->getBody());

            // School 2 CANNOT download School 1's upload!
            $serveCross = $this->makeApp()->handle(new Request('GET', "/api/v1/uploads/{$uploadId}/file", [], ['authorization' => "Bearer {$token2}"]));
            $this->assertSame(404, $serveCross->getStatus());

            // 5. Bulk save OMR results (1 clean + 1 duplicate with MULTI issue)
            $bulkRes = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/results/bulk",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'results' => [
                        [
                            'pageIndex' => 0,
                            'upload_id' => $uploadId,
                            'quality' => ['blur' => 0.9, 'alignment' => 'ok'],
                            'studentNo' => ['value' => '20260001', 'confidence' => 0.98],
                            'booklet' => ['value' => 'A', 'confidence' => 0.97],
                            'answers' => [
                                ['q' => 1, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.96],
                                ['q' => 2, 'marked' => null, 'state' => 'BLANK', 'confidence' => 0.95],
                                ['q' => 3, 'marked' => ['A', 'C'], 'state' => 'MULTI', 'confidence' => 0.55],
                                ['q' => 4, 'marked' => 'D', 'state' => 'MARKED', 'confidence' => 0.97],
                                ['q' => 5, 'marked' => 'E', 'state' => 'MARKED', 'confidence' => 0.98],
                            ],
                        ],
                        [
                            'pageIndex' => 1,
                            'upload_id' => $uploadId,
                            'quality' => ['blur' => 0.9, 'alignment' => 'ok'],
                            'studentNo' => ['value' => '20260001', 'confidence' => 0.98],
                            'booklet' => ['value' => 'A', 'confidence' => 0.97],
                            'answers' => [
                                ['q' => 1, 'marked' => 'A', 'state' => 'MARKED', 'confidence' => 0.96],
                            ],
                        ],
                    ],
                ])
            ));
            $this->assertSame(201, $bulkRes->getStatus());
            $bulkData = $bulkRes->getBody()['data'];
            $this->assertSame(2, $bulkData['saved_count']);
            $this->assertSame(1, $bulkData['duplicates_count']);
            $this->assertSame(2, $bulkData['needs_review_count']);

            // 6. Correct MULTI answer on first result and approve
            $firstResultId = (int) $bulkData['result_ids'][0];
            $fixRes = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/results/{$firstResultId}/answers",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'approve' => true,
                    'answers' => [['q_no' => 3, 'marked_option' => 'C']],
                ])
            ));
            $this->assertSame(200, $fixRes->getStatus());
            $this->assertSame(0, $fixRes->getBody()['data']['needs_review']);
        } finally {
            @unlink($fakeJpg);
            @unlink($realPng);
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/exams/{$examId}", [], ['authorization' => "Bearer {$token1}"]));
        }
    }

    public function testPersonalizedOpticalFormsBatchPdfForSelectedClasses(): void
    {
        $token1 = $this->tokenFor('mudur@ornekokul.test');

        $classes = $this->makeApp()->handle(new Request('GET', '/api/v1/classes', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $nonEmpty = array_values(array_filter($classes, static fn ($c) => (int) ($c['student_count'] ?? 0) > 0));
        $this->assertNotEmpty($nonEmpty);
        $classId = (int) $nonEmpty[0]['id'];
        $expectedCount = (int) $nonEmpty[0]['student_count'];

        $exams = $this->makeApp()->handle(new Request('GET', '/api/v1/exams', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $this->assertNotEmpty($exams);
        $examId = (int) $exams[0]['id'];

        // 1. Empty class_ids returns 422
        $emptyRes = $this->makeApp()->handle(new Request(
            'POST',
            "/api/v1/exams/{$examId}/personalized-forms/pdf",
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode(['class_ids' => []])
        ));
        $this->assertSame(422, $emptyRes->getStatus());

        // 2. Valid class_id generates multi-page PDF starting with %PDF-
        $pdfRes = $this->makeApp()->handle(new Request(
            'POST',
            "/api/v1/exams/{$examId}/personalized-forms/pdf",
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'class_ids' => [$classId],
                'pre_bubble_student_no' => true,
            ])
        ));
        $this->assertSame(200, $pdfRes->getStatus());
        $pdfBinary = (string) $pdfRes->getBody();
        $this->assertStringStartsWith('%PDF-', $pdfBinary);
        $this->assertGreaterThan(5000, strlen($pdfBinary));
        $headers = $pdfRes->getHeaders();
        $this->assertSame((string) $expectedCount, (string) ($headers['X-Student-Count'] ?? ''));
    }
}
