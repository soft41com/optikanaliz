<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Application;
use App\Core\Request;

$app = new Application();
$login = $app->handle(new Request(
    'POST',
    '/api/v1/auth/login',
    [],
    ['content-type' => 'application/json'],
    [],
    [],
    json_encode(['email' => 'mudur@ornekokul.test', 'password' => 'Demo1234!'])
));
$tok = $login->getBody()['data']['access_token'];
$hdr = ['authorization' => 'Bearer ' . $tok, 'content-type' => 'application/json'];

$existing = $app->handle(new Request('GET', '/api/v1/exams', [], $hdr))->getBody()['data'];
if (!empty($existing)) {
    $examId = (int) $existing[0]['id'];
} else {
    $subs = $app->handle(new Request('GET', '/api/v1/subjects', [], $hdr))->getBody()['data'];
    $cls = $app->handle(new Request('GET', '/api/v1/classes', [], $hdr))->getBody()['data'];
    $tpls = $app->handle(new Request('GET', '/api/v1/templates', [], $hdr))->getBody()['data'];
    $ocs = $app->handle(new Request('GET', '/api/v1/outcomes', [], $hdr))->getBody()['data'];

    $tytTpl = null;
    foreach ($tpls as $t) {
        if (($t['code'] ?? '') === 'tyt-120q-v1') {
            $tytTpl = $t;
            break;
        }
    }
    $subByCode = [];
    foreach ($subs as $s) {
        $subByCode[strtoupper((string) ($s['code'] ?? ''))] = (int) $s['id'];
    }
    $trkId = $subByCode['TRK'] ?? (int) $subs[0]['id'];
    $sosId = $subByCode['SOS'] ?? (int) ($subs[3]['id'] ?? $subs[0]['id']);
    $matId = $subByCode['MAT'] ?? (int) ($subs[1]['id'] ?? $subs[0]['id']);
    $fenId = $subByCode['FEN'] ?? (int) ($subs[2]['id'] ?? $subs[0]['id']);

    $ex = $app->handle(new Request(
        'POST',
        '/api/v1/exams',
        [],
        $hdr,
        [],
        [],
        json_encode([
            'name' => '12. Sinif 1. TYT Deneme Sinavi',
            'exam_type' => 'TYT',
            'exam_date' => '2026-12-09',
            'template_id' => (int) ($tytTpl['id'] ?? $tpls[0]['id']),
            'question_count' => 120,
            'wrong_penalty_ratio' => 0.25,
            'class_ids' => [(int) $cls[0]['id'], (int) $cls[1]['id']],
            'booklets' => ['A', 'B'],
            'sections' => [
                ['subject_id' => $trkId, 'from_q' => 1, 'to_q' => 40, 'coefficient' => 1.0],
                ['subject_id' => $sosId, 'from_q' => 41, 'to_q' => 60, 'coefficient' => 1.0],
                ['subject_id' => $matId, 'from_q' => 61, 'to_q' => 100, 'coefficient' => 1.2],
                ['subject_id' => $fenId, 'from_q' => 101, 'to_q' => 120, 'coefficient' => 1.0],
            ],
        ])
    ))->getBody()['data'];
    $examId = (int) $ex['id'];

    $opts = ['A', 'B', 'C', 'D', 'E'];
    $qs = [];
    for ($i = 1; $i <= 120; $i++) {
        $qs[] = [
            'q_no' => $i,
            'correct_option' => $opts[($i * 3 + 1) % 5],
            'outcome_id' => (int) $ocs[($i - 1) % count($ocs)]['id'],
        ];
    }
    $app->handle(new Request('PUT', "/api/v1/exams/{$examId}/answer-key", [], $hdr, [], [], json_encode([
        'booklet' => 'A',
        'questions' => $qs,
    ])));

    $sets = ['20260001' => 105, '20260002' => 92, '20260003' => 78, '20260004' => 64, '20260005' => 50];
    $bulk = [];
    $pi = 0;
    foreach ($sets as $no => $right) {
        $ans = [];
        for ($q = 1; $q <= 120; $q++) {
            $correct = $opts[($q * 3 + 1) % 5];
            if ($q === 120 && $no === '20260005') {
                $ans[] = ['q' => $q, 'marked' => ['A', 'C'], 'state' => 'MULTI', 'confidence' => 0.55];
            } elseif ($q <= $right) {
                $ans[] = ['q' => $q, 'marked' => $correct, 'state' => 'MARKED', 'confidence' => 0.98];
            } elseif ($q % 4 === 0) {
                $ans[] = ['q' => $q, 'marked' => null, 'state' => 'BLANK', 'confidence' => 0.95];
            } else {
                $ans[] = ['q' => $q, 'marked' => ($correct === 'A' ? 'B' : 'A'), 'state' => 'MARKED', 'confidence' => 0.96];
            }
        }
        $bulk[] = [
            'pageIndex' => $pi++,
            'studentNo' => ['value' => $no, 'confidence' => 0.99],
            'booklet' => ['value' => 'A', 'confidence' => 0.98],
            'quality' => ['blur' => 0.94, 'alignment' => 'ok'],
            'answers' => $ans,
        ];
    }
    $app->handle(new Request('POST', "/api/v1/exams/{$examId}/results/bulk", [], $hdr, [], [], json_encode(['results' => $bulk])));
}

$gen = $app->handle(new Request('POST', "/api/v1/exams/{$examId}/share/generate", [], $hdr, [], [], json_encode([
    'expires_days' => 14,
    'max_views' => 50,
    'verify_mode' => 'none',
    'publish_exam' => true,
])))->getBody()['data'];

echo "DEMO_EXAM_ID={$examId}\n";
echo "PUBLIC_CODE={$gen['links'][0]['short_code']}\n";
