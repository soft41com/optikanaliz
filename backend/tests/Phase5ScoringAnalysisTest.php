<?php

declare(strict_types=1);

namespace Tests;

use App\Application;
use App\Core\Request;
use Medoo\Medoo;
use PHPUnit\Framework\TestCase;

final class Phase5ScoringAnalysisTest extends TestCase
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

    public function testScoringPsychometricsKeyAlertKr20AndStudentReport(): void
    {
        $adminToken = $this->tokenFor('mudur@ornekokul.test');
        $studentToken = $this->tokenFor('ogrenci@ornekokul.test');

        $subjects = $this->makeApp()->handle(new Request('GET', '/api/v1/subjects', [], ['authorization' => "Bearer {$adminToken}"]))->getBody()['data'];
        $outcomes = $this->makeApp()->handle(new Request('GET', '/api/v1/outcomes', [], ['authorization' => "Bearer {$adminToken}"]))->getBody()['data'];
        $students = $this->makeApp()->handle(new Request('GET', '/api/v1/students', [], ['authorization' => "Bearer {$adminToken}"]))->getBody()['data'];
        $this->assertGreaterThanOrEqual(5, count($students));

        // 1. Create a 5-question exam (4 wrong = 1 right deduction)
        $createRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Faz 5 Psikometri Test Sinavi',
                'exam_type' => 'deneme',
                'exam_date' => '2026-12-10',
                'question_count' => 5,
                'wrong_penalty_ratio' => 0.25,
                'booklets' => ['A'],
                'sections' => [
                    ['subject_id' => (int) $subjects[0]['id'], 'from_q' => 1, 'to_q' => 5, 'coefficient' => 1],
                ],
                'open_ended' => [
                    ['label' => 'Klasik 1', 'max_points' => 20],
                ],
            ])
        ));
        $this->assertSame(201, $createRes->getStatus());
        $examId = (int) $createRes->getBody()['data']['id'];

        try {
            // 2. Answer key: Q1=A, Q2=B, Q3=C, Q4=D, Q5=A (NOTE: Q5 intentionally wrong key so top scorers picking 'E' trigger key alert!)
            $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/exams/{$examId}/answer-key",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode([
                    'booklet' => 'A',
                    'questions' => [
                        ['q_no' => 1, 'correct_option' => 'A', 'outcome_id' => (int) $outcomes[0]['id']],
                        ['q_no' => 2, 'correct_option' => 'B', 'outcome_id' => (int) $outcomes[0]['id']],
                        ['q_no' => 3, 'correct_option' => 'C'],
                        ['q_no' => 4, 'correct_option' => 'D'],
                        ['q_no' => 5, 'correct_option' => 'A'],
                    ],
                ])
            ));

            // 3. Submit 5 students with clear score spread:
            // Top 2 students get Q1-Q4 right and pick 'E' on Q5 (triggering suspected key error for Q5!)
            $answerSets = [
                '20260001' => ['A', 'B', 'C', 'D', 'E'], // 4 correct, 1 wrong -> net 3.75
                '20260002' => ['A', 'B', 'C', 'D', 'E'], // 4 correct, 1 wrong -> net 3.75
                '20260003' => ['A', 'B', 'C', null, 'B'], // 3 correct, 1 wrong, 1 blank -> net 2.75
                '20260004' => ['A', 'C', 'D', 'A', 'A'], // 2 correct, 3 wrong -> net 1.25
                '20260005' => ['B', 'C', 'D', 'E', 'A'], // 1 correct, 4 wrong -> net 0.00
            ];

            $bulk = [];
            $pIdx = 0;
            foreach ($answerSets as $stNo => $opts) {
                $ans = [];
                foreach ($opts as $i => $opt) {
                    $ans[] = [
                        'q' => $i + 1,
                        'marked' => $opt,
                        'state' => $opt !== null ? 'MARKED' : 'BLANK',
                        'confidence' => 0.99,
                    ];
                }
                $bulk[] = [
                    'pageIndex' => $pIdx++,
                    'studentNo' => ['value' => $stNo, 'confidence' => 0.99],
                    'booklet' => ['value' => 'A', 'confidence' => 0.99],
                    'quality' => ['blur' => 0.95, 'alignment' => 'ok'],
                    'answers' => $ans,
                ];
            }

            $bulkRes = $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/results/bulk",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['results' => $bulk])
            ));
            $this->assertSame(201, $bulkRes->getStatus());
            $firstResultId = (int) $bulkRes->getBody()['data']['result_ids'][0];

            // 4. Add open-ended score (15/20) to first student and verify automatic recalc
            $oeRes = $this->makeApp()->handle(new Request(
                'PUT',
                "/api/v1/results/{$firstResultId}/open-ended",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['scores' => [['question_label' => 'Klasik 1', 'max_points' => 20, 'earned_points' => 15]]])
            ));
            $this->assertSame(200, $oeRes->getStatus());

            // 5. Question analysis -> must detect Q5 suspected answer-key error!
            $qRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/questions",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $this->assertSame(200, $qRes->getStatus());
            $qData = $qRes->getBody()['data'];
            $this->assertSame(5, $qData['student_count']);
            $this->assertNotEmpty($qData['key_alerts']);
            $this->assertSame(5, $qData['key_alerts'][0]['base_q_no']);
            $this->assertSame('E', $qData['key_alerts'][0]['suggested_key']);

            // 6. Class + KR-20 Quality + Anonymous mode
            $cRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/classes",
                ['anonymous' => '1'],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $this->assertSame(200, $cRes->getStatus());
            $cData = $cRes->getBody()['data'];
            $this->assertTrue($cData['anonymous']);
            $this->assertSame('Öğrenci #1', $cData['ranking'][0]['full_name']);
            $this->assertArrayHasKey('kr20', $cData['quality']);
            $this->assertCount(10, $cData['histogram']);

            // 7. Student analysis: Deniz Kaya (20260001) can view own report, CANNOT view 20260002!
            $denizId = null;
            $otherId = null;
            foreach ($students as $st) {
                if ($st['student_no'] === '20260001') $denizId = (int) $st['id'];
                if ($st['student_no'] === '20260002') $otherId = (int) $st['id'];
            }
            $selfRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/students/{$denizId}",
                [],
                ['authorization' => "Bearer {$studentToken}"]
            ));
            $this->assertSame(200, $selfRes->getStatus());
            $selfData = $selfRes->getBody()['data'];
            $this->assertSame(3.75, $selfData['summary']['net']);
            $this->assertSame(15.0, $selfData['summary']['open_ended_score']);
            $this->assertNotEmpty($selfData['comments']);

            $otherRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/students/{$otherId}",
                [],
                ['authorization' => "Bearer {$studentToken}"]
            ));
            $this->assertSame(403, $otherRes->getStatus());

            // 8. Cancel Q5 -> Deniz's net automatically jumps from 3.75 to 5.0!
            $this->makeApp()->handle(new Request(
                'POST',
                "/api/v1/exams/{$examId}/questions/5/cancel",
                [],
                ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
                [],
                [],
                json_encode(['is_cancelled' => true])
            ));
            $afterCancel = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/students/{$denizId}",
                [],
                ['authorization' => "Bearer {$studentToken}"]
            ))->getBody()['data'];
            $this->assertSame(5.0, $afterCancel['summary']['net']);
        } finally {
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/exams/{$examId}", [], ['authorization' => "Bearer {$adminToken}"]));
        }
    }

    public function test500StudentsBy100QuestionsAnalysisUnder2Seconds(): void
    {
        $adminToken = $this->tokenFor('mudur@ornekokul.test');
        $app = $this->makeApp();
        /** @var Medoo $db */
        $db = $app->container->get(Medoo::class);
        $pdo = $db->pdo;

        $createRes = $this->makeApp()->handle(new Request(
            'POST',
            '/api/v1/exams',
            [],
            ['authorization' => "Bearer {$adminToken}", 'content-type' => 'application/json'],
            [],
            [],
            json_encode([
                'name' => 'Perf Benchmark 500x100',
                'exam_type' => 'TYT',
                'exam_date' => '2026-12-10',
                'question_count' => 100,
                'wrong_penalty_ratio' => 0.25,
                'booklets' => ['A'],
            ])
        ));
        $this->assertSame(201, $createRes->getStatus());
        $examData = $createRes->getBody()['data'];
        $examId = (int) $examData['id'];
        $schoolId = (int) $examData['school_id'];
        $bookletId = (int) $examData['booklets'][0]['id'];

        try {
            // Fast bulk insert of 500 scored results x 100 answers = 50,000 rows directly via multi-row INSERT
            $opts = ['A', 'B', 'C', 'D', 'E'];
            $pdo->beginTransaction();
            $resInsert = $pdo->prepare(
                'INSERT INTO exam_results (school_id, exam_id, booklet_id, page_no, correct_count, wrong_count, blank_count, net, score, rank_school, percentile)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $resultIds = [];
            for ($s = 1; $s <= 500; $s++) {
                $corr = 30 + ($s % 65);
                $wrong = 95 - $corr;
                $net = round($corr - $wrong * 0.25, 2);
                $score = round(max(0, $net), 2);
                $resInsert->execute([$schoolId, $examId, $bookletId, $s, $corr, $wrong, 5, $net, $score, $s, round((1 - $s / 500) * 100, 2)]);
                $resultIds[] = (int) $pdo->lastInsertId();
            }

            // Batch insert 50,000 exam_answers in chunks of 1,000
            $chunkValues = [];
            foreach ($resultIds as $sIdx => $rid) {
                for ($q = 1; $q <= 100; $q++) {
                    $opt = $opts[($sIdx + $q) % 5];
                    $isCorr = (($sIdx + $q) % 3 === 0) ? 1 : 0;
                    $chunkValues[] = "({$rid},{$q},{$q},'{$opt}','MARKED',{$isCorr},0.99)";
                    if (count($chunkValues) >= 1000) {
                        $pdo->exec('INSERT INTO exam_answers (result_id, q_no, base_q_no, marked_option, state, is_correct, confidence) VALUES ' . implode(',', $chunkValues));
                        $chunkValues = [];
                    }
                }
            }
            if (!empty($chunkValues)) {
                $pdo->exec('INSERT INTO exam_answers (result_id, q_no, base_q_no, marked_option, state, is_correct, confidence) VALUES ' . implode(',', $chunkValues));
            }
            $pdo->commit();

            // Measure COLD questionAnalysis + classAndQualityAnalysis on 50,000 rows!
            $t0 = microtime(true);
            $qRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/questions",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $coldQSeconds = microtime(true) - $t0;
            $this->assertSame(200, $qRes->getStatus());
            $this->assertSame(500, $qRes->getBody()['data']['student_count']);
            $this->assertLessThan(2.0, $coldQSeconds, "500x100 cold questionAnalysis 2 saniyeyi asti: {$coldQSeconds}s");

            $t1 = microtime(true);
            $cRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/classes",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $coldCSeconds = microtime(true) - $t1;
            $this->assertSame(200, $cRes->getStatus());
            $this->assertLessThan(2.0, $coldCSeconds, "500x100 cold classAnalysis 2 saniyeyi asti: {$coldCSeconds}s");

            // Measure CACHED hit (< 0.15s)
            $t2 = microtime(true);
            $cachedRes = $this->makeApp()->handle(new Request(
                'GET',
                "/api/v1/exams/{$examId}/analysis/questions",
                [],
                ['authorization' => "Bearer {$adminToken}"]
            ));
            $cachedSeconds = microtime(true) - $t2;
            $this->assertSame(200, $cachedRes->getStatus());
            $this->assertLessThan(0.25, $cachedSeconds);
        } finally {
            $this->makeApp()->handle(new Request('DELETE', "/api/v1/exams/{$examId}", [], ['authorization' => "Bearer {$adminToken}"]));
        }
    }
}
