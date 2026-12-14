<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class Phase3ExamTest extends TestCase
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

    public function testExamLifecycleAnswerKeyPermutationAndIsolation(): void
    {
        $token1 = $this->tokenFor('ogretmen@ornekokul.test');
        $adminToken1 = $this->tokenFor('mudur@ornekokul.test');
        $token2 = $this->tokenFor('mudur@denemefen.test');

        // Fetch seeded subjects, classes, templates, outcomes
        $subjects = $this->makeApp()->handle(new Request('GET', '/api/v1/subjects', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $classes = $this->makeApp()->handle(new Request('GET', '/api/v1/classes', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $templates = $this->makeApp()->handle(new Request('GET', '/api/v1/templates', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];
        $outcomes = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', [], ['authorization' => "Bearer {$token1}"]))->getBody()['data'];

        $this->assertNotEmpty($templates);

        // 1. Create Exam with 10 questions, 2 booklets (A & B)
        $createRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Faz 3 Test Denemesi',
                'exam_type' => 'TYT',
                'exam_date' => '2026-12-10',
                'template_id' => (int) $templates[0]['id'],
                'question_count' => 10,
                'wrong_penalty_ratio' => 0.25,
                'class_ids' => [(int) $classes[0]['id']],
                'booklets' => ['A', 'B'],
                'sections' => [
                    ['subject_id' => (int) $subjects[0]['id'], 'from_q' => 1, 'to_q' => 10, 'coefficient' => 1.5],
                ],
                'open_ended' => [
                    ['label' => 'Klasik 1', 'max_points' => 15],
                ],
            ])
        ));
        $this->assertSame(201, $createRes->getStatus());
        $exam = $createRes->getBody()['data'];
        $examId = (int) $exam['id'];
        $this->assertSame('draft', $exam['status']);
        $this->assertCount(2, $exam['booklets']);
        $this->assertCount(20, $exam['questions']); // 10 questions x 2 booklets

        try {
            // 2. Bulk paste answer key for Booklet A -> should auto-promote status to key_ready
            $keyARes = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/exams/{$examId}/answer-key",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'booklet' => 'A',
                    'bulk_string' => 'ABCDEEDCBA',
                ])
            ));
            $this->assertSame(200, $keyARes->getStatus());
            $updatedA = $keyARes->getBody()['data'];
            $this->assertSame('key_ready', $updatedA['status']);

            // 3. Booklet B permutation + outcome linking
            $keyBRes = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/exams/{$examId}/answer-key",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'booklet' => 'B',
                    'questions' => [
                        ['q_no' => 1, 'base_q_no' => 2, 'correct_option' => 'B', 'outcome_id' => (int) $outcomes[0]['id']],
                        ['q_no' => 2, 'base_q_no' => 1, 'correct_option' => 'A'],
                    ],
                ])
            ));
            $this->assertSame(200, $keyBRes->getStatus());
            $bQuestions = array_values(array_filter(
                $keyBRes->getBody()['data']['questions'],
                static fn ($q) => $q['booklet_code'] === 'B'
            ));
            $this->assertSame(2, (int) $bQuestions[0]['base_q_no']);
            $this->assertSame((int) $outcomes[0]['id'], (int) $bQuestions[0]['outcome_id']);

            // 4. Import Excel answer key for Booklet A
            $ss = new Spreadsheet();
            $sh = $ss->getActiveSheet();
            $sh->fromArray(['soru_no', 'dogru_sik', 'baz_soru_no', 'puan', 'kazanim_kodu'], null, 'A1');
            $sh->fromArray([1, 'D', 1, 2, $outcomes[0]['code']], null, 'A2');
            $tmpFile = sys_get_temp_dir() . '/oa_ak_' . uniqid() . '.xlsx';
            (new Xlsx($ss))->save($tmpFile);
            try {
                $impRes = $this->makeApp()->handle(new Request(
                    'POST',
                    "/api/v1/exams/{$examId}/answer-key/import",
                    ['booklet' => 'A'],
                    ['authorization' => "Bearer {$token1}"],
                    [],
                    [
                        'file' => [
                            'name' => 'anahtar.xlsx',
                            'tmp_name' => $tmpFile,
                            'size' => filesize($tmpFile),
                            'error' => UPLOAD_ERR_OK,
                        ],
                    ]
                ));
                $this->assertSame(200, $impRes->getStatus());
                $this->assertSame(1, $impRes->getBody()['data']['updated']);
            } finally {
                @unlink($tmpFile);
            }

            // 5. Cancel question 1 across booklets
            $cancelRes = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/questions/1/cancel",
                [],
                ['authorization' => "Bearer {$token1}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['is_cancelled' => true])
            ));
            $this->assertSame(200, $cancelRes->getStatus());
            $this->assertTrue($cancelRes->getBody()['data']['is_cancelled']);

            // 6. Multi-tenant isolation: School 2 cannot see School 1's exam
            $crossRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}",
                [],
                ['authorization' => "Bearer {$token2}"]
            ));
            $this->assertSame(404, $crossRes->getStatus());
        } finally {
            $this->makeApp()->handle(new Request(
                'DELETE',
                "/api/v1/exams/{$examId}",
                [],
                ['authorization' => "Bearer {$adminToken1}"]
            ));
        }
    }
}
